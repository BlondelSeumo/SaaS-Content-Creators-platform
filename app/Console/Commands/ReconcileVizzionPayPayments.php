<?php

namespace App\Console\Commands;

use App\Model\Transaction;
use App\Services\Payments\VizzionPayPayments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ReconcileVizzionPayPayments extends Command
{
    protected $signature = 'payments:reconcile-vizzionpay {--limit=5}';

    protected $description = 'Recover VizzionPay payments with missing callbacks using bounded status checks.';

    public function handle(VizzionPayPayments $payments): int
    {
        if (!Schema::hasColumn('transactions', 'vizzionpay_reference')
            || !getSetting('payments.vizzionpay_public_key') || !getSetting('payments.vizzionpay_secret_key')) {
            return self::SUCCESS;
        }
        $transactions = Transaction::query()->where('payment_provider', Transaction::VIZZIONPAY_PROVIDER)
            ->whereNotNull('vizzionpay_reference')
            ->whereIn('status', [Transaction::INITIATED_STATUS, Transaction::PENDING_STATUS])
            ->where('vizzionpay_review_required', false)
            ->where('created_at', '<=', now()->subMinutes(5))
            ->where(function ($query) {
                $query->whereNull('vizzionpay_last_checked_at')
                    ->orWhere(fn ($query) => $query->where('vizzionpay_reconcile_attempts', '<', 2)
                        ->where('vizzionpay_last_checked_at', '<=', now()->subMinutes(15)))
                    ->orWhere('vizzionpay_last_checked_at', '<=', now()->subHour());
            })->orderBy('vizzionpay_last_checked_at')->orderBy('id')
            ->limit(max(1, min(5, (int) $this->option('limit'))))->get();

        foreach ($transactions as $transaction) {
            try {
                $payments->reconcile($transaction);
            } catch (Throwable $exception) {
                Log::channel('payments')->warning('VizzionPay reconciliation needs review.', ['transaction_id' => $transaction->id]);
            }
        }
        return self::SUCCESS;
    }
}
