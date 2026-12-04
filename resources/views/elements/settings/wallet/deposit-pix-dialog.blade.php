{{-- Pix step of the Deposit tab: deposit.js creates the VizzionPay charge without leaving the page and loads the shared
     Pix card (elements.payments.vizzionpay-card) into the body. Closing it keeps the payment; the card links to its page. --}}
<div class="modal fade" tabindex="-1" id="deposit-pix-dialog" aria-labelledby="deposit-pix-dialog-title">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header px-4">
                <h5 class="modal-title fw-bold" id="deposit-pix-dialog-title">{{ __('Pay with Pix') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body deposit-pix-dialog-body p-4"></div>
        </div>
    </div>
</div>
