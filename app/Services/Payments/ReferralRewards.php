<?php

namespace App\Services\Payments;

use App\Model\ReferralCodeUsage;
use App\Model\Reward;
use App\Model\Transaction;
use App\Model\User;
use App\Model\Wallet;
use App\Providers\PaymentsServiceProvider;
use RuntimeException;

class ReferralRewards
{
    public const EARNINGS_MODEL = 'earnings';
    public const SPENDING_MODEL = 'spending';

    /** Resolve attribution before settlement locks its participant wallets in a consistent order. */
    public function beneficiaryForTransaction(Transaction $transaction): ?int
    {
        $referredId = $this->referredId($transaction, $this->model());
        $usage = ReferralCodeUsage::query()->where('used_by', $referredId)->lockForUpdate()->first();
        if (!$usage || !getSetting('payments.referrals_enabled') || (int) getSetting('payments.referrals_fee_percentage') <= 0
            || $this->ineligibleReason($transaction) !== null) {
            return null;
        }
        $referrerId = User::query()->where('referral_code', $usage->referral_code)->value('id');

        return $referrerId && (int) $referrerId !== $referredId ? (int) $referrerId : null;
    }

    /**
     * Called once, at the payment's first financial completion, inside the settlement transaction.
     * The reward row is the only record of the decision: settlement never completes a payment twice,
     * so a payment without a reward is never evaluated again.
     */
    public function awardForTransaction(Transaction $transaction): void
    {
        $transaction->getConnection()->transaction(function () use ($transaction): void {
            $source = $transaction->newQuery()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            if ($source->status !== Transaction::APPROVED_STATUS || $source->financial_completed_at === null) {
                throw new RuntimeException('Referral evaluation requires a completed, approved payment.');
            }

            $model = $this->model();
            $percentage = (int) getSetting('payments.referrals_fee_percentage');
            $referredId = $this->referredId($source, $model);
            $usage = ReferralCodeUsage::query()->where('used_by', $referredId)->lockForUpdate()->first();
            $referrer = $usage ? User::query()->where('referral_code', $usage->referral_code)->first() : null;
            $baseCents = $this->cents(PaymentsServiceProvider::getTransactionAmountWithTaxesDeducted($source));

            $reason = $this->ineligibleReason($source);
            if (!getSetting('payments.referrals_enabled')) {
                $reason = 'disabled';
            } elseif ($percentage <= 0) {
                $reason = 'zero_percentage';
            } elseif ($reason === null && $baseCents <= 0) {
                $reason = 'zero_amount';
            } elseif ($reason === null && !$usage) {
                $reason = 'no_attribution';
            } elseif ($reason === null && !$referrer) {
                $reason = 'missing_referrer';
            } elseif ($reason === null && (int) $referrer->id === $referredId) {
                $reason = 'self_referral';
            }
            $months = (int) getSetting('payments.referrals_apply_for_months');
            if ($reason === null && $months > 0
                && $source->financial_completed_at->copy()->subMonths($months)->greaterThanOrEqualTo($usage->created_at)) {
                $reason = 'expired';
            }

            $existing = Reward::query()->where('transaction_id', $source->id)->lockForUpdate()->first();
            if ($existing) {
                $reason = 'existing_reward';
            }
            $capCents = $this->cents(getSetting('payments.referrals_fee_limit'));
            if ($reason === null && $capCents < 0) {
                $reason = 'invalid_cap';
            }
            $rewardCents = intdiv($baseCents * max(0, $percentage) + 50, 100);
            if ($reason === null && $capCents > 0) {
                $remaining = $capCents - $this->consumedCents($referredId, (int) $referrer->id);
                if ($remaining <= 0) {
                    $reason = 'cap_exhausted';
                } else {
                    $rewardCents = min($rewardCents, $remaining);
                }
            }
            if ($reason === null && $rewardCents <= 0) {
                $reason = 'zero_cent_award';
            }

            if ($reason !== null) {
                return;
            }

            // Obtain user foreign-key locks before wallet locks, matching the withdrawal paths.
            $reward = Reward::query()->create([
                'from_user_id' => $referredId,
                'to_user_id' => $referrer->id,
                'transaction_id' => $source->id,
                'referral_code_usage_id' => $usage->id,
                'reward_type' => $model === self::SPENDING_MODEL ? Reward::SPENDING_PERCENTAGE_REWARD_TYPE : Reward::FEE_PERCENTAGE_REWARD_TYPE,
                'generation_key' => 'payment:'.$source->id,
                'commission_percentage' => $percentage,
                'commission_base_amount' => $this->amount($baseCents),
                'currency' => $source->currency,
                'amount' => $this->amount($rewardCents),
                'reversed_amount' => '0.00',
            ]);
            if (!$reward->exists) {
                throw new RuntimeException('The referral reward could not be saved.');
            }
            if ($this->wallet((int) $referrer->id)->increment('total', $rewardCents / 100) !== 1) {
                throw new RuntimeException('The referral wallet could not be credited.');
            }
        }, 3);
    }

