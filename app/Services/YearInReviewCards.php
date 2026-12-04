<?php

namespace App\Services;

use App\Model\Post;
use App\Model\Reel;
use App\Model\Sound;
use App\Model\User;
use App\Model\YearInReview;
use App\Providers\GenericHelperServiceProvider;
use App\Providers\ReelsServiceProvider;
use App\Providers\SettingsServiceProvider;
use Carbon\CarbonImmutable;

class YearInReviewCards
{
    private const SHAREABLE = [
        'creator-content', 'creator-engagement', 'supporters', 'customer-engagement',
        'supported-creators', 'busiest-month', 'community', 'summary',
    ];

    /** Recap cards carry more text than a regular story, so each stays on screen longer. */
    private const CARD_SECONDS = 9;

    private const BACKGROUNDS = ['grad_default', 'grad_purple', 'grad_indigo', 'grad_pink', 'grad_blue', 'grad_teal'];

    /** The recap as one stories-viewer bubble of text items; only its owner receives it. */
    public function story(YearInReview $recap, User $user): array
    {
        $cards = $this->build($recap, $user) ?: [
            $this->card('empty', __('Your story is still taking shape'), (string) $recap->year, __('There is not enough activity from this period to make a recap yet.')) + ['share_url' => null],
        ];
        $notes = [
            'intro' => __('Only you can see this recap. You choose what to share.'),
            'summary' => __('Based on retained activity when generated on :date.', ['date' => $recap->created_at->translatedFormat('j M Y')]),
        ];
        $sound = $this->sound();
        $items = [];
        foreach (array_values($cards) as $index => $card) {
            $items[] = [
                'id' => 'recap-'.$recap->year.'-'.$card['key'],
                'type' => 'text',
                'length' => self::CARD_SECONDS,
                'bg_preset' => $this->background($index),
                'link' => $card['share_url'],
                'linkText' => $card['share_url'] ? __('Share to Stories') : null,
                'sound' => $sound,
                'card' => [
                    'value' => $card['value'],
                    'unit' => $card['unit'],
                    'title' => $card['title'],
                    'description' => $card['description'],
                    'note' => $notes[$card['key']] ?? null,
                    'private' => $card['private'],
                ],
            ];
        }

        return [
            'id' => 'recap-'.$recap->year,
            'recap' => true,
            'name' => __('Your :year in review', ['year' => $recap->year]),
            'subtitle' => $this->periodLabel($recap),
            'photo' => $user->avatar,
            'items' => $items,
        ];
    }

