<?php

namespace App\Services\Payments;

use App\Helpers\PaymentHelper;
use App\Http\Controllers\MessengerController;
use App\Model\Post;
use App\Model\Stream;
use App\Model\Transaction;
use App\Model\User;
use App\Model\UserMessage;
use App\Model\Wallet;
use App\Providers\NotificationServiceProvider;
use App\Providers\InvoiceServiceProvider;
use App\Providers\PostsHelperServiceProvider;
use App\Providers\PaymentsServiceProvider;
use App\Providers\VizzionPayServiceProvider;
use App\Services\ConversionTracking\PurchaseConversionService;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use RuntimeException;
use Throwable;

class VizzionPayPayments
{
    public const TYPES = [
        Transaction::DEPOSIT_TYPE, Transaction::TIP_TYPE, Transaction::CHAT_TIP_TYPE,
        Transaction::POST_UNLOCK, Transaction::MESSAGE_UNLOCK, Transaction::STREAM_ACCESS,
    ];

    public function __construct(protected PaymentHelper $payments) {}

    public static function isAvailable(bool $deposit = false): bool
    {
        return (bool) getSetting('payments.vizzionpay_enabled', false)
            && strtoupper((string) config('app.site.currency_code')) === 'BRL'
            && trim((string) getSetting('payments.vizzionpay_public_key')) !== ''
            && trim((string) getSetting('payments.vizzionpay_secret_key')) !== ''
            && ($deposit || !getSetting('payments.vizzionpay_checkout_disabled', false));
    }

    /**
     * Digits of a check-digit-valid CPF (11) or CNPJ (14), or null. Formatting characters are allowed;
     * the document is sent to VizzionPay and never stored.
     */
    public static function normalizeDocument(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/\A[0-9.\-\/ ]+\z/', $value)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value);
        $length = strlen($digits);
        if (!in_array($length, [11, 14], true) || preg_match('/\A(\d)\1+\z/', $digits)) {
            return null;
        }
        $checkDigit = function (string $base, array $weights): int {
            $sum = 0;
            foreach ($weights as $index => $weight) {
                $sum += (int) $base[$index] * $weight;
            }
            $rest = $sum % 11;
            return $rest < 2 ? 0 : 11 - $rest;
        };
        $weights = $length === 11
            ? [range(10, 2), range(11, 2)]
            : [[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]];
        $first = $checkDigit($digits, $weights[0]);
        $second = $checkDigit(substr($digits, 0, $length - 2).$first, $weights[1]);

        return $digits[$length - 2] === (string) $first && $digits[$length - 1] === (string) $second ? $digits : null;
    }

