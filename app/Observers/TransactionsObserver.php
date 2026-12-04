<?php

namespace App\Observers;

use App\Model\Transaction;
use App\Model\SubscriptionCancellationRequest;
use App\Services\UserBanService;
use App\Services\ChatTipMessages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TransactionsObserver
{
    /**
     * Listen to the Transaction deleting event.
     *
     * @param  Transaction  $transaction
     * @return void
     */
    public function deleting(Transaction $transaction)
    {
        if (SubscriptionCancellationRequest::query()->where('transaction_id', $transaction->id)
            ->where('status', '!=', SubscriptionCancellationRequest::COMPLETED)->exists()) {
            throw ValidationException::withMessages(['transaction' => __('Subscription cancellation is still pending. Confirm billing has stopped before deleting this record.')]);
        }

        // removes invoice along with transaction
        $transaction->invoice()->delete();
    }

    public function saved(Transaction $transaction): void
    {
        if ($transaction->type === Transaction::CHAT_TIP_TYPE && $transaction->status === Transaction::APPROVED_STATUS) {
            $transactionId = (int) $transaction->id;
            DB::afterCommit(function () use ($transactionId): void {
                try {
                    app(ChatTipMessages::class)->record($transactionId);
                } catch (\Throwable $exception) {
                    // Chat delivery must not turn a committed payment into a retryable payment error.
                    Log::error('A completed chat tip could not be added to Messenger.', ['transaction_id' => $transactionId]);
                }
            });
        }

        if ($transaction->subscription_id && ($transaction->wasRecentlyCreated
            || $transaction->wasChanged(['subscription_id', 'status']))) {
            $subscription = $transaction->subscription;
            if ($subscription) {
                app(UserBanService::class)->inheritRenewalStop($subscription, $transaction);
            }
        }
    }
}