    public function build(YearInReview $recap, User $user): array
    {
        $metrics = $recap->data['metrics'];
        $creator = $metrics['creator'];
        $customer = $metrics['customer'];
        $cards = [];
        $content = (int) $creator['posts'] + (int) $creator['reels'] + (int) $creator['stories'];
        if ($content > 0) {
            $cards[] = $this->card('creator-content', __('You kept creating'), $this->number($content), __('Posts: :posts · Reels: :reels · Stories: :stories', [
                'posts' => $this->number($creator['posts']), 'reels' => $this->number($creator['reels']), 'stories' => $this->number($creator['stories']),
            ]), unit: trans_choice('{1} creation|[2,*] creations', $content));
        }
        if ($creator['likes'] + $creator['comments'] > 0) {
            $cards[] = $this->card('creator-engagement', __('Your work brought people together'), $this->number($creator['likes'] + $creator['comments']), __('Likes received: :likes · Comments and replies: :comments', [
                'likes' => $this->number($creator['likes']), 'comments' => $this->number($creator['comments']),
            ]), unit: trans_choice('{1} like or comment received|[2,*] likes and comments received', $creator['likes'] + $creator['comments']));
        }
        if ($creator['supporters'] > 0) {
            $cards[] = $this->card(
                'supporters',
                __('People supported your work'),
                $this->number($creator['supporters']),
                __('Distinct people who supported you through purchases or tips.'),
                unit: trans_choice('{1} supporter|[2,*] supporters', $creator['supporters'])
            );
        }
        if ($customer['likes'] + $customer['comments'] > 0) {
            $cards[] = $this->card('customer-engagement', __('You showed up for others'), $this->number($customer['likes'] + $customer['comments']), __('Likes shared: :likes · Comments and replies: :comments', [
                'likes' => $this->number($customer['likes']), 'comments' => $this->number($customer['comments']),
            ]), unit: trans_choice('{1} like or comment shared|[2,*] likes and comments shared', $customer['likes'] + $customer['comments']));
        }
        if ($customer['supported_creators'] > 0) {
            $cards[] = $this->card(
                'supported-creators',
                __('You helped creators keep creating'),
                $this->number($customer['supported_creators']),
                __('Distinct creators you supported through purchases or tips.'),
                unit: trans_choice('{1} creator supported|[2,*] creators supported', $customer['supported_creators'])
            );
        }
        $top = $creator['top_content'];
        if ($top && $this->topContentExists($top, $user)) {
            $cards[] = $this->card(
                'standout',
                __('Your standout creation'),
                $this->number($top['likes']),
                __('Likes on your most-loved post or reel from this period.'),
                true,
                trans_choice('{1} like|[2,*] likes', (int) $top['likes'])
            );
        }
        if ($customer['favourite_creator'] && ($name = $this->favouriteName($customer['favourite_creator'], $user)) !== null) {
            $cards[] = $this->card('favourite', __('A creator you enjoyed'), $name, __('You liked this creator’s posts and reels the most.'), true);
        }
        $earnings = app(YearInReviewService::class)->includeEarnings() ? $creator['earnings'] : [];
        if ($earnings !== []) {
            $totals = [];
            foreach ($earnings as $currency => $amount) {
                $totals[] = $this->money((int) $amount, (string) $currency);
            }
            $cards[] = $this->card('earnings', __('Your creativity earned'), implode(' · ', $totals), __('Net earnings before withdrawal fees, based on approved transaction dates.'), true);
            if (count($earnings) === 1) {
                $month = (int) ($creator['best_month'][array_key_first($earnings)] ?? 0);
                if ($month >= 1 && $month <= 12) {
                    $cards[] = $this->card('best-earning-month', __('Your best earning month'), $this->month($month), __('The month with your highest net earnings in this period.'), true);
                }
            }
        }
        if ($customer['busiest_month']) {
            $cards[] = $this->card('busiest-month', __('You made time to connect'), $this->month((int) $customer['busiest_month']), __('Your busiest month for likes, comments, and replies.'));
        }
        if ($cards === []) {
            return [];
        }
        if ($metrics['joined_at']) {
            $cards[] = $this->card('community', __('Part of the community since'), CarbonImmutable::parse($metrics['joined_at'])->locale(app()->getLocale())->translatedFormat('F Y'), __('Thanks for being part of the story.'));
        }
        $cards = array_slice($cards, 0, 10);
        $cards = array_merge([
            $this->card('intro', __('A year worth remembering'), (string) $recap->year, __('Your creations, connections, and moments of support.')),
        ], $cards, [
            $this->card('summary', __('Here’s to your next chapter'), (string) $recap->year, $this->summary($metrics)),
        ]);
        $canShare = app(YearInReviewService::class)->canShare($user);
        foreach ($cards as &$card) {
            $card['share_url'] = $canShare && in_array($card['key'], self::SHAREABLE, true)
                ? route('stories.create', ['recap_year' => $recap->year, 'recap_card' => $card['key']]) : null;
        }
        unset($card);

        return $cards;
    }

    /**
     * A shareable card as an image-card description (drawn in the browser) and a text-story fallback.
     *
     * @return array{text: string, bg_preset: string, card: array{eyebrow: string, title: string, value: string, unit: ?string, lines: list<string>, period: string}}
     */
    public function share(YearInReview $recap, User $user, string $key): array
    {
        abort_unless(in_array($key, self::SHAREABLE, true), 404);
        foreach (array_values($this->build($recap, $user)) as $index => $card) {
            if ($card['key'] !== $key) {
                continue;
            }
            $eyebrow = __('My :year in review', ['year' => $recap->year]);
            $period = $this->periodLabel($recap);
            // The summary's detail is its list of totals; other details explain the figure to its owner.
            $lines = $key === 'summary' ? explode("\n", $card['description']) : [];

            return [
                'text' => implode("\n\n", [
                    $eyebrow,
                    $period,
                    $key === 'summary' ? $card['description'] : $card['title']."\n".trim($card['value'].' '.($card['unit'] ?? ''))."\n".$card['description'],
                ]),
                'bg_preset' => $this->background($index),
                'card' => [
                    'eyebrow' => $eyebrow,
                    'title' => $card['title'],
                    'value' => $card['value'],
                    'unit' => $card['unit'],
                    'lines' => $lines,
                    'period' => $period,
                ],
            ];
        }
        abort(404);
    }