    public function initiate(Transaction $transaction, ?string $phone = null, ?string $document = null): Transaction
    {
        if (!self::isAvailable($transaction->type === Transaction::DEPOSIT_TYPE)
            || strtoupper((string) $transaction->currency) !== 'BRL'
            || $transaction->payment_provider !== Transaction::VIZZIONPAY_PROVIDER
            || !in_array($transaction->type, self::TYPES, true)) {
            throw ValidationException::withMessages(['provider' => __('This payment method is unavailable.')]);
        }
        $amount = self::cents($transaction->amount);
        if ($amount === null || $amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Please enter a valid amount.')]);
        }
        $subtotal = (float) ($transaction->decoded_taxes['subtotal'] ?? $transaction->amount);
        if ($transaction->type === Transaction::DEPOSIT_TYPE) {
            $minimum = (float) PaymentsServiceProvider::getDepositMinimumAmount();
            $maximum = (float) PaymentsServiceProvider::getDepositMaximumAmount();
        } elseif (in_array($transaction->type, [Transaction::TIP_TYPE, Transaction::CHAT_TIP_TYPE], true)) {
            $minimum = (float) getSetting('payments.min_tip_value', 0);
            $maximum = (float) getSetting('payments.max_tip_value', 0);
        } else {
            $minimum = $maximum = 0;
        }
        if (($minimum > 0 && $subtotal < $minimum) || ($maximum > 0 && $subtotal > $maximum)) {
            throw ValidationException::withMessages(['amount' => __('This amount is outside the allowed payment limits.')]);
        }
        $sender = User::query()->findOrFail($transaction->sender_user_id);
        if (trim((string) $sender->name) === '' || !filter_var($sender->email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['provider' => __('A name and valid email are required for Pix.')]);
        }
        if ((getSetting('payments.vizzionpay_phone_required', false) || filled($phone))
            && (!is_string($phone) || !preg_match('/\A\+?[0-9 ()-]{8,25}\z/', $phone))) {
            throw ValidationException::withMessages(['payer_phone' => __('Please enter a valid payer phone number.')]);
        }
        if (getSetting('payments.vizzionpay_document_required', false) || filled($document)) {
            $document = self::normalizeDocument($document);
            if ($document === null) {
                throw ValidationException::withMessages(['payer_document' => __('Please enter a valid CPF or CNPJ.')]);
            }
        } else {
            $document = null;
        }
        $this->validatePurchase($transaction);
        if (!$this->payments->validateTransactionBaseAmount($transaction->type, $subtotal, User::query()->find($transaction->recipient_user_id), $transaction)) {
            throw ValidationException::withMessages(['amount' => __('This purchase is unavailable.')]);
        }

        // Serialize repeat submissions for this buyer, then release the DB lock before HTTP.
        $attempt = DB::transaction(function () use ($transaction) {
            User::query()->whereKey($transaction->sender_user_id)->lockForUpdate()->firstOrFail();
            $query = Transaction::query()
                ->where('payment_provider', Transaction::VIZZIONPAY_PROVIDER)
                ->where('sender_user_id', $transaction->sender_user_id)
                ->where('recipient_user_id', $transaction->recipient_user_id)
                ->where('type', $transaction->type)->where('amount', $transaction->amount)
                ->whereIn('status', [Transaction::INITIATED_STATUS, Transaction::PENDING_STATUS]);
            foreach (['post_id', 'user_message_id', 'stream_id'] as $field) {
                $query->where($field, $transaction->getAttribute($field));
            }
            // Reuse only what the buyer could pay: an attempt with a Pix code, or one so recent its create may still be
            // in flight. An older attempt without a code was never shown as payable; it stays pending for
            // reconciliation and no longer blocks a new charge.
            $query->where(fn ($payable) => $payable->whereNotNull('vizzionpay_pix_code')
                ->orWhere('created_at', '>=', now()->subMinute()));
            if ($existing = $query->latest('id')->first()) {
                return $existing;
            }
            $transaction->status = Transaction::INITIATED_STATUS;
            $transaction->vizzionpay_reference = (string) Str::uuid();
            $transaction->vizzionpay_provider_status = 'CREATING';
            $this->persist($transaction);
            return $transaction;
        }, 3);
        if ($attempt !== $transaction) {
            return $attempt;
        }

        try {
            $result = VizzionPayServiceProvider::createPayment($attempt, $phone, $document);
        } catch (ConnectionException $exception) {
            $attempt->vizzionpay_provider_status = 'UNKNOWN';
            $this->persist($attempt);
            return $attempt;
        }
        $data = $result['data'];
        $httpStatus = $result['http_status'];
        $operation = $data['status'] ?? null;
        if ($httpStatus >= 200 && $httpStatus < 300 && !in_array($operation, ['FAILED', 'REJECTED', 'CANCELED'], true)
            && is_string($data['transactionId'] ?? null) && $data['transactionId'] !== '') {
            // A webhook may have arrived during the request; never overwrite an approved row.
            DB::transaction(function () use ($attempt, $data) {
                $saved = Transaction::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
                $saved->vizzionpay_payment_id = $data['transactionId'];
                $saved->vizzionpay_webhook_token = is_string($data['webhookToken'] ?? null) ? $data['webhookToken'] : null;
                $saved->vizzionpay_pix_code = is_string($data['pix']['code'] ?? null) ? $data['pix']['code'] : null;
                try {
                    $saved->vizzionpay_expires_at = !empty($data['pix']['expiresAt']) ? Carbon::parse($data['pix']['expiresAt']) : null;
                } catch (Throwable $exception) {
                    $saved->vizzionpay_expires_at = null;
                }
                if ($saved->status === Transaction::INITIATED_STATUS) {
                    $saved->status = Transaction::PENDING_STATUS;
                    $saved->vizzionpay_provider_status = 'PENDING';
                }
                $this->persist($saved);
            }, 3);
        } elseif (($httpStatus >= 400 && $httpStatus < 500 && $httpStatus !== 429 && $data !== [])
            || in_array($operation, ['FAILED', 'REJECTED', 'CANCELED'], true)) {
            $attempt->status = Transaction::DECLINED_STATUS;
            $attempt->vizzionpay_provider_status = 'FAILED';
            $this->persist($attempt);
            $rejection = self::rejection($data);
            $this->logRejection($attempt, $httpStatus, $data, 'VizzionPay rejected the Pix charge.', array_filter(['admin_hint' => $rejection['hint']]));
            // No charge exists, so keep the buyer on the form with the reason instead of a dead Pix page.
            throw ValidationException::withMessages($rejection['errors']);
        } else {
            // A timeout, throttle, non-JSON firewall response or 5xx can hide a created charge.
            $attempt->vizzionpay_provider_status = 'UNKNOWN';
            $this->persist($attempt);
            $this->logRejection(
                $attempt,
                $httpStatus,
                $data,
                'VizzionPay returned an uncertain Pix charge response.',
                array_intersect_key($result, array_flip(['content_type', 'page', 'server']))
            );
        }
        return $attempt->refresh();
    }

