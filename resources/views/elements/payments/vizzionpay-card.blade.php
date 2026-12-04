{{-- The Pix payment card, shared by the Pix page and the wallet deposit dialog ($inDialog). One of three states shows:
     waiting (QR, countdown, copy code, steps), paid, or a problem (unavailable, expired, review, closed). vizzionpay.js
     reads #vizzionpay-payment's data, polls the local status route and switches the state; one card per page. --}}
@php
    $pending = in_array($transaction->status, [\App\Model\Transaction::PENDING_STATUS, \App\Model\Transaction::INITIATED_STATUS], true)
        && !$transaction->vizzionpay_review_required && $transaction->vizzionpay_provider_status !== 'EXPIRED';
    $approved = $transaction->status === \App\Model\Transaction::APPROVED_STATUS && !$transaction->vizzionpay_review_required;
    $hasCode = (bool) $transaction->vizzionpay_pix_code;
    $isDeposit = $transaction->type === \App\Model\Transaction::DEPOSIT_TYPE;
    $state = match (true) {
        $approved => 'paid',
        $pending && $hasCode => 'waiting',
        default => 'problem',
    };
    [$problemTitle, $problemMessage] = match (true) {
        (bool) $transaction->vizzionpay_review_required => [__('This payment needs review'), __('Please contact support before making another payment.')],
        $transaction->vizzionpay_provider_status === 'EXPIRED' => [__('This Pix code has expired'), __('If you already paid, contact support with the reference below.')],
        $pending => [__('Pix is unavailable right now'), __('The payment provider couldn\'t create a Pix code. You haven\'t been charged. Try again in a few minutes, or pay another way.')],
        default => [__('This payment is no longer available'), __('If you already paid, contact support with the reference below.')],
    };
    $label = match ($transaction->type) {
        \App\Model\Transaction::DEPOSIT_TYPE => __('Wallet top-up'),
        \App\Model\Transaction::TIP_TYPE, \App\Model\Transaction::CHAT_TIP_TYPE => __('Tip'),
        default => __('Purchase'),
    };
    $amount = 'R$ '.number_format((float) $transaction->amount, 2, ',', '.');
    $balance = $isDeposit && $approved && auth()->user()?->wallet
        ? 'R$ '.number_format((float) auth()->user()->wallet->total, 2, ',', '.') : '';
@endphp
<div class="pix-payment mx-auto" id="vizzionpay-payment"
     data-status-url="{{ route('payment.vizzionpay.status', ['transaction' => $transaction->id]) }}"
     data-status="{{ $transaction->status }}"
     data-provider-status="{{ $transaction->vizzionpay_provider_status }}"
     data-review-required="{{ $transaction->vizzionpay_review_required ? 'true' : 'false' }}"
     data-has-code="{{ $hasCode ? 'true' : 'false' }}">

    <div @class(['pix-amount d-flex align-items-center justify-content-between gap-3 rounded-3 px-3 py-2 mb-4', 'd-none' => $state !== 'waiting']) id="pix-amount-strip">
        <span class="small text-body-secondary">{{ $label }}</span>
        <span class="pix-amount-value lh-sm fw-bold">{{ $amount }}</span>
    </div>

    {{-- Waiting: everything the buyer needs to pay. --}}
    <div id="pix-payment-instructions" @class(['d-none' => $state !== 'waiting'])>
        @if($hasCode)
            <div class="d-flex flex-column align-items-center">
                <div id="pix-qrcode" class="pix-qrcode-frame d-inline-flex rounded-4" role="img" aria-label="{{ __('Pix payment QR code') }}"></div>
                @if($transaction->vizzionpay_expires_at)
                    <div class="pix-expiry mw-100 mt-3">
                        <div class="d-flex justify-content-between small text-body-secondary">
                            <span>{{ __('Code expires in') }}</span>
                            <time id="pix-expires-at" class="fw-semibold text-body-emphasis" datetime="{{ $transaction->vizzionpay_expires_at->toIso8601String() }}"
                                  data-issued-at="{{ $transaction->created_at?->toIso8601String() }}">{{ $transaction->vizzionpay_expires_at->toIso8601String() }}</time>
                        </div>
                        <div class="pix-expiry-track rounded-1 overflow-hidden mt-1" aria-hidden="true"><div class="pix-expiry-bar" id="pix-expiry-bar"></div></div>
                    </div>
                @endif
            </div>

            <label class="form-label small fw-semibold mt-4" for="pix-payment-code">{{ __('Or copy the Pix code') }}</label>
            <div class="d-flex gap-2">
                <input id="pix-payment-code" type="text" class="form-control font-monospace small pix-payment-code" readonly spellcheck="false" value="{{ $transaction->vizzionpay_pix_code }}">
                <button class="btn btn-primary mb-0 d-flex align-items-center gap-2 flex-shrink-0" id="pix-copy-code" type="button">
                    @include('elements.icon', ['icon' => 'copy-outline', 'centered' => false])
                    <span>{{ __('Copy') }}</span>
                </button>
            </div>
            <p id="pix-copy-status" class="small text-body-secondary mt-2 mb-0" role="status" aria-live="polite"></p>

            <ol class="pix-steps list-unstyled vstack gap-2 small mt-3 mb-0">
                <li><span class="pix-step-number rounded-circle d-inline-flex align-items-center justify-content-center fw-bolder" aria-hidden="true">1</span><span>{{ __('Open your bank app and choose Pix.') }}</span></li>
                <li><span class="pix-step-number rounded-circle d-inline-flex align-items-center justify-content-center fw-bolder" aria-hidden="true">2</span><span>{{ __('Scan the QR code or paste the code (Pix Copia e Cola).') }}</span></li>
                <li><span class="pix-step-number rounded-circle d-inline-flex align-items-center justify-content-center fw-bolder" aria-hidden="true">3</span><span>{{ __('Confirm. This updates by itself.') }}</span></li>
            </ol>
        @endif

        <div class="pix-live d-flex align-items-center gap-2 rounded-3 px-3 py-2 mt-4">
            <span class="pix-live-dot rounded-circle" aria-hidden="true"></span>
            <span id="pix-payment-status" class="flex-grow-1 small" role="status" aria-live="polite">{{ __('Waiting for your payment…') }}</span>
            <button id="pix-check-status" type="button" class="pix-check-link small shadow-none btn btn-link btn-sm p-0 m-0 fw-semibold text-decoration-none">{{ __('Check now') }}</button>
        </div>
        <p id="pix-status-check-message" class="small text-body-secondary mt-2 mb-0 d-none" role="status" aria-live="polite"></p>
    </div>

    {{-- Paid. --}}
    <div id="pix-state-paid" @class(['text-center pt-2', 'd-none' => $state !== 'paid'])>
        <div class="pix-state-icon rounded-circle d-flex align-items-center justify-content-center pix-state-icon-success mx-auto" aria-hidden="true">
            @include('elements.icon', ['icon' => 'checkmark', 'variant' => 'large'])
        </div>
        <h3 class="pix-state-title fs-5 fw-bold mt-4 mb-2">{{ __('Payment received') }}</h3>
        <p class="pix-state-text text-body-secondary mx-auto mb-0">
            {{ $isDeposit ? __(':amount has been added to your wallet.', ['amount' => $amount]) : __('Your :amount payment is confirmed.', ['amount' => $amount]) }}
        </p>
        <dl class="pix-summary text-start small border rounded-3 px-3 mt-4 mb-0">
            @if($isDeposit)
                <div @class(['d-flex justify-content-between gap-3 py-2 border-bottom', 'd-none' => $balance === '']) id="pix-balance-row">
                    <dt class="fw-normal text-body-secondary">{{ __('New balance') }}</dt>
                    <dd class="mb-0 fw-bold text-body-emphasis" id="pix-paid-balance">{{ $balance }}</dd>
                </div>
            @endif
            <div class="d-flex justify-content-between gap-3 py-2">
                <dt class="fw-normal text-body-secondary">{{ __('Paid with') }}</dt>
                <dd class="mb-0">{{ __('Pix via VizzionPay') }}</dd>
            </div>
        </dl>
        <a id="pix-payment-continue" href="{{ $redirectUrl }}" @class(['btn btn-primary btn-lg w-100 mt-4 mb-0', 'd-none' => !$approved])>{{ __('Done') }}</a>
    </div>

    {{-- Unavailable, expired, review or closed: one calm explanation instead of a waiting screen. --}}
    <div id="pix-state-problem" @class(['text-center pt-2', 'd-none' => $state !== 'problem'])>
        <div class="pix-state-icon rounded-circle d-flex align-items-center justify-content-center pix-state-icon-warning mx-auto" aria-hidden="true">
            @include('elements.icon', ['icon' => 'alert-circle-outline', 'variant' => 'large'])
        </div>
        <h3 class="pix-state-title fs-5 fw-bold mt-4 mb-2" id="pix-problem-title">{{ $problemTitle }}</h3>
        <p class="pix-state-text text-body-secondary mx-auto mb-0" id="pix-problem-message">{{ $problemMessage }}</p>
        @if($inDialog ?? false)
            <button type="button" class="btn btn-primary btn-lg w-100 mt-4 mb-0" data-bs-dismiss="modal">{{ __('Pay another way') }}</button>
        @else
            <a href="{{ $redirectUrl }}" class="btn btn-primary btn-lg w-100 mt-4 mb-0">{{ __('Back') }}</a>
        @endif
    </div>

    <div class="d-flex align-items-center justify-content-between gap-3 border-top small text-body-secondary pt-3 mt-4">
        <span>{{ __('Reference') }} <strong class="text-body-emphasis">{{ $transaction->id }}</strong></span>
        <span class="d-flex gap-3">
            @if($inDialog ?? false)
                <a href="{{ route('payment.vizzionpay.show', ['transaction' => $transaction->id]) }}" class="fw-semibold text-decoration-none">{{ __('Open payment page') }}</a>
            @endif
            <a href="{{ route('contact') }}" class="fw-semibold text-decoration-none">{{ __('Need help?') }}</a>
        </span>
    </div>
    <noscript><p class="small text-center mt-2 mb-0">{{ __('Refresh this page to check whether your payment has been confirmed.') }}</p></noscript>
</div>
