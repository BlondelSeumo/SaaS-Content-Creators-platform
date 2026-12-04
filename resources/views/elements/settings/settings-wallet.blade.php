{{-- Paypal and stripe actual buttons --}}
<div class="paymentOption paymentPP d-none">
    <form id="wallet-deposit" method="post" action="{{route('payment.initiatePayment')}}" >
        @csrf
        <input type="hidden" name="amount" id="wallet-deposit-amount" value="1">
        <input type="hidden" name="transaction_type" id="payment-type" value="">
        <input type="hidden" name="provider" id="provider" value="">
        <input type="hidden" name="manual_method_id" id="manual-method-id" value="">

        <button class="payment-button" type="submit"></button>
    </form>
</div>

<div class="paymentOption ms-2 paymentStripe d-none">
    <button id="stripe-checkout-button">{{__('Checkout')}}</button>
</div>

{{-- Balance banner on the brand gradient, the page's one strong element: the available amount large, the pending withdrawals
     as a pill under it, and the segmented Deposit / Withdraw tabs beside them (below on phones). withdrawal.js rewrites
     .wallet-total-amount and .wallet-pending-amount after a request. See docs/settings-ui.md. --}}
<section class="wallet-balance-card position-relative overflow-hidden rounded-4 bg-gradient-primary text-white p-4 mb-4" aria-label="{{ __('Wallet') }}">
    <div class="position-relative d-flex flex-column flex-md-row align-items-md-end justify-content-between gap-4">
        <div>
            <div class="small fw-semibold text-white text-opacity-75">{{ __('Available balance') }}</div>
            <div class="wallet-total-amount display-6 fw-bold lh-1 text-white text-break mt-2">{{ \App\Providers\SettingsServiceProvider::getWebsiteFormattedAmount(number_format(Auth::user()->wallet->total, 2, '.', ',')) }}</div>
            @if($walletCanWithdraw)
                <div class="d-inline-flex align-items-center gap-2 small rounded-pill bg-white bg-opacity-25 ps-2 pe-3 py-1 mt-3" title="{{ __("Withdrawal requests are reviewed manually and usually processed within 24 hours. We'll notify you when yours is processed.") }}">
                    @include('elements.icon', ['icon' => 'time-outline', 'variant' => 'small', 'centered' => false])
                    <span>{{ __('Pending withdrawals') }} <span class="wallet-pending-amount fw-semibold">{{ \App\Providers\SettingsServiceProvider::getWebsiteFormattedAmount(number_format(Auth::user()->wallet->pendingBalance, 2, '.', ',')) }}</span></span>
                </div>
            @endif
        </div>
        @if($walletCanWithdraw)
            @include('elements.settings.segmented-tabs', ['tabs' => $walletTabs, 'tabsLabel' => __('Wallet'), 'tabsFill' => true, 'tabsClasses' => 'flex-shrink-0', 'tabsTrackClasses' => 'bg-white bg-opacity-25'])
        @endif
    </div>
</section>

@if($activeTab === 'withdraw' && $walletCanWithdraw)
    @include('elements.settings.settings-wallet-withdraw')
@else
    @include('elements.settings.settings-wallet-deposit')
@endif