    /** The caller must verify a full refund/chargeback; partial refunds do not invoke this operation. */
    public function reverseForTransaction(Transaction $transaction): void
    {
        $transaction->getConnection()->transaction(function () use ($transaction): void {
            $source = $transaction->newQuery()->whereKey($transaction->getKey())->lockForUpdate()->firstOrFail();
            if ($source->status !== Transaction::REFUNDED_STATUS || $source->financial_completed_at === null) {
                throw new RuntimeException('Referral recovery requires a completed, fully reversed payment.');
            }
            $rewardQuery = Reward::query()->where('transaction_id', $source->id)->where('generation_key', 'payment:'.$source->id);
            // Lock the referral link before the reward, in the order the award takes them.
            $usageId = (clone $rewardQuery)->value('referral_code_usage_id');
            if ($usageId) {
                ReferralCodeUsage::query()->whereKey($usageId)->lockForUpdate()->first();
            }
            $reward = $rewardQuery->lockForUpdate()->first();
            // A deleted referrer's debt is written off with their wallet; the refund itself still completes.
            if (!$reward || $reward->to_user_id === null) {
                return;
            }
            $awardCents = $this->cents($reward->amount);
            $remaining = $awardCents - $this->cents($reward->reversed_amount);
            if ($remaining <= 0) {
                return;
            }
            if ($this->wallet((int) $reward->to_user_id)->decrement('total', $remaining / 100) !== 1) {
                throw new RuntimeException('The referral wallet could not be debited.');
            }
            $reward->forceFill(['reversed_amount' => $this->amount($awardCents), 'reversed_at' => now()]);
            if (!$reward->save()) {
                throw new RuntimeException('The referral recovery could not be saved.');
            }
        }, 3);
    }

    private function model(): string
    {
        $model = getSetting('payments.referrals_commission_model', self::EARNINGS_MODEL);
        if (!in_array($model, [self::EARNINGS_MODEL, self::SPENDING_MODEL], true)) {
            throw new RuntimeException('The referral commission model is invalid.');
        }
        return $model;
    }

    private function referredId(Transaction $transaction, string $model): int
    {
        return (int) ($model === self::SPENDING_MODEL ? $transaction->sender_user_id : $transaction->recipient_user_id);
    }

    private function ineligibleReason(Transaction $transaction): ?string
    {
        if (!in_array($transaction->type, [
            Transaction::ONE_MONTH_SUBSCRIPTION, Transaction::THREE_MONTHS_SUBSCRIPTION,
            Transaction::SIX_MONTHS_SUBSCRIPTION, Transaction::YEARLY_SUBSCRIPTION,
            Transaction::SUBSCRIPTION_RENEWAL, Transaction::TIP_TYPE, Transaction::CHAT_TIP_TYPE,
            Transaction::POST_UNLOCK, Transaction::MESSAGE_UNLOCK, Transaction::STREAM_ACCESS,
        ], true)) {
            return 'ineligible_type';
        }
        if ((int) $transaction->sender_user_id === (int) $transaction->recipient_user_id) {
            return 'self_payment';
        }
        return (float) $transaction->amount > 0 ? null : 'zero_amount';
    }

    private function consumedCents(int $referredId, int $referrerId): int
    {
        $consumed = 0;
        Reward::query()->where('from_user_id', $referredId)->where('to_user_id', $referrerId)
            ->whereIn('reward_type', [Reward::FEE_PERCENTAGE_REWARD_TYPE, Reward::SPENDING_PERCENTAGE_REWARD_TYPE])
            ->select(['id', 'amount', 'reversed_amount'])->lockForUpdate()->chunkById(500, function ($rewards) use (&$consumed): void {
                foreach ($rewards as $reward) {
                    $consumed += $this->cents($reward->amount) - $this->cents($reward->reversed_amount);
                }
            });
        return $consumed;
    }

    private function wallet(int $userId): Wallet
    {
        $wallet = Wallet::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
        if ($wallet->total === null) {
            $wallet->total = 0;
            if (!$wallet->save()) {
                throw new RuntimeException('The referral wallet could not be initialized.');
            }
        }
        return $wallet;
    }

    private function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