    public function periodLabel(YearInReview $recap): string
    {
        $period = $recap->data['period'];
        $start = CarbonImmutable::parse($period['start'])->locale(app()->getLocale());
        $end = CarbonImmutable::parse($period['end'])->subDay()->locale(app()->getLocale());

        return __(':start – :end', ['start' => $start->translatedFormat('j M Y'), 'end' => $end->translatedFormat('j M Y')]);
    }

    /** The unit labels a count ("9" → "likes and comments received"); names, months, money, and years have none. */
    private function card(string $key, string $title, string $value, string $description, bool $private = false, ?string $unit = null): array
    {
        return compact('key', 'title', 'value', 'description', 'private', 'unit');
    }

    private function summary(array $metrics): string
    {
        $creator = $metrics['creator'];
        $customer = $metrics['customer'];
        $parts = [];
        $content = $creator['posts'] + $creator['reels'] + $creator['stories'];
        if ($content > 0) {
            $parts[] = trans_choice('{1} :count creation|[2,*] :count creations', $content, ['count' => $this->number($content)]);
        }
        if ($creator['likes'] + $creator['comments'] > 0) {
            $count = $creator['likes'] + $creator['comments'];
            $parts[] = trans_choice('{1} :count like or comment received|[2,*] :count likes and comments received', $count, ['count' => $this->number($count)]);
        }
        if ($customer['likes'] + $customer['comments'] > 0) {
            $count = $customer['likes'] + $customer['comments'];
            $parts[] = trans_choice('{1} :count like or comment shared|[2,*] :count likes and comments shared', $count, ['count' => $this->number($count)]);
        }
        if ($creator['supporters'] > 0) {
            $parts[] = trans_choice('{1} :count supporter|[2,*] :count supporters', $creator['supporters'], ['count' => $this->number($creator['supporters'])]);
        }
        if ($customer['supported_creators'] > 0) {
            $parts[] = trans_choice('{1} :count creator supported|[2,*] :count creators supported', $customer['supported_creators'], ['count' => $this->number($customer['supported_creators'])]);
        }

        return $parts === [] ? __('Thanks for being part of the story.') : implode("\n", $parts);
    }

    /** The viewer and a shared image card use the same background for a card. */
    private function background(int $index): string
    {
        return self::BACKGROUNDS[$index % count(self::BACKGROUNDS)];
    }

    /** The admin-picked soundtrack, played like a regular story sound while Stories sounds are allowed. */
    private function sound(): ?array
    {
        $id = (int) getSetting('profiles.year_in_review_sound_id');
        if ($id < 1 || !getSetting('stories.allow_sounds')) {
            return null;
        }

        return ReelsServiceProvider::mapSound(Sound::query()->available()->with(['audioAttachment', 'coverAttachment'])->find($id));
    }

    /** Site-currency totals use the site's price format; other original currencies keep their code. */
    private function money(int $cents, string $currency): string
    {
        $amount = number_format($cents / 100, 2);

        return strtoupper($currency) === strtoupper((string) SettingsServiceProvider::getAppCurrencyCode())
            ? SettingsServiceProvider::getWebsiteFormattedAmount($amount) : SettingsServiceProvider::formatNumber($amount).' '.$currency;
    }

    private function number(int $value): string
    {
        return SettingsServiceProvider::formatCount($value);
    }

    private function month(int $month): string
    {
        return CarbonImmutable::create(2000, $month, 1)->locale(app()->getLocale())->translatedFormat('F');
    }

    private function topContentExists(array $top, User $user): bool
    {
        if ($top['type'] === 'post') {
            return Post::query()->whereKey($top['id'])->where('user_id', $user->id)->where('status', Post::APPROVED_STATUS)->exists();
        }

        return Reel::query()->whereKey($top['id'])->where('user_id', $user->id)->where('status', Reel::APPROVED_STATUS)->exists();
    }

    private function favouriteName(array $favourite, User $viewer): ?string
    {
        $creator = User::query()->find($favourite['id']);
        if (!$creator || !$creator->public_profile || $creator->enable_geoblocking || $creator->isBanned()
            || GenericHelperServiceProvider::hasUserBlocked((int) $viewer->id, (int) $creator->id)
            || GenericHelperServiceProvider::hasUserBlocked((int) $creator->id, (int) $viewer->id)) {
            return null;
        }

        return $creator->name;
    }
}