    public function processWebhook(array $payload): void
    {
        $reference = $payload['transaction']['identifier'] ?? null;
        if (!is_string($reference) || $reference === '') {
            throw new HttpException(422);
        }
        $transaction = Transaction::query()->where('payment_provider', Transaction::VIZZIONPAY_PROVIDER)
            ->where('vizzionpay_reference', $reference)->first();
        if (!$transaction) {
            throw new HttpException(404);
        }
        if (!$transaction->vizzionpay_webhook_token) {
            // The create response may not yet be saved; recovery can also use authenticated lookup.
            throw new HttpException(503);
        }
        if (!is_string($payload['token'] ?? null)
            || !hash_equals($transaction->vizzionpay_webhook_token, $payload['token'])) {
            throw new HttpException(403);
        }
        $data = $payload['transaction'];
        $this->verifyIdentity($transaction, $data, true);
        $expected = match ($payload['event'] ?? null) {
            'TRANSACTION_PAID' => ['COMPLETED'],
            'TRANSACTION_REFUNDED' => ['REFUNDED'],
            'TRANSACTION_CHARGED_BACK' => ['CHARGED_BACK'],
            'TRANSACTION_CANCELED' => ['FAILED', 'EXPIRED', 'CANCELED'],
            'TRANSACTION_CREATED' => ['PENDING'],
            default => [],
        };
        if ($expected === []) {
            return;
        }
        if (!in_array($data['status'] ?? null, $expected, true)) {
            throw new HttpException(422);
        }
        $this->applyStatus($transaction, $data['status']);
    }

    public function reconcile(Transaction $transaction, bool $manual = false): Transaction
    {
        // Verification stays available for existing payments when new checkout is disabled.
        $statuses = [Transaction::INITIATED_STATUS, Transaction::PENDING_STATUS];
        if ($manual) {
            $statuses = [...$statuses, Transaction::APPROVED_STATUS, Transaction::DECLINED_STATUS, Transaction::CANCELED_STATUS];
        }
        if ($transaction->payment_provider !== Transaction::VIZZIONPAY_PROVIDER
            || !$transaction->vizzionpay_reference
            || !in_array($transaction->status, $statuses, true)
            || !$transaction->created_at || $transaction->created_at->isAfter(now()->subMinutes(5))) {
            return $transaction;
        }
        if (!getSetting('payments.vizzionpay_public_key') || !getSetting('payments.vizzionpay_secret_key')) {
            throw ValidationException::withMessages(['provider' => __('Both VizzionPay API keys are required to check a payment.')]);
        }
        $claimed = DB::transaction(function () use ($transaction, $manual, $statuses) {
            $saved = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $attempts = (int) $saved->vizzionpay_reconcile_attempts;
            $delay = $attempts < 2 ? 15 : 60;
            if (!in_array($saved->status, $statuses, true)) {
                return false;
            }
            if (!$manual && $attempts >= 3) {
                $saved->vizzionpay_review_required = true;
                $this->persist($saved);
                return false;
            }
            if ($saved->vizzionpay_last_checked_at?->isAfter(now()->subMinutes($delay))) {
                return false;
            }
            $saved->vizzionpay_last_checked_at = now();
            if (!$manual) {
                $saved->vizzionpay_reconcile_attempts = $attempts + 1;
            }
            if ($saved->vizzionpay_reconcile_attempts >= 3
                && in_array($saved->status, [Transaction::INITIATED_STATUS, Transaction::PENDING_STATUS], true)) {
                // Persist review before HTTP so timeout, invalid data and process failure stay visible.
                $saved->vizzionpay_review_required = true;
            }
            $this->persist($saved);
            return true;
        }, 3);
        if (!$claimed) {
            return $transaction->refresh();
        }
        try {
            $result = VizzionPayServiceProvider::getPayment($transaction->vizzionpay_payment_id, $transaction->vizzionpay_reference);
        } catch (ConnectionException $exception) {
            return $transaction->refresh();
        }
        if ($result['http_status'] !== 200 || !is_array($result['data'])) {
            return $transaction->refresh();
        }
        $data = $result['data'];
        $this->verifyIdentity($transaction, $data, false);
        // Recover the QR/identity when the create response was lost. Lookup has no webhook token.
        DB::transaction(function () use ($transaction, $data) {
            $saved = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $saved->vizzionpay_payment_id = $data['id'];
            if (!$saved->vizzionpay_pix_code && is_string($data['pixInformation']['qrCode'] ?? null)) {
                $saved->vizzionpay_pix_code = $data['pixInformation']['qrCode'];
            }
            $this->persist($saved);
        }, 3);
        $this->applyStatus($transaction, (string) ($data['status'] ?? ''));
        return $transaction->refresh();
    }

