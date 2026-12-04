<?php

namespace App\Providers;

use App\Model\User;
use Illuminate\Support\ServiceProvider;
use Stripe\Account;
use Stripe\AccountLink;
use Stripe\Balance;
use Stripe\Payout;
use Stripe\StripeClient;
use Stripe\StripeObject;
use Stripe\Transfer;

class StripeServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    public static function createStripeClient(): StripeClient
    {
        return new StripeClient([
            'api_key' => getSetting('payments.stripe_secret_key'),
            'stripe_version' => config('services.stripe.api_version'),
        ]);
    }

    public static function subscriptionPeriodEnd(StripeObject|array $subscription): ?int
    {
        $periodEnd = data_get($subscription, 'items.data.0.current_period_end')
            ?? data_get($subscription, 'current_period_end');

        return is_numeric($periodEnd) ? (int) $periodEnd : null;
    }

    public static function invoiceSubscriptionId(StripeObject|array $invoice): ?string
    {
        return self::resourceId(
            data_get($invoice, 'parent.subscription_details.subscription')
                ?? data_get($invoice, 'subscription')
        );
    }

    public static function isSubscriptionRenewalInvoice(StripeObject|array $invoice): bool
    {
        return data_get($invoice, 'billing_reason') === 'subscription_cycle';
    }

    public static function invoicePaymentIntentId(StripeObject|array $invoice): ?string
    {
        $legacyPaymentIntent = self::resourceId(data_get($invoice, 'payment_intent'));
        if ($legacyPaymentIntent !== null) {
            return $legacyPaymentIntent;
        }

        foreach ((array) data_get($invoice, 'payments.data', []) as $payment) {
            if (data_get($payment, 'payment.type') !== 'payment_intent') {
                continue;
            }

            $paymentIntent = self::resourceId(data_get($payment, 'payment.payment_intent'));
            if ($paymentIntent !== null) {
                return $paymentIntent;
            }
        }

        return null;
    }

    private static function resourceId(mixed $resource): ?string
    {
        if (is_string($resource) && $resource !== '') {
            return $resource;
        }

        $id = data_get($resource, 'id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public static function createStripeCustomAccount(User $user): Account
    {
        return self::createStripeClient()->accounts->create([
            'country' => $user->userCountry->country_code,
            'type' => 'custom',
            'email' => $user->email,
            'capabilities' => [
                'card_payments' => ['requested' => true],
                'transfers' => ['requested' => true],
            ],
            'settings' => [
                'payouts' => [
                    'schedule' => [
                        'interval' => 'manual',
                    ],
                ],
            ],
        ]);
    }

    public static function retrieveStripeCustomAccount(string $accountId): Account {
        return self::createStripeClient()->accounts->retrieve($accountId, []);
    }

    /**
     * The account link represents the place where users go through the verification / onboarding process
     * (Stripe hosted UI).
     */
    public static function createStripeAccountLink(string $accountId, string $onboardingType): AccountLink {
        return self::createStripeClient()->accountLinks->create([
            'account' => $accountId,
            'refresh_url' => route('withdrawals.onboarding'),
            'return_url' => route('my.settings', ['type' => 'wallet', 'active' => 'withdraw']),
            'type' => $onboardingType,
        ]);
    }

    public static function createConnectedAccountTransfer($withdrawal, string $accountId = null): Transfer {
        return self::createStripeClient()->transfers->create([
            'amount' => ($withdrawal->amount - $withdrawal->fee) * 100,
            'currency' => getSetting('payments.currency_code'),
            'destination' => $accountId,
            'transfer_group' => $withdrawal->id,
        ]);
    }

    public static function createManualPayout(string $accountId = null): Payout {
        $stripeClient = self::createStripeClient();
        // fetch available amount and currency as there might be the case the connected account have a different currency
        // for his linked card so the amount we transfer to his account might be different as it gets automatically
        // converted to the connected account default currency
        $balanceTransaction = $stripeClient->balance->retrieve([], ['stripe_account' => $accountId]);
        $availableBalance = self::getAvailableStripeBalance($balanceTransaction);
        if(empty($availableBalance)) {
            throw new \Exception("This user does not have any available balance to payout");
        }

        return self::createStripeClient()->payouts->create(
            [
                'amount' => $availableBalance['amount'],
                'currency' => $availableBalance['currency'],
            ],
            ['stripe_account' => $accountId]
        );
    }

    private static function getAvailableStripeBalance(Balance $balance): array|StripeObject {
        $available = [];
        if($balance->available) {
            foreach ($balance->available as $availableBalance) {
                if($availableBalance['amount'] > 0) {
                    return $availableBalance;
                }
            }
        }

        return $available;
    }
}
