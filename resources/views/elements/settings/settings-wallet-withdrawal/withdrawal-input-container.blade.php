{{-- The request is one form under the balance banner, like Deposit, without a box: Amount (the shared large field with its
     limits beside the heading and, when there is one, only the fee under it), then Payout destination (method, saved
     account, the method's request fields and the Stripe payouts status), then one full-width action. withdrawal.js binds
     these ids. --}}
<div class="withdrawals-form-wrapper vstack gap-4">
    <section aria-labelledby="withdrawal-amount-heading">
        <div class="d-flex align-items-baseline justify-content-between gap-3 mb-2">
            @include('elements.settings.section-heading', ['id' => 'withdrawal-amount-heading', 'title' => __('Amount'), 'classes' => 'mb-0'])
            <span class="small text-body-secondary text-end" id="withdrawal-amount-limits">{{ $withdrawalLimitsLabel }}</span>
        </div>
        @include('elements.settings.wallet.amount-field', [
            'amountId' => 'withdrawal-amount', 'amountLabelledBy' => 'withdrawal-amount-heading',
            'amountDescribedBy' => 'withdrawal-amount-limits'.($withdrawalFeeNote !== '' ? ' withdrawal-amount-help' : ''),
            'amountMinimum' => $withdrawalMinimum, 'amountMaximum' => $withdrawalMaximum,
        ])
        <div class="invalid-feedback withdrawal-amount-feedback">{{__('Please enter a valid amount')}}</div>
        @if($withdrawalFeeNote !== '')
            <div id="withdrawal-amount-help" class="small text-body-secondary mt-2">{{ $withdrawalFeeNote }}</div>
        @endif
    </section>

    <section aria-labelledby="withdrawal-heading">
        @include('elements.settings.section-heading', ['id' => 'withdrawal-heading', 'title' => __('Payout destination'), 'classes' => 'mb-2'])
        <div class="row g-3">
            <div class="col-12 col-xl-6">
                <label for="payment-methods">{{__('Payment method')}}</label>
                <select class="form-select" id="payment-methods" name="payment-methods">
                    @foreach($withdrawalMethodOptions as $paymentMethodKey => $paymentMethodLabel)
                        <option value="{{ $paymentMethodKey }}" @selected((string) $paymentMethodKey === $selectedWithdrawalMethod)>{{ $paymentMethodLabel }}</option>
                    @endforeach
                </select>
                <small class="form-text text-muted">{{__('Choose how you want to receive this withdrawal.')}}</small>
            </div>
            <div class="col-12 col-xl-6 saved-payout-account-box d-none">
                <label for="withdrawal-payout-account-id">{{__('Payout account')}}</label>
                <select class="form-select" id="withdrawal-payout-account-id" name="payout-account-id"
                        data-placeholder-label="{{ __('Select a saved payout account') }}"
                        data-empty-label="{{ __('No saved accounts for this payment method') }}" @disabled($methodPayoutAccounts->isEmpty())>
                    <option value="">{{ $methodPayoutAccounts->isEmpty() ? __('No saved accounts for this payment method') : __('Select a saved payout account') }}</option>
                    @foreach($activePayoutAccounts as $payoutAccount)
                        <option
                            value="{{ $payoutAccount->id }}"
                            data-method-id="{{ $payoutAccount->manual_method_id }}"
                            data-default="{{ $payoutAccount->is_default ? '1' : '0' }}"
                            @selected($payoutAccount->id === $selectedWithdrawalPayoutAccountId)
                        >
                            {{ $payoutAccount->display_label }} - {{ $payoutAccount->masked_details }}
                        </option>
                    @endforeach
                </select>
                <span class="invalid-feedback" role="alert">
                    {{__('Please select a saved payout account.')}}
                </span>
                <small class="form-text d-flex flex-nowrap align-items-center gap-3 saved-payout-account-helper d-none">
                    <a class="open-payout-account-modal text-nowrap" href="#" data-bs-toggle="modal" data-bs-target="#payout-account-dialog" data-mode="create">{{ __('Add account') }}</a>
                    <a class="open-payout-account-modal text-nowrap" href="#" data-bs-toggle="modal" data-bs-target="#payout-account-dialog" data-mode="manage">{{ __('Manage accounts') }}</a>
                </small>
            </div>
        </div>
        @foreach($manualWithdrawalMethods as $method)
            <div class="manual-withdrawal-request-fields d-none mt-3" data-method-id="{{ $method->id }}">
                {{-- A muted note like the deposit dialog's instructions; deposit.css keeps the admin's line breaks. --}}
                @if($method->instructions)
                    <p class="manual-method-instructions small text-body-secondary mb-3">{{ $method->instructions }}</p>
                @endif
                @include('elements.settings.manual-payout-fields', ['fields' => $method->request_fields ?? [], 'values' => [], 'prefix' => 'submitted_fields', 'idPrefix' => 'withdrawal-request-'.$method->id])
            </div>
        @endforeach

        {{-- Stripe Connect readiness; withdrawal.js shows it when Stripe is the selected method. --}}
        <ul class="onboarding-list list-group list-group-flush mt-3 {{ $stripeConnectReady ? 'update-stripe-connect-box' : 'stripe-connect-label stripe-connect-buttons' }} d-none">
            <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3" role="status">
                <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 {{ $stripeConnectReady ? 'text-success' : 'text-body-tertiary' }}" aria-hidden="true">
                    @include('elements.icon', ['icon' => 'card-outline', 'variant' => 'mediumish'])
                </div>
                <div class="flex-grow-1 text-break">
                    <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                        <h4 class="fs-6 lh-base mb-0">{{ __('Stripe payouts') }}</h4>
                        @include('elements.settings.status-pill', ['state' => $stripeConnectState, 'label' => $stripeConnectLabel])
                    </div>
                    <p class="small text-muted mb-0 mt-1">{{ $stripeConnectCopy }}</p>
                    <a class="btn btn-outline-primary btn-sm mb-0 mt-2" href="{{ $stripeConnectActionUrl }}">{{ $stripeConnectActionLabel }}</a>
                </div>
            </li>
        </ul>

        @if(!count($withdrawalMethodOptions))
            <p class="text-muted mt-3 mb-0">{{ __('No withdrawal methods are currently available.') }}</p>
        @endif
    </section>

    <div>
        <div class="payment-error error text-danger d-none mb-2">{{__('Add all required info')}}</div>
        <button class="btn btn-primary btn-lg w-100 mb-0 withdrawal-continue-btn" type="submit">{{__('Request withdrawal')}}</button>
    </div>
</div>
