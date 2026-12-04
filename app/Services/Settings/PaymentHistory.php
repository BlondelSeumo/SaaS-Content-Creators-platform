<?php

namespace App\Services\Settings;

use App\Model\Reward;
use App\Model\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Lists a referrer's commissions next to their payments. Commissions stay reward records; they are
 * read-only history entries, never payments, so they carry no invoice, tax or refund behavior.
 */
class PaymentHistory
{
    public const COMMISSION_TYPE = 'referral_commission';
    public const REVERSED_STATUS = 'reversed';
    private const REWARD_TYPES = [Reward::FEE_PERCENTAGE_REWARD_TYPE, Reward::SPENDING_PERCENTAGE_REWARD_TYPE];

    /** Users without commissions keep the plain payments query. */
    public function hasCommissions(int $userId): bool
    {
        return Reward::query()->where('to_user_id', $userId)->whereIn('reward_type', self::REWARD_TYPES)->exists();
    }

    /** @return Builder<Reward> */
    public function commissions(int $userId, array $filters): Builder
    {
        $query = Reward::query()->where('to_user_id', $userId)->whereIn('reward_type', self::REWARD_TYPES);
        $status = $filters['status'] ?? 'all';
        $excluded = !in_array($status, ['all', Transaction::APPROVED_STATUS, self::REVERSED_STATUS], true)
            || !in_array($filters['type'] ?? 'all', ['all', self::COMMISSION_TYPE], true)
            || !in_array($filters['direction'] ?? 'all', ['all', 'incoming'], true);
        if ($excluded) {
            return $query->whereRaw('1 = 0');
        }
        if ($status === self::REVERSED_STATUS) {
            $query->where('reversed_amount', '>', 0);
        } elseif ($status === Transaction::APPROVED_STATUS) {
            $query->where(fn ($active) => $active->whereNull('reversed_amount')->orWhere('reversed_amount', '<=', 0));
        }

        return $query;
    }

    /**
     * Pages payments and commissions together by date or amount.
     *
     * @param  Builder<Transaction>  $transactions
     * @param  Builder<Reward>  $commissions
     * @return LengthAwarePaginator<int, Transaction|Reward>
     */
    public function paginate(Builder $transactions, Builder $commissions, string $sort, int $perPage = 10): LengthAwarePaginator
    {
        $entries = $this->entries($transactions, 'transaction')->unionAll($this->entries($commissions, 'commission'));
        $page = $transactions->toBase()->newQuery()->fromSub($entries, 'payment_entries');
        match ($sort) {
            'oldest' => $page->orderBy('entry_created_at')->orderBy('entry_id'),
            'amount_desc' => $page->orderByDesc('entry_amount')->orderByDesc('entry_created_at'),
            'amount_asc' => $page->orderBy('entry_amount')->orderByDesc('entry_created_at'),
            default => $page->orderByDesc('entry_created_at')->orderByDesc('entry_id'),
        };
        $paginator = $page->paginate($perPage);
        $ids = collect($paginator->items())->groupBy('entry_kind')->map(fn ($kind) => $kind->pluck('entry_id')->all());
        $models = [
            'transaction' => isset($ids['transaction']) ? (clone $transactions)->reorder()->whereKey($ids['transaction'])->get()->keyBy('id') : collect(),
            'commission' => isset($ids['commission'])
                ? (clone $commissions)->with(['fromUser', 'transaction'])->whereKey($ids['commission'])->get()->keyBy('id')
                : collect(),
        ];

        return $paginator->setCollection(collect($paginator->items())
            ->map(fn ($entry) => $models[$entry->entry_kind]->get($entry->entry_id))
            ->filter()
            ->values());
    }

    private function entries(Builder $query, string $kind): \Illuminate\Database\Query\Builder
    {
        $table = $query->getModel()->getTable();

        return (clone $query)->toBase()->reorder()->select([
            DB::raw("'{$kind}' as entry_kind"),
            $table.'.id as entry_id',
            $table.'.created_at as entry_created_at',
            $table.'.amount as entry_amount',
        ]);
    }
}
