<?php

namespace App\Services\Payments;

use App\Model\Transaction;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AdminTransactionLedger
{
    /** Completion-key prefix of records approved through this ledger. */
    public const KEY_PREFIX = 'admin-ledger:';

    /** Admin records describe money handled elsewhere; only their referral effect is applied here. */
    public function create(array $data): Transaction
    {
        return (new Transaction)->getConnection()->transaction(function () use ($data): Transaction {
            $transaction = new Transaction($data);
            $this->save($transaction);
            if ($transaction->status === Transaction::APPROVED_STATUS) {
                $this->recordApproval($transaction);
            }

            return $transaction->fresh();
        }, 3);
    }

    public function update(Transaction $source, array $data): Transaction
    {
        $originalStatus = $source->getRawOriginal('status');
        $updated = $source->getConnection()->transaction(function () use ($source, $data, $originalStatus): Transaction {
            $transaction = $source->newQuery()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();
            $status = $data['status'] ?? $transaction->status;
            if ($status !== $transaction->status
                && ($originalStatus !== $transaction->status
                    || ($transaction->status === Transaction::REFUNDED_STATUS && $status === Transaction::APPROVED_STATUS))) {
                throw ValidationException::withMessages(['data.status' => __('This payment transaction has already been processed.')]);
            }
            $firstApproval = $status === Transaction::APPROVED_STATUS
                && $transaction->status !== Transaction::APPROVED_STATUS
                && $transaction->financial_completed_at === null;
            // Only records approved through this ledger; provider-settled payments need a verified provider refund.
            $ledgerRefund = $status === Transaction::REFUNDED_STATUS
                && $transaction->status === Transaction::APPROVED_STATUS
                && str_starts_with((string) $transaction->financial_completion_key, self::KEY_PREFIX);
            $transaction->fill($data);
            $this->save($transaction);
            if ($firstApproval) {
                $this->recordApproval($transaction);
            }
            if ($ledgerRefund) {
                // The record moved no buyer or creator money, so the reversal recovers only the commission.
                app(PaymentSettlement::class)->reverse($transaction);
            }

            return $transaction->fresh();
        }, 3);
        $source->setRawAttributes($updated->getAttributes(), true);
        $source->setRelations([]);

        return $source;
    }

    private function recordApproval(Transaction $transaction): void
    {
        $transaction->financial_completed_at = now();
        $transaction->financial_completion_key = self::KEY_PREFIX.$transaction->getKey();
        $this->save($transaction);
        app(PaymentSettlement::class)->awardReferral($transaction);
    }

    private function save(Transaction $transaction): void
    {
        if (!$transaction->save()) {
            throw new RuntimeException('The admin transaction could not be saved.');
        }
    }
}
