@if(count($depositPageErrors))
    <div class="alert alert-danger deposit-validation-errors" role="alert" tabindex="-1">
        @foreach($depositPageErrors as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

{{-- Deposit is one form under the balance banner, without section boxes: Amount, Payment method and Billing details, then
     one action. Borders are kept for what can be clicked. deposit.js copies the choices into the hidden #wallet-deposit
     form; manual methods continue in the transfer dialog. See docs/settings-ui.md. --}}
<div class="deposit-form-wrapper vstack gap-4">
    <section aria-labelledby="deposit-amount-heading">
        <div class="d-flex align-items-baseline justify-content-between gap-3 mb-2">
            @include('elements.settings.section-heading', ['id' => 'deposit-amount-heading', 'title' => __('Amount'), 'classes' => 'mb-0'])
            <span class="small text-body-secondary text-end" id="deposit-amount-limits">{{ $depositLimitsLabel }}</span>
        </div>
        <div class="deposit-amount-field">
            @include('elements.settings.wallet.amount-field', [
                'amountId' => 'deposit-amount', 'amountLabelledBy' => 'deposit-amount-heading', 'amountDescribedBy' => 'deposit-amount-limits',
                'amountMinimum' => $depositMinimum, 'amountMaximum' => $depositMaximum, 'amountValue' => $depositAmount,
            ])
            <div class="invalid-feedback deposit-amount-feedback">{{__('Please enter a valid amount.')}}</div>
            @if(count($depositAmountChoices))
                {{-- Quick amounts inside the deposit limits; deposit.js fills the field and marks the matching one. --}}
                <div class="d-flex flex-wrap gap-2 mt-2">
                    @foreach($depositAmountChoices as $choice)
                        <button type="button" class="deposit-amount-chip border rounded-pill px-3 py-1 small fw-semibold"
                                data-amount="{{ $choice['value'] }}" aria-pressed="{{ $choice['selected'] ? 'true' : 'false' }}">{{ $choice['label'] }}</button>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section aria-labelledby="deposit-payment-method-heading">
        @include('elements.settings.section-heading', ['id' => 'deposit-payment-method-heading', 'title' => __('Payment method'), 'classes' => 'mb-2'])
        @if(!$enabledDepositPaymentMethodCount)
            <p class="text-muted" role="status">{{ __('No deposit methods are currently available.') }}</p>
        @endif
        <div class="payment-method row g-2">
            @foreach($depositMethods as $method)
                @include('elements.settings.wallet.deposit-method-tile')
            @endforeach
            @if(count($depositMoreMethods))
                <div @class(['deposit-more-methods col-12 collapse', 'show' => $depositMoreOpen]) id="deposit-more-methods">
                    <div class="row g-2">
                        @foreach($depositMoreMethods as $method)
                            @include('elements.settings.wallet.deposit-method-tile')
                        @endforeach
                    </div>
                </div>
            @endif
            @foreach($depositManualTiles as $method)
                @include('elements.settings.wallet.deposit-method-tile')
            @endforeach
            @if(count($depositMoreMethods))
                {{-- The toggle closes the list, so it cannot be read as the heading of the manual methods. --}}
                <div class="col-12">
                    <button type="button" class="deposit-methods-toggle d-flex align-items-center justify-content-center gap-1 w-100 py-2 border-0 rounded-3 bg-body-tertiary small fw-semibold text-body-secondary"
                            data-bs-toggle="collapse" data-bs-target="#deposit-more-methods" aria-controls="deposit-more-methods"
                            aria-expanded="{{ $depositMoreOpen ? 'true' : 'false' }}">
                        <span @class(['deposit-methods-more-label', 'd-none' => $depositMoreOpen])>{{ __('More payment options (:count)', ['count' => count($depositMoreMethods)]) }}</span>
                        <span @class(['deposit-methods-fewer-label', 'd-none' => !$depositMoreOpen])>{{ __('Fewer payment options') }}</span>
                        @include('elements.icon', ['icon' => 'chevron-down-outline', 'centered' => false])
                    </button>
                </div>
            @endif
        </div>
        @if(\App\Services\Payments\VizzionPayPayments::isAvailable(true) && (getSetting('payments.vizzionpay_phone_required') || getSetting('payments.vizzionpay_document_required')))
            <div class="deposit-vizzionpay-details d-none mt-3 vstack gap-3">
                @if(getSetting('payments.vizzionpay_phone_required'))
                    <div>
                        <label class="form-label" for="deposit-payer-phone">{{ __('Phone number for Pix') }}</label>
                        <input type="tel" id="deposit-payer-phone" name="payer_phone" form="wallet-deposit"
                               autocomplete="tel" inputmode="tel" maxlength="30" required disabled
                               value="{{ old('payer_phone') }}" class="form-control @error('payer_phone') is-invalid @enderror"
                               aria-describedby="deposit-payer-phone-help">
                        <div class="form-text" id="deposit-payer-phone-help">{{ __('Area code and number, for example (11) 98765-4321.') }}</div>
                        <div class="invalid-feedback">{{ $errors->first('payer_phone') ?: __('Please enter a valid phone number.') }}</div>
                    </div>
                @endif
                @if(getSetting('payments.vizzionpay_document_required'))
                    {{-- Not repopulated after an error: the document is sent to the provider and never kept. --}}
                    <div>
                        <label class="form-label" for="deposit-payer-document">{{ __('CPF or CNPJ') }}</label>
                        <input type="text" id="deposit-payer-document" name="payer_document" form="wallet-deposit"
                               autocomplete="off" inputmode="numeric" maxlength="25" required disabled
                               class="form-control @error('payer_document') is-invalid @enderror"
                               aria-describedby="deposit-payer-document-help">
                        <div class="form-text" id="deposit-payer-document-help">{{ __('Required by the Pix provider. It is not stored.') }}</div>
                        <div class="invalid-feedback">{{ $errors->first('payer_document') ?: __('Please enter a valid CPF or CNPJ.') }}</div>
                    </div>
                @endif
                {{-- Browser-only: vizzionpay.js keeps the values in this device's storage when ticked; never submitted. --}}
                <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" id="deposit-payer-remember">
                    <label class="form-check-label small" for="deposit-payer-remember">{{ __('Remember on this device') }}</label>
                </div>
            </div>
        @endif
    </section>

    @if(\App\Services\Payments\CheckoutBilling::collectsDetails())
        <section class="deposit-billing border rounded-3 p-3" aria-label="{{ __('Billing details') }}">
            <div @class(['deposit-billing-summary', 'd-none' => $billingExpanded])>
                <div class="d-flex align-items-center gap-3">
                    <span class="deposit-method-logo d-inline-flex align-items-center justify-content-center flex-shrink-0 rounded-2 bg-body-tertiary text-body-secondary" aria-hidden="true">
                        @include('elements.icon', ['icon' => 'receipt-outline', 'variant' => 'medium'])
                    </span>
                    <div class="flex-grow-1 overflow-hidden">
                        <h3 class="fs-6 fw-bold lh-sm mb-0">{{ __('Billing details') }}</h3>
                        <div class="deposit-billing-summary-value small text-body-secondary text-truncate">{{ $billingSummary }}</div>
                    </div>
                    <a class="deposit-billing-edit small fw-semibold text-decoration-none p-2 m-n2" data-bs-toggle="collapse" href="#deposit-billing-information" role="button" aria-controls="deposit-billing-information" aria-expanded="{{ $billingExpanded ? 'true' : 'false' }}">{{ __('Edit') }}</a>
                </div>
            </div>
            <div id="deposit-billing-information" @class(['collapse', 'show' => $billingExpanded])>
                <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                    <div>
                        <h3 class="fs-6 fw-bold mb-1">{{ __('Billing details') }}</h3>
                        <div class="small text-body-secondary">{{ __('Used for taxes and invoices.') }}</div>
                    </div>
                    <a class="deposit-billing-done small fw-semibold text-decoration-none p-2 m-n2" href="#deposit-billing-information" role="button" aria-controls="deposit-billing-information">{{ __('Done') }}</a>
                </div>
                @include('elements.settings.wallet.billing-details')
            </div>
        </section>
    @endif

    <div>
        <div class="payment-error error text-danger d-none mb-2" role="alert" tabindex="-1">{{__('Please select your payment method')}}</div>
        <button class="btn btn-primary btn-lg w-100 mb-0 deposit-continue-btn" type="button" @disabled(!$enabledDepositPaymentMethodCount)>{{__('Add funds')}}</button>
        {{-- deposit.js names where the payment continues for the chosen method, and for how much. The lock shows for
             provider checkouts only. --}}
        <div class="deposit-provider-summary d-flex align-items-center justify-content-center gap-2 small text-body-secondary mt-3 d-none">
            <span class="deposit-provider-summary-lock" aria-hidden="true">@include('elements.icon', ['icon' => 'lock-closed-outline', 'variant' => 'small', 'centered' => false])</span>
            <span class="deposit-provider-summary-text" aria-live="polite"></span>
        </div>
    </div>
</div>

@if(count($manualDepositMethods))
    @include('elements.settings.wallet.deposit-manual-dialog')
@endif

@if(\App\Services\Payments\VizzionPayPayments::isAvailable(true))
    @include('elements.settings.wallet.deposit-pix-dialog')
@endif
