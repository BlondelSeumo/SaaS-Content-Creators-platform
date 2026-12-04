<?php

namespace App\Services;

use App\Model\User;
use App\Model\YearInReview;
use App\Settings\ProfilesSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;
use Spatie\LaravelSettings\SettingsRepositories\DatabaseSettingsRepository;

class YearInReviewService
{
    public function __construct(private readonly YearInReviewMetrics $metrics)
    {
    }

    public static function validAnnualDate(string $value): bool
    {
        if (!preg_match('/^\d{2}-\d{2}$/D', $value)) {
            return false;
        }
        [$month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, 2001);
    }

    /** @return array{start: string, end: string, available_at: string, timezone: string} */
    public static function makePeriod(int $year, string $cutoff, string $release, ?string $timezone = null): array
    {
        if ($year < 1900 || $year > 9998 || !self::validAnnualDate($cutoff) || !self::validAnnualDate($release)) {
            throw new \InvalidArgumentException('Invalid year-in-review reporting dates.');
        }
        $timezone ??= (string) config('app.timezone', 'UTC');
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $timezone);
        $end = CarbonImmutable::parse($year.'-'.$cutoff.' 00:00:00', $timezone)->addDay();
        $available = CarbonImmutable::parse($year.'-'.$release.' 00:00:00', $timezone);
        if ($available->lessThan($end)) {
            $available = $available->addYear();
        }

