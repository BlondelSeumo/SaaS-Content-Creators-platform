{{-- Withdraw: the admin's note and the tax requirement (when it blocks withdrawals) as bordered notes under the balance
     banner, then the request form and its action, without a box like Deposit; see docs/settings-ui.md. --}}
@if(getSetting('payments.withdrawal_custom_message_box'))
    @include('elements.settings.custom-info-box', [
        'message' => getSetting('payments.withdrawal_custom_message_box'),
        'classes' => 'mt-0 mb-4',
    ])
@endif

@if (WithdrawalsHelper::isTaxInfoRequiredForWithdrawals())
    <section class="withdraw-tax-notice d-flex align-items-start gap-3 border rounded-3 p-3 mb-4" role="status" aria-labelledby="withdraw-tax-heading">
        <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 text-warning" aria-hidden="true">
            @include('elements.icon', ['icon' => 'document-text-outline', 'variant' => 'mediumish'])
        </div>
        <div class="flex-grow-1 text-break">
            <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                <h3 id="withdraw-tax-heading" class="fs-6 fw-bold lh-base mb-0">{{ __('Tax information') }}</h3>
                @include('elements.settings.status-pill', ['state' => 'warning', 'label' => __('Required')])
            </div>
            <p class="small text-body-secondary mb-0 mt-1">{{ __('You must complete your tax information before withdrawing money') }}</p>
            <a class="btn btn-outline-primary btn-sm mb-0 mt-2" href="{{ route('my.settings', ['type' => 'tax-information']) }}">{{ __('Complete tax information') }}</a>
        </div>
    </section>
@endif

@include('elements.settings.settings-wallet-withdrawal.withdrawal-input-container')
@include('elements.settings.settings-wallet-withdrawal.saved-payout-accounts')