    private function verifyIdentity(Transaction $transaction, array $data, bool $webhook): void
    {
        $reference = $data[$webhook ? 'identifier' : 'clientIdentifier'] ?? null;
        $id = $data['id'] ?? null;
        $amount = $data[$webhook ? 'originalAmount' : 'amount'] ?? null;
        $currency = $data[$webhook ? 'originalCurrency' : 'currency'] ?? null;
        if (!is_string($id) || $id === '' || ($transaction->vizzionpay_payment_id && $id !== $transaction->vizzionpay_payment_id)
            || $reference !== $transaction->vizzionpay_reference
            || ($data['paymentMethod'] ?? null) !== 'PIX'
            || $currency !== 'BRL' || ($data['currency'] ?? null) !== 'BRL'
            || strtoupper((string) $transaction->currency) !== 'BRL'
            || self::cents($amount) !== self::cents($transaction->amount)
            || ($webhook && self::cents($data['amount'] ?? null) !== self::cents($transaction->amount))
            || (isset($data['exchangeRate']) && (float) $data['exchangeRate'] !== 1.0)
            || (isset($data['purchaseType']) && $data['purchaseType'] !== 'ONCE')
            || (isset($data['chargeAmount']) && self::cents($data['chargeAmount']) !== self::cents($transaction->amount))) {
            throw new HttpException(422);
        }
    }

    private function applyStatus(Transaction $transaction, string $providerStatus): void
    {
        if (!in_array($providerStatus, ['PENDING', 'COMPLETED', 'FAILED', 'CANCELED', 'EXPIRED', 'REFUNDED', 'CHARGED_BACK'], true)) {
            return;
        }
        DB::transaction(function () use ($transaction, $providerStatus) {
            $saved = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            if ($saved->status === Transaction::REFUNDED_STATUS
                || in_array($saved->vizzionpay_provider_status, ['REFUNDED', 'CHARGED_BACK'], true)) {
                return;
            }
            if (in_array($providerStatus, ['REFUNDED', 'CHARGED_BACK'], true)) {
                $saved->vizzionpay_provider_status = $providerStatus;
                $saved->vizzionpay_review_required = false;
                $this->persist($saved);
                // Shared reversal: refunded status, the original credit and any referral commission are taken back once.
                app(PaymentSettlement::class)->reverse($saved);
                return;
            }
            if ($saved->status === Transaction::APPROVED_STATUS) {
                return;
            }
            if ($providerStatus === 'PENDING' && !in_array($saved->status, [Transaction::INITIATED_STATUS, Transaction::PENDING_STATUS], true)) {
                return;
            }
            $saved->vizzionpay_provider_status = $providerStatus;
            if ($providerStatus !== 'PENDING') {
                $saved->vizzionpay_review_required = false;
            }
            if ($providerStatus === 'COMPLETED') {
                $this->persist($saved);
                // Shared completion: approves, credits the recipient's net once and awards any referral commission.
                app(PaymentSettlement::class)->complete($saved);
                DB::afterCommit(function () use ($saved) {
                    try {
                        $this->afterPaymentCompleted($saved);
                    } catch (Throwable $exception) {
                        $this->logCompletionFailure($saved);
                    }
                });
            } else {
                $saved->status = match ($providerStatus) {
                    'PENDING' => Transaction::PENDING_STATUS,
                    'CANCELED', 'EXPIRED' => Transaction::CANCELED_STATUS,
                    default => Transaction::DECLINED_STATUS,
                };
                $this->persist($saved);
            }
        }, 3);
    }

