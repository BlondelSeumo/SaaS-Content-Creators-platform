{{-- Manual transfer step of the Deposit tab: deposit.js opens it from Continue with the chosen method's panel, and it
     reopens after a rejected submit. Fields submit with the hidden #wallet-deposit form. It leaves out settings-form-dialog
     so it opens on the instructions instead of jumping to the first field. --}}
<div class="modal fade" tabindex="-1" id="deposit-manual-dialog" aria-labelledby="deposit-manual-dialog-title" data-open-on-load="{{ $depositDialogOpen ? '1' : '0' }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deposit-manual-dialog-title">{{ __('Payment instructions') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body">
                @if(count($depositDialogErrors))
                    <div class="alert alert-danger" role="alert">
                        @foreach($depositDialogErrors as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif
                @foreach($manualDepositMethods as $manualMethod)
                    @include('elements.settings.manual-deposit-method', [
                        'manualMethod' => $manualMethod, 'receiptHints' => GenericHelper::getManualDepositReceiptHints($manualMethod),
                    ])
                @endforeach
                <div class="text-danger invalid-files d-none" role="alert" tabindex="-1"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary mb-0" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-primary mb-0 deposit-manual-submit">{{ __('Submit for review') }}</button>
            </div>
        </div>
    </div>
</div>
