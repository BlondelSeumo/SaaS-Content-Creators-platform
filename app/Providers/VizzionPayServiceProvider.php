<?php

namespace App\Providers;

use App\Model\Transaction;
use Illuminate\Support\Facades\Http;

class VizzionPayServiceProvider
{
    public const API_BASE_URI = 'https://app.vizzionpay.com.br/api/v1';

    public static function createPayment(Transaction $transaction, ?string $phone = null, ?string $document = null): array
    {
        $client = [
            'name' => $transaction->sender->name,
            'email' => $transaction->sender->email,
        ];
        if ($phone !== null && trim($phone) !== '') {
            $client['phone'] = self::phone($phone);
        }
        if ($document !== null) {
            $client['document'] = $document;
        }

        // The API accepts reais, whereas all comparisons in this integration use cents.
        $payload = [
            'identifier' => $transaction->vizzionpay_reference,
            'amount' => round((float) $transaction->amount * 100) / 100,
            'client' => $client,
            'metadata' => ['provider' => 'JustFans', 'orderId' => (string) $transaction->id],
            'callbackUrl' => self::callbackUrl(),
        ];

        // Do not retry POST: the documented identifier is not an idempotency guarantee.
        return self::request('POST', '/gateway/pix/receive', $payload);
    }

    /**
     * Brazilian numbers go in the documented national form (area code and number, digits only), with or without +55;
     * other countries keep their international form, as the API expects for international sales.
     */
    public static function phone(string $phone): string
    {
        $phone = trim($phone);
        $digits = preg_replace('/\D/', '', $phone);
        $international = str_starts_with($phone, '+');
        if (str_starts_with($digits, '55') && in_array(strlen($digits), [12, 13], true)) {
            return substr($digits, 2);
        }

        return !$international && in_array(strlen($digits), [10, 11], true) ? $digits : $phone;
    }

    /** The env override lets a local install receive callbacks through a public tunnel. */
    public static function callbackUrl(): string
    {
        return config('services.vizzionpay.webhook_url') ?: route('vizzionpay.payment.update');
    }

    public static function getPayment(?string $paymentId, string $reference): array
    {
        return self::request('GET', '/gateway/transactions', $paymentId
            ? ['id' => $paymentId]
            : ['clientIdentifier' => $reference]);
    }

    private static function request(string $method, string $path, array $data): array
    {
        $request = Http::baseUrl(self::API_BASE_URI)
            ->acceptJson()->asJson()->connectTimeout(10)->timeout(30)
            ->withHeaders([
                'x-public-key' => (string) getSetting('payments.vizzionpay_public_key'),
                'x-secret-key' => (string) getSetting('payments.vizzionpay_secret_key'),
            ])->withoutRedirecting();
        $response = $method === 'GET' ? $request->get($path, $data) : $request->post($path, $data);

        // Do not throw the HTTP client's exception: it can include private response data.
        $payload = $response->json();
        $result = [
            'http_status' => $response->status(),
            'data' => is_array($payload) ? $payload : [],
        ];
        if (!is_array($payload)) {
            // A firewall page (e.g. Cloudflare "Access blocked" for a disallowed location) is identified by its title only.
            preg_match('#<title>(.*?)</title>#is', $response->body(), $title);
            preg_match('#<h1[^>]*>(.*?)</h1>#is', $response->body(), $heading);
            $result['content_type'] = mb_substr((string) $response->header('Content-Type'), 0, 100);
            $result['page'] = mb_substr(trim(html_entity_decode(strip_tags(($heading[1] ?? '') ?: ($title[1] ?? '')))), 0, 100);
            $result['server'] = mb_substr((string) $response->header('Server'), 0, 50);
        }
        return $result;
    }
}
