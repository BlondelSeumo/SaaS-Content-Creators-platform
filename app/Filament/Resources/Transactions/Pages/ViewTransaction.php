<?php

namespace App\Filament\Resources\Transactions\Pages;

use App\Filament\Resources\Transactions\TransactionResource;
use App\Model\Transaction;
use App\Services\Payments\VizzionPayPayments;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;
use Throwable;

class ViewTransaction extends ViewRecord
{
    protected static string $resource = TransactionResource::class;

    protected function getActions(): array
    {
        return [
            EditAction::make(),
            Action::make('checkVizzionPay')
                ->label(__('Check VizzionPay status'))
                ->icon('heroicon-o-arrow-path')
                ->authorize('update')
                ->visible(function (): bool {
                    $record = $this->getRecord();

                    return $record instanceof Transaction
                        && $record->payment_provider === Transaction::VIZZIONPAY_PROVIDER
                        && (bool) $record->vizzionpay_reference
                        && $record->status !== Transaction::REFUNDED_STATUS;
                })
                ->requiresConfirmation()
                ->modalDescription(__('Check the existing payment with VizzionPay. This does not create a charge or send a refund. Provider checks remain rate limited.'))
                ->action(fn () => $this->checkVizzionPay()),
        ];
    }

    public function checkVizzionPay(): void
    {
        $record = $this->getRecord();
        // This public Livewire method must also reject calls made without the visible action.
        Gate::authorize('update', $record);
        abort_unless($record instanceof Transaction && $record->payment_provider === Transaction::VIZZIONPAY_PROVIDER, 404);

        try {
            app(VizzionPayPayments::class)->reconcile($record, manual: true);
        } catch (Throwable $exception) {
            Notification::make()->title(__('The payment could not be verified. Contact support before paying again.'))->danger()->send();
            return;
        }
        $this->refreshFormData(['status', 'vizzionpay_provider_status', 'vizzionpay_review_required']);
        Notification::make()->title(__('Saved payment status: :status', ['status' => __('admin.resources.transaction.status_labels.'.str_replace('-', '_', $record->status))]))
            ->body(__('Checks may be delayed by the provider rate limit. An unresolved payment still requires review.'))
            ->send();
    }
}
