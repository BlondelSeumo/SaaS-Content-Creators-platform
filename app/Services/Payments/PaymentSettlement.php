<?php

namespace App\Services\Payments;

use App\Model\ReferralCodeUsage;
use App\Model\Reward;
use App\Model\Subscription;
use App\Model\Transaction;
use App\Model\User;
use App\Model\Wallet;
use App\Providers\PaymentsServiceProvider;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PaymentSettlement
{
    use DetectsConcurrencyErrors;

    use DetectsLostConnections;

    /** The callback contains local entitlement writes only; verify providers before calling. */
    public function complete(Transaction $source, ?callable $localEntitlement = null, ?string $completionKey = null): Transaction
    {
        $attributes = $source->getAttributes();
        $sourceId = $source->exists ? $source->getKey() : null;
        $dirty = $source->getDirty();
        try {
            $settled = $source->getConnection()->transaction(function () use ($sourceId, $attributes, $dirty, $localEntitlement, $completionKey): Transaction {
                $canonical = $sourceId ? Transaction::query()->whereKey($sourceId)->firstOrFail()
                    : ($completionKey ? Transaction::query()->where('financial_completion_key', $completionKey)->first() : null);
                $subscriptionId = $canonical ? $canonical->subscription_id : ($attributes['subscription_id'] ?? null);
                $subscription = $subscriptionId
                    ? Subscription::query()->whereKey($subscriptionId)->lockForUpdate()->firstOrFail()
                    : null;
                $transaction = $sourceId
                    ? Transaction::query()->whereKey($sourceId)->lockForUpdate()->firstOrFail()
                    : ($completionKey ? Transaction::query()->where('financial_completion_key', $completionKey)->lockForUpdate()->first() : null);
                if ($transaction && (int) $transaction->subscription_id !== (int) $subscriptionId) {
                    throw new RuntimeException('The payment subscription changed during settlement.');
                }
                if ($transaction && ($transaction->financial_completed_at || $transaction->status === Transaction::REFUNDED_STATUS)) {
                    return $transaction;
                }
                if (!$transaction) {
                    $transaction = new Transaction;
                    $transaction->setRawAttributes($attributes);
                    $transaction->status = Transaction::INITIATED_STATUS;
                    $this->save($transaction);
                } else {
                    // Prices, ownership and tax snapshots come from the locked source, not a stale callback model.
                    foreach ($dirty as $key => $value) {
                        if (preg_match('/^(stripe_|paypal_|ccbill_|nowpayments_|yookassa_|mollie_|flutterwave_|coingate_|xendit_|paddle_|cryptocom_|mercado_|verotel_|razorpay_)/', $key)) {
                            $transaction->setAttribute($key, $value);
                        }
                    }
                }

                $beneficiaryId = $this->withoutBlockingPayment(
                    $transaction,
                    'attribution',
                    fn () => app(ReferralRewards::class)->beneficiaryForTransaction($transaction),
                    false
                );
                $participantIds = array_values(array_unique(array_filter([
                    (int) $transaction->sender_user_id, (int) $transaction->recipient_user_id,
                    $beneficiaryId ?: null,
                ])));
                sort($participantIds);
                User::query()->whereIn('id', $participantIds)->orderBy('id')->lockForUpdate()->get();
                $wallets = Wallet::query()->whereIn('user_id', $participantIds)->orderBy('user_id')->lockForUpdate()->get()->keyBy('user_id');
                $amount = (int) round((float) $transaction->amount * 100);
                if ($amount < 0) {
                    throw new RuntimeException('A payment cannot settle a negative amount.');
                }
                if ($transaction->payment_provider === Transaction::CREDIT_PROVIDER && $transaction->type !== Transaction::WITHDRAWAL_TYPE) {
                    $buyer = $wallets->get((int) $transaction->sender_user_id);
                    if (!$buyer || (int) round((float) $buyer->total * 100) < $amount) {
                        throw ValidationException::withMessages(['amount' => __("You don't have enough money to pay with credit for this transaction. Please try with another payment method")]);
                    }
                    if (PaymentsServiceProvider::isSubscriptionPayment($transaction->type)
                        && Subscription::query()->where('sender_user_id', $transaction->sender_user_id)
                            ->where('recipient_user_id', $transaction->recipient_user_id)
                            ->whereIn('status', [Subscription::ACTIVE_STATUS, Subscription::CANCELED_STATUS])
                            ->where('expires_at', '>', now())->lockForUpdate()->exists()) {
                        throw ValidationException::withMessages(['subscription' => __('You already have an active subscription for this user.')]);
                    }
                    $resource = match ($transaction->type) {
                        Transaction::POST_UNLOCK => 'post_id',
                        Transaction::MESSAGE_UNLOCK => 'user_message_id',
                        Transaction::STREAM_ACCESS => 'stream_id',
                        default => null,
                    };
                    if ($resource && Transaction::query()->where('sender_user_id', $transaction->sender_user_id)
                        ->where('type', $transaction->type)->where($resource, $transaction->getAttribute($resource))
                        ->where('status', Transaction::APPROVED_STATUS)->where('id', '!=', $transaction->id)->lockForUpdate()->exists()) {
                        throw ValidationException::withMessages(['amount' => __('You have already purchased this content.')]);
                    }
                    if ($amount > 0 && $buyer->decrement('total', $amount / 100) !== 1) {
                        throw new RuntimeException('The buyer wallet could not be debited.');
                    }
                }
                if ($transaction->type !== Transaction::WITHDRAWAL_TYPE) {
                    $receiver = $wallets->get((int) $transaction->recipient_user_id);
                    if (!$receiver) {
                        throw new RuntimeException('The payment recipient wallet is unavailable.');
                    }
                    if ($receiver->total === null) {
                        $receiver->total = 0;
                        $this->save($receiver);
                    }
                    $net = PaymentsServiceProvider::getTransactionAmountWithTaxesDeducted($transaction);
                    if ($net > 0 && $receiver->increment('total', $net) !== 1) {
                        throw new RuntimeException('The recipient wallet could not be credited.');
                    }
                }
                if ($localEntitlement) {
                    $localEntitlement($transaction, $subscription);
                }
                $transaction->status = Transaction::APPROVED_STATUS;
                $transaction->financial_completion_key = $completionKey ?: 'payment:'.$transaction->id;
                $transaction->financial_completed_at = now();
                $this->save($transaction);
                if ($beneficiaryId !== false) {
                    $this->awardReferral($transaction);
                }

                return $transaction->fresh();
            }, 3);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new PaymentSettlementException('The verified payment could not be settled locally.', 0, $exception);
        }
        $source->setRawAttributes($settled->getAttributes(), true);
        $source->exists = true;
        $source->setRelations([]);

        return $source;
    }

    /**
     * Only verified full reversals may recover a commission. Provider refund lists recover it once their
     * refunds together cover the charge; a later full event can follow a partial one.
     */
    public function reverse(Transaction $source, ?callable $localReversal = null, bool $reverseCommission = true, array $refundEvents = []): Transaction
    {
        try {
            $reversed = $source->getConnection()->transaction(function () use ($source, $localReversal, $reverseCommission, $refundEvents): Transaction {
                $canonical = Transaction::query()->whereKey($source->getKey())->firstOrFail();
                $subscription = $canonical->subscription_id
                    ? Subscription::query()->whereKey($canonical->subscription_id)->lockForUpdate()->first()
                    : null;
                $transaction = Transaction::query()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();
                if ((int) $transaction->subscription_id !== (int) $canonical->subscription_id) {
                    throw new RuntimeException('The payment subscription changed during reversal.');
                }
                $recoverCommission = $refundEvents ? $this->refundsCoverCharge($transaction, $refundEvents) : $reverseCommission;
                $referrerIds = $this->withoutBlockingPayment($transaction, 'recovery lookup', function () use ($transaction): array {
                    // Reward beneficiaries and links are immutable; lock reward rows after wallets, as completion does.
                    $rewards = Reward::query()->where('transaction_id', $transaction->id)
                        ->whereNotNull('generation_key')->get(['to_user_id', 'referral_code_usage_id']);
                    $usageId = $rewards->pluck('referral_code_usage_id')->filter()->first();
                    if ($usageId) {
                        ReferralCodeUsage::query()->whereKey($usageId)->lockForUpdate()->first();
                    }

                    return $rewards->pluck('to_user_id')->all();
                }, false);
                $participantIds = array_values(array_unique(array_filter(array_merge([
                    (int) $transaction->sender_user_id, (int) $transaction->recipient_user_id,
                ], $referrerIds ?: []))));
                sort($participantIds);
                User::query()->whereIn('id', $participantIds)->orderBy('id')->lockForUpdate()->get();
                $wallets = Wallet::query()->whereIn('user_id', $participantIds)->orderBy('user_id')->lockForUpdate()->get()->keyBy('user_id');
                $wasApproved = $transaction->status === Transaction::APPROVED_STATUS;
                $transaction->status = Transaction::REFUNDED_STATUS;
                $ledgerOnly = str_starts_with((string) $transaction->financial_completion_key, AdminTransactionLedger::KEY_PREFIX);
                if ($wasApproved && !$ledgerOnly) {
                    // Take back exactly what completion credited; an already withdrawn credit leaves a negative balance.
                    if ($transaction->type !== Transaction::WITHDRAWAL_TYPE) {
                        $receiver = $wallets->get((int) $transaction->recipient_user_id);
                        $net = PaymentsServiceProvider::getTransactionAmountWithTaxesDeducted($transaction);
                        if ($net > 0 && (!$receiver || $receiver->decrement('total', $net) !== 1)) {
                            throw new RuntimeException('The reversed recipient credit could not be deducted.');
                        }
                    }
                    if ($localReversal) {
                        $localReversal($transaction, $subscription);
                    }
                }
                $this->save($transaction);
                if ($recoverCommission && $transaction->financial_completed_at && $referrerIds !== false) {
                    $this->withoutBlockingPayment(
                        $transaction,
                        'recovery',
                        fn () => app(ReferralRewards::class)->reverseForTransaction($transaction)
                    );
                }

                return $transaction->fresh();
            }, 3);
        } catch (\Throwable $exception) {
            throw new PaymentSettlementException('The verified reversal could not be settled locally.', 0, $exception);
        }
        $source->setRawAttributes($reversed->getAttributes(), true);
        $source->setRelations([]);

        return $source;
    }

    /** Amounts are integer cents. The verified refunds of one provider call recover the commission once they cover the charge. */
    private function refundsCoverCharge(Transaction $transaction, array $refunds): bool
    {
        $limit = (int) round((float) $transaction->amount * 100);
        $amounts = [];
        foreach ($refunds as $refund) {
            $id = $refund['id'] ?? null;
            if (strtoupper((string) ($refund['currency'] ?? '')) !== strtoupper((string) $transaction->currency)
                || !is_int($refund['amount'] ?? null) || $refund['amount'] < 0 || $refund['amount'] > $limit) {
                throw new RuntimeException('The verified refund does not match the payment amount or currency.');
            }
            if (!is_string($id) || $id === '' || strlen($id) > 191 || ($refund['status'] ?? null) !== 'processed') {
                throw new RuntimeException('The verified refund identity is unavailable.');
            }
            if (isset($amounts[$id]) && $amounts[$id] !== $refund['amount']) {
                throw new RuntimeException('The verified refund conflicts with another refund using the same identity.');
            }
            $amounts[$id] = $refund['amount'];
        }

        return $limit > 0 && array_sum($amounts) >= $limit;
    }

    /** Award the referral decision for a completed payment; a failure is logged and never blocks the payment. */
    public function awardReferral(Transaction $transaction): void
    {
        $this->withoutBlockingPayment(
            $transaction,
            'award',
            fn () => app(ReferralRewards::class)->awardForTransaction($transaction)
        );
    }

    /**
     * Referral work runs in its own savepoint so its failure leaves the payment or refund settled
     * without the commission. A deadlock or lost connection aborts the whole settlement for retry.
     */
    private function withoutBlockingPayment(Transaction $transaction, string $operation, callable $callback, mixed $fallback = null): mixed
    {
        try {
            return $transaction->getConnection()->transaction(fn () => $callback());
        } catch (\Throwable $exception) {
            if ($this->causedByConcurrencyError($exception) || $this->causedByLostConnection($exception)) {
                throw $exception;
            }
            Log::channel('payments')->error('Referral '.$operation.' failed; the payment was settled without it.', [
                'transaction_id' => $transaction->getKey(),
                'error' => $exception->getMessage(),
            ]);

            return $fallback;
        }
    }

    private function save(\Illuminate\Database\Eloquent\Model $model): void
    {
        if (!$model->save()) {
            throw new RuntimeException('The financial state could not be saved.');
        }
    }
}