    protected function afterPaymentCompleted(Transaction $transaction): void
    {
        foreach ([
            fn () => app(PurchaseConversionService::class)->complete($transaction),
            fn () => NotificationServiceProvider::createTipNotificationByTransaction($transaction),
            fn () => NotificationServiceProvider::createPPVNotificationByTransaction($transaction),
            function () use ($transaction) {
                if (!$transaction->invoice_id && ($invoice = InvoiceServiceProvider::createInvoiceByTransaction($transaction))) {
                    $transaction->invoice_id = $invoice->id;
                    $this->persist($transaction);
                }
            },
        ] as $effect) {
            try {
                $effect();
            } catch (Throwable $exception) {
                $this->logCompletionFailure($transaction);
            }
        }
    }

    /**
     * Buyer-facing reason for a definite rejection, and a hint for the admin log. VizzionPay's amount limits ("Valor
     * mínimo/máximo ... R$ 1,15") are shown with its amount. A payer phone or document the account demands while its
     * toggle is off is a setup problem: buyers are told Pix is unavailable and the log names the toggle. A collected
     * value VizzionPay rejects returns to its field. Other reasons stay generic: their texts are Portuguese and may be
     * internal.
     *
     * @return array{errors: array<string, string>, hint: ?string}
     */
    private static function rejection(array $data): array
    {
        $message = is_string($data['message'] ?? null) ? $data['message'] : '';
        if (preg_match('/valor\s+(m[ií]nimo|m[aá]ximo).*?R\$\s*([0-9.]+,[0-9]{2})/iu', $message, $match)) {
            return ['errors' => ['amount' => preg_match('/m[ií]n/iu', $match[1])
                ? __('The minimum Pix payment is R$ :amount.', ['amount' => $match[2]])
                : __('The maximum Pix payment is R$ :amount.', ['amount' => $match[2]])], 'hint' => null];
        }
        $fields = self::rejectionFields($data);
        $about = fn (string $field) => (bool) array_filter($fields, fn (string $line) => str_starts_with($line, 'client.'.$field));
        $unavailable = ['provider' => __('Pix is temporarily unavailable. Please choose another payment method.')];
        if ($about('document') || preg_match('/\b(document|documento|cpf|cnpj)\b/iu', $message)) {
            return getSetting('payments.vizzionpay_document_required', false)
                ? ['errors' => ['payer_document' => __('VizzionPay did not accept this CPF or CNPJ. Check it and try again.')], 'hint' => null]
                : ['errors' => $unavailable, 'hint' => 'VizzionPay requires the payer CPF/CNPJ: turn on "Require payer CPF/CNPJ".'];
        }
        // An incomplete client object is reported as "client: Invalid input"; seen when the account needs a phone.
        $wholeClient = (bool) array_filter($fields, fn (string $line) => str_starts_with($line, 'client:'));
        if ($about('phone') || $wholeClient) {
            if (!getSetting('payments.vizzionpay_phone_required', false)) {
                return ['errors' => $unavailable, 'hint' => 'VizzionPay requires the payer phone: turn on "Require payer phone number".'];
            }
            if ($about('phone')) {
                return ['errors' => ['payer_phone' => __('VizzionPay did not accept this phone number. Check it and try again.')], 'hint' => null];
            }
        }

        return ['errors' => ['provider' => __('This Pix payment could not be created. Check your details or choose another payment method.')], 'hint' => null];
    }

    /** Field paths and messages from VizzionPay's `details`; never the submitted values. */
    private static function rejectionFields(array $data): array
    {
        $text = fn ($value) => is_scalar($value) ? Str::limit((string) $value, 300) : null;
        $fields = [];
        foreach (is_array($data['details'] ?? null) ? array_slice($data['details'], 0, 10) : [] as $key => $detail) {
            if (is_string($detail)) {
                $fields[] = trim((is_string($key) ? $key.': ' : '').$text($detail));
                continue;
            }
            if (!is_array($detail)) {
                continue;
            }
            $path = $detail['path'] ?? $detail['field'] ?? $detail['property'] ?? (is_string($key) ? $key : '');
            $error = $detail['error'] ?? null;
            $reason = (is_array($error) ? ($error['message'] ?? null) : $error) ?? $detail['message'] ?? $detail['msg'] ?? $detail['code'] ?? null;
            $path = is_array($path) ? implode('.', array_filter($path, 'is_scalar')) : $text($path);
            $line = trim($path.': '.$text($reason), ': ');
            // An unknown shape records its key names only, so the next fix is guided without logging values.
            $fields[] = $line !== '' ? $line : 'keys: '.implode(',', array_filter(array_keys($detail), 'is_string'));
        }

        return $fields;
    }

