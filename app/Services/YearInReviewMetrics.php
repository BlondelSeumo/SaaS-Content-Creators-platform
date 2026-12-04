<?php

namespace App\Services;

use App\Model\Post;
use App\Model\Reaction;
use App\Model\Reel;
use App\Model\Story;
use App\Model\Transaction;
use App\Model\User;
use App\Providers\PaymentsServiceProvider;
use App\Services\Payments\AdminTransactionLedger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class YearInReviewMetrics
{
    private const EARNING_TYPES = [
        Transaction::TIP_TYPE,
        Transaction::CHAT_TIP_TYPE,
        Transaction::POST_UNLOCK,
        Transaction::MESSAGE_UNLOCK,
        Transaction::STREAM_ACCESS,
        Transaction::ONE_MONTH_SUBSCRIPTION,
        Transaction::THREE_MONTHS_SUBSCRIPTION,
        Transaction::SIX_MONTHS_SUBSCRIPTION,
        Transaction::YEARLY_SUBSCRIPTION,
        Transaction::SUBSCRIPTION_RENEWAL,
    ];

    public function hasCreatorActivity(User $user, CarbonInterface $start, CarbonInterface $end): bool
    {
        if (DB::table('posts')->where('user_id', $user->id)->where('status', Post::APPROVED_STATUS)
            ->whereRaw('COALESCE(release_date, created_at) >= ?', [$this->stamp($start)])
            ->whereRaw('COALESCE(release_date, created_at) < ?', [$this->stamp($end)])->exists()) {
            return true;
        }
        if ($this->approvedReels($user->id, $start, $end)->exists() || $this->approvedStories($user->id, $start, $end)->exists()) {
            return true;
        }

        return $this->payments($start, $end)->where('recipient_user_id', $user->id)->exists();
    }

    public function collect(User $user, CarbonInterface $start, CarbonInterface $end): array
    {
        $userId = (int) $user->getKey();
        $creator = ['posts' => 0, 'reels' => 0, 'stories' => 0, 'likes' => 0, 'comments' => 0];
        $customer = ['likes' => 0, 'comments' => 0];
        $months = [];
        $topContent = null;
        $customerLikes = [];

        foreach (['post' => 'posts', 'reel' => 'reels'] as $type => $table) {
            $content = DB::table($table)->where('user_id', $userId);
            if ($type === 'post') {
                $content->where('status', Post::APPROVED_STATUS)->where(function (Builder $query) use ($start, $end): void {
                    $query->where(function (Builder $query) use ($start, $end): void {
                        $this->during($query->whereNotNull('release_date'), 'release_date', $start, $end);
                    })->orWhere(function (Builder $query) use ($start, $end): void {
                        $this->during($query->whereNull('release_date'), 'created_at', $start, $end);
                    });
                });
            } else {
                $content = $this->approvedReels($userId, $start, $end);
            }
            $creator[$table] = $content->count();

            $likes = $this->interactions('reactions', $table, $type.'_id', $start, $end)
                ->where('reactions.reaction_type', Reaction::LIKE_TYPE)
                ->whereNull('reactions.post_comment_id')->whereNull('reactions.reel_comment_id')
                ->whereNull('reactions.'.($type === 'post' ? 'reel_id' : 'post_id'));
            $receivedLikes = (clone $likes)->where($table.'.user_id', $userId)->where('reactions.user_id', '<>', $userId);
            $givenLikes = (clone $likes)->where('reactions.user_id', $userId)->where($table.'.user_id', '<>', $userId);
            $creator['likes'] += (clone $receivedLikes)->count();
            $customer['likes'] += (clone $givenLikes)->count();
            $this->addMonths($months, $givenLikes, 'reactions.created_at');
            $customerLikes[] = (clone $givenLikes)->select($table.'.user_id as creator_id');

            $candidate = $receivedLikes->select('reactions.'.$type.'_id as id')
                ->selectRaw('COUNT(*) AS total')->groupBy('reactions.'.$type.'_id')
                ->orderByDesc('total')->orderBy('reactions.'.$type.'_id')->first();
            if ($candidate) {
                $candidate = array_change_key_case((array) $candidate, CASE_LOWER);
                if ($topContent === null || (int) $candidate['total'] > $topContent['likes']) {
                    $topContent = ['type' => $type, 'id' => (int) $candidate['id'], 'likes' => (int) $candidate['total']];
                }
            }

            $comments = $this->interactions($type.'_comments', $table, $type.'_id', $start, $end);
            $creator['comments'] += (clone $comments)->where($table.'.user_id', $userId)
                ->where($type.'_comments.user_id', '<>', $userId)->count();
            $givenComments = $comments->where($type.'_comments.user_id', $userId)->where($table.'.user_id', '<>', $userId);
            $customer['comments'] += (clone $givenComments)->count();
            $this->addMonths($months, $givenComments, $type.'_comments.created_at');
        }

        $creator['stories'] = $this->approvedStories($userId, $start, $end)->count();
        $financial = $this->payments($start, $end);
        $receivedPayments = (clone $financial)->where('recipient_user_id', $userId);
        $creator['supporters'] = (clone $receivedPayments)->distinct()->count('sender_user_id');
        $creator['tips'] = (clone $receivedPayments)->whereIn('type', [Transaction::TIP_TYPE, Transaction::CHAT_TIP_TYPE])->count();
        $creator += $this->earnings($receivedPayments);
        $creator['top_content'] = $topContent;
        $customer['supported_creators'] = (clone $financial)->where('sender_user_id', $userId)->distinct()->count('recipient_user_id');
        $customer['favourite_creator'] = $this->favouriteCreator($customerLikes[0], $customerLikes[1]);
        ksort($months);
        $customer['busiest_month'] = $months ? (int) array_search(max($months), $months, true) : null;
        $joined = $user->getAttribute('created_at');

        return [
            'creator' => $creator,
            'customer' => $customer,
            'joined_at' => $joined instanceof CarbonInterface ? $joined->toIso8601String() : null,
        ];
    }

    /** Stored timestamps are app-timezone wall-clock values; a frozen period can carry another timezone. */
    private function stamp(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone((string) config('app.timezone', 'UTC'))->format('Y-m-d H:i:s');
    }

    private function during(Builder $query, string $column, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where($column, '>=', $this->stamp($start))
            ->where($column, '<', $this->stamp($end));
    }

    private function interactions(string $table, string $content, string $foreignKey, CarbonInterface $start, CarbonInterface $end): Builder
    {
        $query = $this->during(DB::table($table)->join($content, $content.'.id', '=', $table.'.'.$foreignKey), $table.'.created_at', $start, $end);
        if ($content === 'posts') {
            $query->where('posts.status', Post::APPROVED_STATUS)->where(function (Builder $query) use ($end): void {
                $query->whereNull('posts.release_date')->orWhere('posts.release_date', '<', $this->stamp($end));
            });
        } elseif ($content === 'reels') {
            $query->where('reels.status', Reel::APPROVED_STATUS);
        }

        return $query;
    }

    private function approvedReels(int $userId, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $this->during(DB::table('reels')->where('user_id', $userId)->where('status', Reel::APPROVED_STATUS), 'created_at', $start, $end);
    }

    // Approved stories always have published_at: set on approval, backfilled from created_at for legacy stories.
    private function approvedStories(int $userId, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $this->during(DB::table('stories')->where('user_id', $userId)->where('status', Story::APPROVED_STATUS), 'published_at', $start, $end);
    }

    private function addMonths(array &$months, Builder $query, string $column): void
    {
        $month = 'SUBSTR('.$query->getGrammar()->wrap($column).', 6, 2)';
        foreach ((clone $query)->selectRaw($month.' AS month, COUNT(*) AS total')->groupByRaw($month)->get() as $row) {
            $row = array_change_key_case((array) $row, CASE_LOWER);
            $number = (int) $row['month'];
            $months[$number] = ($months[$number] ?? 0) + (int) $row['total'];
        }
    }

    private function favouriteCreator(Builder $postLikes, Builder $reelLikes): ?array
    {
        $leaders = DB::query()->fromSub($postLikes->unionAll($reelLikes), 'liked_content')
            ->select('creator_id')->selectRaw('COUNT(*) AS total')->groupBy('creator_id')
            ->orderByDesc('total')->orderBy('creator_id')->limit(2)->get()
            ->map(fn ($row) => array_change_key_case((array) $row, CASE_LOWER))->all();
        if (!$leaders || (int) $leaders[0]['total'] < 2
            || (isset($leaders[1]) && (int) $leaders[1]['total'] === (int) $leaders[0]['total'])) {
            return null;
        }

        return ['id' => (int) $leaders[0]['creator_id'], 'likes' => (int) $leaders[0]['total']];
    }

    /** @return EloquentBuilder<Transaction> */
    private function payments(CarbonInterface $start, CarbonInterface $end): EloquentBuilder
    {
        return Transaction::query()->where('status', Transaction::APPROVED_STATUS)
            ->whereIn('type', self::EARNING_TYPES)->where('amount', '>', 0)
            ->whereColumn('sender_user_id', '<>', 'recipient_user_id')
            // Admin-recorded payments move no buyer or creator wallet money, so they are not on-site earnings.
            ->where(fn (EloquentBuilder $query) => $query->whereNull('financial_completion_key')
                ->orWhere('financial_completion_key', 'not like', AdminTransactionLedger::KEY_PREFIX.'%'))
            ->where('created_at', '>=', $this->stamp($start))
            ->where('created_at', '<', $this->stamp($end));
    }

    /** @param EloquentBuilder<Transaction> $payments */
    private function earnings(EloquentBuilder $payments): array
    {
        $totals = [];
        $months = [];
        $payments->select(['id', 'amount', 'taxes', 'currency', 'created_at'])
            ->chunkById(500, function (Collection $payments) use (&$totals, &$months): void {
                foreach ($payments as $payment) {
                    $currency = strtoupper(trim((string) $payment->currency));
                    if (!preg_match('/^[A-Z]{3,8}$/D', $currency)) {
                        continue;
                    }
                    $net = (int) round(PaymentsServiceProvider::getTransactionAmountWithTaxesDeducted($payment) * 100);
                    if ($net <= 0) {
                        continue;
                    }
                    $month = CarbonImmutable::parse($payment->created_at)->month;
                    $totals[$currency] = ($totals[$currency] ?? 0) + $net;
                    $months[$currency][$month] = ($months[$currency][$month] ?? 0) + $net;
                }
            });
        ksort($totals);
        $bestMonths = [];
        foreach ($months as $currency => $amounts) {
            ksort($amounts);
            $bestMonths[$currency] = (int) array_search(max($amounts), $amounts, true);
        }
        ksort($bestMonths);

        return ['earnings' => $totals, 'best_month' => $bestMonths];
    }
}
