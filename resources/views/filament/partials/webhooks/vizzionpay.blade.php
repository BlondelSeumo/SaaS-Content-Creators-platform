@if(strtoupper((string) getSetting('payments.currency_code')) !== 'BRL')
    <div class="alert alert-warning vizzionpay-currency-warning">
        <div class="d-flex v-align-center mb-1">
            <x-heroicon-o-exclamation-triangle class="icon" />
            <p class="font-semibold mb-0">{{ __('Your website currency is not BRL.') }}</p>
        </div>
        <p class="mb-0">{{ __('VizzionPay stays hidden from buyers until the website currency is set to BRL under General.') }}</p>
    </div>
@endif
<div class="alert alert-info vizzionpay-webhook-notice">
    <div class="d-flex v-align-center mb-1">
        <x-heroicon-o-information-circle class="icon" />
        <p class="font-semibold mb-0">{{ __('VizzionPay accepts Pix in BRL only.') }}</p>
    </div>
    <p>{{ __('Deposits and one-time purchases only. No subscriptions or payouts.') }}</p>
    <p>{{ __('Payment updates are sent automatically to:') }}</p>
    <p class="mb-0"><code>{{ \App\Providers\VizzionPayServiceProvider::callbackUrl() }}</code></p>
</div>