    /** Support needs the provider's reason; field paths and messages only, never keys, tokens or submitted values. */
    private function logRejection(Transaction $transaction, int $httpStatus, array $data, string $summary = 'VizzionPay rejected the Pix charge.', array $extra = []): void
    {
        $text = fn ($value) => is_scalar($value) ? Str::limit((string) $value, 300) : null;
        $fields = self::rejectionFields($data);
        try {
            Log::channel('payments')->warning($summary, [
                'transaction_id' => $transaction->id,
                'http_status' => $httpStatus,
                'status' => $text($data['status'] ?? null),
                'error_code' => $text($data['errorCode'] ?? null),
                'message' => $text($data['message'] ?? $data['errorDescription'] ?? (is_string($data['details'] ?? null) ? $data['details'] : null)),
                'fields' => $fields,
                // Key names only: an unexpected success shape must be recognisable without logging the Pix code or token.
                'response_keys' => array_values(array_filter(array_keys($data), 'is_string')),
            ] + $extra);
        } catch (Throwable $exception) {
            // A logging failure cannot change the recorded decline.
        }
    }

    private function logCompletionFailure(Transaction $transaction): void
    {
        try {
            Log::channel('payments')->warning('VizzionPay completion notification failed.', ['transaction_id' => $transaction->id]);
        } catch (Throwable $exception) {
            // Logging failures cannot turn a committed credit into a failed payment response.
        }
    }

    private function persist(Transaction $transaction): void
    {
        if (!$transaction->save()) {
            throw new RuntimeException('VizzionPay payment state was not saved.');
        }
    }

    private function validatePurchase(Transaction $transaction): void
    {
        $sender = (int) $transaction->sender_user_id;
        $recipient = (int) $transaction->recipient_user_id;
        $valid = $recipient > 0 && User::query()->whereKey($recipient)->exists()
            && ($transaction->type === Transaction::DEPOSIT_TYPE ? $recipient === $sender : $recipient !== $sender);
        // Bind every supplied resource to its own purchase context, including optional tip targets.
        if (($transaction->post_id && !in_array($transaction->type, [Transaction::POST_UNLOCK, Transaction::TIP_TYPE], true))
            || ($transaction->user_message_id && $transaction->type !== Transaction::MESSAGE_UNLOCK)
            || ($transaction->stream_id && !in_array($transaction->type, [Transaction::STREAM_ACCESS, Transaction::TIP_TYPE], true))) {
            $valid = false;
        }
        if ($transaction->type === Transaction::POST_UNLOCK || ($transaction->type === Transaction::TIP_TYPE && $transaction->post_id)) {
            $post = Post::query()->find($transaction->post_id);
            $valid = $valid && $post && (int) $post->user_id === $recipient
                && (int) $post->status === Post::APPROVED_STATUS
                && (!$post->release_date || Carbon::parse($post->release_date)->isPast())
                && (!$post->expire_date || Carbon::parse($post->expire_date)->isFuture());
        }
        if ($transaction->type === Transaction::STREAM_ACCESS || $transaction->stream_id) {
            $stream = Stream::query()->find($transaction->stream_id);
            $valid = $valid && $stream && (int) $stream->user_id === $recipient
                && in_array($stream->status, [Stream::IN_PROGRESS_STATUS, Stream::ENDED_STATUS], true)
                && (!$stream->requires_subscription || PostsHelperServiceProvider::hasActiveSub($sender, $recipient));
        }
        if ($transaction->type === Transaction::MESSAGE_UNLOCK) {
            $message = UserMessage::query()->find($transaction->user_message_id);
            $valid = $valid && $message && (int) $message->sender_id === $recipient && (int) $message->receiver_id === $sender;
        }
        if ($transaction->type === Transaction::CHAT_TIP_TYPE) {
            $valid = $valid && MessengerController::checkMessengerAccess($sender, $recipient);
        }
        if (!$valid) {
            throw ValidationException::withMessages(['provider' => __('This purchase is unavailable.')]);
        }
    }

    private static function cents(mixed $value): ?int
    {
        if ((!is_string($value) && !is_int($value) && !is_float($value)) || !is_numeric($value)) {
            return null;
        }
        $number = (float) $value;
        if (!is_finite($number) || $number <= 0 || $number > 999999999 || abs($number * 100 - round($number * 100)) > 0.0001) {
            return null;
        }
        return (int) round($number * 100);
    }
}
