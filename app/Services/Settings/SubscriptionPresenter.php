<?php

namespace App\Services\Settings;

use App\Model\Subscription;
use App\Model\Transaction;
use App\Providers\GenericHelperServiceProvider;
use App\Providers\SettingsServiceProvider;

class SubscriptionPresenter
{
    public function present(Subscription $subscription, string $activeTab, int $viewerId): array
    {
        $profileUser = $activeTab === 'subscriptions'
            ? $subscription->creator
            : $subscription->subscriber;
        [$nextPaymentLabel, $nextPaymentDate] = $this->getNextPayment($subscription);

        return [
            'id' => $subscription->id,
            'provider' => $subscription->provider,
            'profileName' => $profileUser->name ?? '—',
            'profileHandle' => $profileUser?->username ? '@'.$profileUser->username : null,
            'profileAvatar' => $profileUser?->avatar,
            'profileUrl' => $profileUser ? route('profile', ['username' => $profileUser->username]) : null,
            'statusClass' => $this->getStatusClass($subscription),
            'statusLabel' => $this->getStatusLabel($subscription),
            'providerLabel' => $subscription->provider ? ucfirst($subscription->provider) : null,
            'nextPaymentLabel' => $nextPaymentLabel,
            'nextPaymentDate' => $nextPaymentDate,
            'priceLabel' => SettingsServiceProvider::getWebsiteFormattedAmount(number_format((float) $subscription->amount, 2, '.', ',')),
            'periodLabel' => $this->getPeriodLabel($subscription),
            'canCancel' => $this->canCancel($subscription, $viewerId),
        ];
    }

    protected function getStatusClass(Subscription $subscription): string
    {
        return match ($subscription->status) {
            Subscription::ACTIVE_STATUS => 'success',
            Subscription::PENDING_STATUS => 'info',
            'update-needed',
            Subscription::SUSPENDED_STATUS => 'warning',
            Subscription::FAILED_STATUS => 'danger',
            default => 'secondary',
        };
    }

    protected function getStatusLabel(Subscription $subscription): string
    {
        return match ($subscription->status) {
            Subscription::ACTIVE_STATUS => __('Active'),
            Subscription::PENDING_STATUS => __('Pending'),
            'update-needed' => __('Update needed'),
            Subscription::CANCELED_STATUS => __('Canceled'),
            Subscription::SUSPENDED_STATUS => __('Suspended'),
            Subscription::EXPIRED_STATUS => __('Expired'),
            Subscription::FAILED_STATUS => __('Failed'),
            default => ucfirst(__($subscription->status)),
        };
    }

    /**
     * One column replaces "Renews" and "Expires at": what happens next and when.
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected function getNextPayment(Subscription $subscription): array
    {
        if (in_array($subscription->status, [Subscription::PENDING_STATUS, 'update-needed'], true)) {
            return [__('Awaiting payment'), null];
        }
        if (!$subscription->expires_at) {
            return [null, null];
        }
        $date = GenericHelperServiceProvider::userDate($subscription->expires_at)->format('M j, Y');

        return match (true) {
            $subscription->status === Subscription::ACTIVE_STATUS => [__('Renews'), $date],
            $subscription->status === Subscription::CANCELED_STATUS && $subscription->expires_at->isFuture() => [__('Access ends'), $date],
            default => [__('Ended'), $date],
        };
    }

    protected function getPeriodLabel(Subscription $subscription): ?string
    {
        return match ($subscription->type) {
            Transaction::ONE_MONTH_SUBSCRIPTION => __('/mo'),
            Transaction::THREE_MONTHS_SUBSCRIPTION => __('/3 mo'),
            Transaction::SIX_MONTHS_SUBSCRIPTION => __('/6 mo'),
            Transaction::YEARLY_SUBSCRIPTION => __('/yr'),
            default => null,
        };
    }

    protected function canCancel(Subscription $subscription, int $viewerId): bool
    {
        return $subscription->status === Subscription::ACTIVE_STATUS
            && (int) $subscription->sender_user_id === $viewerId;
    }
}