        return [
            'start' => $start->toIso8601String(),
            'end' => $end->toIso8601String(),
            'available_at' => $available->toIso8601String(),
            'timezone' => $timezone,
        ];
    }

    /**
     * When a recap released at $availableAt stops being offered: the day after the next $until
     * (MM-DD), or null when $until is empty and a recap stays until the next one.
     */
    public static function seasonEnd(string $availableAt, ?string $until): ?CarbonImmutable
    {
        if ($until === null || $until === '' || !self::validAnnualDate($until)) {
            return null;
        }
        $available = CarbonImmutable::parse($availableAt);
        $end = CarbonImmutable::parse($available->year.'-'.$until.' 00:00:00', $available->getTimezone())->addDay();

        return $end->greaterThan($available) ? $end : $end->addYear();
    }

    public function periodForYear(int $year): array
    {
        return $this->resolvePeriod($year, $this->scheduleValues());
    }

    public function enabled(): bool
    {
        if (!getSetting('profiles.year_in_review_enabled', false)) {
            return false;
        }

        return (bool) json_decode($this->settingsQuery()->where('name', 'year_in_review_enabled')->value('payload') ?? 'false', true);
    }

    public function includeEarnings(): bool
    {
        return (bool) ($this->scheduleValues()['year_in_review_include_earnings'] ?? true);
    }

    public function latestYear(): ?int
    {
        if (!getSetting('profiles.year_in_review_enabled', false)) {
            return null;
        }
        $values = $this->scheduleValues();
        if (!($values['year_in_review_enabled'] ?? false)) {
            return null;
        }
        $now = CarbonImmutable::now();
        // A cutoff/release pair can release in the reporting year or the next.
        for ($year = $now->year; $year >= $now->year - 2; $year--) {
            $period = $this->resolvePeriod($year, $values);
            if ($now->greaterThanOrEqualTo(CarbonImmutable::parse($period['available_at']))) {
                // The latest released recap is offered, and generated, only during its season.
                $until = $values['year_in_review_until'] ?? null;
                $end = self::seasonEnd($period['available_at'], is_string($until) ? $until : null);

                return $end && $now->greaterThanOrEqualTo($end) ? null : $year;
            }
        }

        return null;
    }

    /** @return array{year: int, url: string}|null */
    public function entry(?User $user): ?array
    {
        // The recap plays in the feed's stories viewer.
        if (!$user || !getSetting('stories.stories_enabled', false) || $user->isBanned() || ($year = $this->latestYear()) === null) {
            return null;
        }
        $period = $this->periodForYear($year);
        if ($user->created_at && $user->created_at->greaterThanOrEqualTo(CarbonImmutable::parse($period['end']))) {
            return null;
        }
        if (!$this->audienceAllows($user, $year, $period)) {
            return null;
        }

        return ['year' => $year, 'url' => route('feed', ['recap' => $year])];
    }

    public function forUser(User $user, int $year): YearInReview
    {
        abort_unless($this->enabled() && !$user->isBanned(), 404);
        $existing = YearInReview::query()->where('user_id', $user->id)->where('year', $year)->first();
        if ($existing) {
            abort_unless(CarbonImmutable::parse($existing->data['period']['available_at'])->lessThanOrEqualTo(CarbonImmutable::now()), 404);
            abort_unless($this->audienceAllows($user, $year, $existing->data['period'], $existing), 404);

            return $existing;
        }
        abort_unless($year === $this->latestYear(), 404);
        $period = $this->freezePeriod($year, $user);

        // Release the shared schedule lock before collecting this user's figures.
        $metrics = $this->metrics->collect($user, CarbonImmutable::parse($period['start']), CarbonImmutable::parse($period['end']));

        return $user->getConnection()->transaction(function () use ($user, $year, $period, $metrics): YearInReview {
            $owner = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($owner->isBanned(), 403);
            $existing = YearInReview::query()->where('user_id', $user->id)->where('year', $year)->first();

            return $existing ?? YearInReview::create([
                'user_id' => $user->id,
                'year' => $year,
                'data' => ['version' => 1, 'period' => $period, 'metrics' => $metrics],
            ]);
        });
    }

    public function canShare(User $user): bool
    {
        return $this->enabled()
            && (bool) getSetting('stories.stories_enabled', false)
            && app(CreatorAccessService::class)->canPublish($user);
    }

    public function prefill(User $user, int $year, string $key): array
    {
        abort_unless($this->canShare($user), 403);
        // Sharing never generates a recap, and never accepts user-supplied figures.
        $recap = YearInReview::query()->where('user_id', $user->id)->where('year', $year)->firstOrFail();
        abort_unless(CarbonImmutable::parse($recap->data['period']['available_at'])->lessThanOrEqualTo(CarbonImmutable::now()), 404);
        abort_unless($this->audienceAllows($user, $year, $recap->data['period'], $recap), 404);
        $share = app(YearInReviewCards::class)->share($recap, $user, $key);
        abort_if(mb_strlen($share['text']) > (int) (getSetting('stories.max_text_length') ?: 2000), 422, __('This recap card exceeds the current story text limit.'));

        return $share + ['year' => $year, 'card_key' => $key];
    }

    /** Users settings saves that change the schedule and period initialization acquire this same lock. */
    public function lockSchedule(): Model
    {
        return $this->settingsQuery()->where('name', 'year_in_review_periods')->lockForUpdate()->firstOrFail();
    }

    /** Year in review stores its schedule rows directly and needs the database settings repository. */
    public function usesDatabaseSettings(): bool
    {
        return app(ProfilesSettings::class)->getRepository() instanceof DatabaseSettingsRepository;
    }

    public function settingsConnection(): Connection
    {
        return $this->settingsQuery()->getModel()->getConnection();
    }

    protected function freezePeriod(int $year, User $user): array
    {
        return $this->settingsConnection()->transaction(function () use ($year, $user): array {
            $locked = $this->lockSchedule();
            $values = $this->scheduleValues();
            abort_unless($values['year_in_review_enabled'] ?? false, 404);
            $period = $this->resolvePeriod($year, $values);
            abort_unless(CarbonImmutable::parse($period['available_at'])->lessThanOrEqualTo(CarbonImmutable::now()), 404);
            abort_if($user->created_at && $user->created_at->greaterThanOrEqualTo(CarbonImmutable::parse($period['end'])), 404);
            abort_unless($this->audienceAllows($user, $year, $period), 404);
            $periods = $values['year_in_review_periods'] ?? [];
            if (!isset($periods[$year])) {
                $periods[$year] = $period;
                $this->settingsQuery()->whereKey($locked->getKey())->toBase()->update([
                    'payload' => json_encode($periods, JSON_THROW_ON_ERROR),
                ]);
            }

            return $period;
        });
    }

    protected function resolvePeriod(int $year, array $values): array
    {
        return $values['year_in_review_periods'][$year] ?? self::makePeriod(
            $year,
            (string) ($values['year_in_review_cutoff'] ?? '11-30'),
            (string) ($values['year_in_review_release'] ?? '12-01'),
        );
    }

    protected function audienceAllows(User $user, int $year, array $period, ?YearInReview $existing = null): bool
    {
        $audience = $this->scheduleValues()['year_in_review_audience'] ?? 'everyone';
        if ($audience === 'everyone') {
            return true;
        }
        if ($audience !== 'creators') {
            return false;
        }
        $existing ??= YearInReview::query()->where('user_id', $user->id)->where('year', $year)->first();
        if ($existing) {
            $creator = $existing->data['metrics']['creator'];

            return $creator['posts'] + $creator['reels'] + $creator['stories'] + $creator['supporters'] > 0;
        }

        return $this->metrics->hasCreatorActivity($user, CarbonImmutable::parse($period['start']), CarbonImmutable::parse($period['end']));
    }

    protected function scheduleValues(): array
    {
        $values = [];
        foreach ($this->settingsQuery()->whereIn('name', [
            'year_in_review_enabled', 'year_in_review_cutoff', 'year_in_review_release', 'year_in_review_periods',
            'year_in_review_audience', 'year_in_review_include_earnings', 'year_in_review_until',
        ])->get(['name', 'payload']) as $row) {
            $values[$row->getAttribute('name')] = json_decode($row->getAttribute('payload'), true, 512, JSON_THROW_ON_ERROR);
        }

        return $values;
    }

    /** @return Builder<Model> */
    protected function settingsQuery(): Builder
    {
        $repository = app(ProfilesSettings::class)->getRepository();
        if (!$repository instanceof DatabaseSettingsRepository) {
            throw new RuntimeException('Year in review requires the application database settings repository.');
        }

        return $repository->getBuilder()->where('group', ProfilesSettings::group());
    }
}
