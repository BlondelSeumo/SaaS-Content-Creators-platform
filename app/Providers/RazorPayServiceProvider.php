<?php

namespace App\Providers;

use App\Model\Transaction;
use Illuminate\Support\ServiceProvider;
use Razorpay\Api\Api;
use Razorpay\Api\Errors\SignatureVerificationError;
use Razorpay\Api\Payment;

class RazorPayServiceProvider extends ServiceProvider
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

    private static function createApiClient(): Api {
        return new Api(
            key: getSetting('payments.razorpay_api_key'),
            secret: getSetting('payments.razorpay_api_secret')
        );
    }

    public static function createPaymentLinkByTransaction(Transaction $transaction, string $paymentToken): string
    {
        /** @phpstan-ignore-next-line */
        $paymentLink = self::createApiClient()->paymentLink->create([
            'amount' => self::amountInSubunits($transaction),
            'currency' => $transaction['currency'],
            'accept_partial' => false,
            'reference_id' => $paymentToken,
            'description' => PaymentsServiceProvider::getPaymentDescriptionByTransaction($transaction),
            'customer' => [
                'name' => $transaction->sender->name ?? $transaction->sender->email,
                'email' => $transaction->sender->email,
            ],
            'notify' => [
                'sms' => false,
                'email' => false,
            ],
            'callback_url' => route('payment.checkRazorPayPaymentStatus'),
            'callback_method' => 'get',
        ]);

        return $paymentLink['short_url'];
    }

    /**
     * The amount a payment link is created for; a payment is checked against the same value.
     */
    public static function amountInSubunits(Transaction $transaction): int
    {
        return intval($transaction->amount * 100);
    }

    /**
     * The return URL passes through the buyer's browser, so only Razorpay's
     * signature shows that this payment was made for this payment link.
     *
     * @param array<array-key, mixed> $query
     */
    public static function validReturnSignature(array $query): bool
    {
        // Without a saved secret the signature would be computed with an empty key.
        if (!getSetting('payments.razorpay_api_secret')) {
            return false;
        }

        $signed = ['razorpay_payment_link_id', 'razorpay_payment_link_reference_id', 'razorpay_payment_link_status', 'razorpay_payment_id', 'razorpay_signature'];
        foreach ($signed as $key) {
            if (!is_string($query[$key] ?? null) || $query[$key] === '') {
                return false;
            }
        }

        try {
            /* @phpstan-ignore-next-line */
            self::createApiClient()->utility->verifyPaymentSignature(array_intersect_key($query, array_flip($signed)));
        } catch (SignatureVerificationError) {
            return false;
        }

        return true;
    }

    public static function getPaymentData(string $paymentId): ?Payment {
        /* @phpstan-ignore-next-line */
        return self::createApiClient()->payment->fetch($paymentId);
    }

    public static function verifyWebhookSignature(string $payload, string $signature, string $secret): void
    {
        /* @phpstan-ignore-next-line */
        self::createApiClient()->utility->verifyWebhookSignature($payload, $signature, $secret);
    }
}
