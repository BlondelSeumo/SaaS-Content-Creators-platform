{{-- The amount field of both Wallet tabs: one large bordered control with the currency symbol on its configured side and
     the currency code after it. The caller owns the heading ('amountLabelledBy'), the limits and notes
     ('amountDescribedBy') and the message under it. deposit.js and withdrawal.js add .border-danger to the control when
     the amount is invalid. See docs/settings-ui.md. --}}
<div class="wallet-amount-control d-flex align-items-center gap-2 border rounded-3 px-3 py-2">
    @if($walletCurrencyLeft)
        <span class="fs-3 fw-bold lh-1 text-body-tertiary" aria-hidden="true">{{ $walletCurrencySymbol }}</span>
    @endif
    <input class="form-control border-0 shadow-none bg-transparent p-0 fs-3 fw-bold lh-1 text-body-emphasis" placeholder="0"
           aria-labelledby="{{ $amountLabelledBy }}"
           aria-describedby="{{ $amountDescribedBy }}"
           id="{{ $amountId }}"
           type="number"
           inputmode="numeric"
           min="{{ $amountMinimum }}"
           step="1"
           max="{{ $amountMaximum }}"
           value="{{ $amountValue ?? '' }}">
    @if(!$walletCurrencyLeft)
        <span class="fs-3 fw-bold lh-1 text-body-tertiary" aria-hidden="true">{{ $walletCurrencySymbol }}</span>
    @endif
    @if($walletCurrencyCode !== '')
        <span class="small fw-semibold text-body-secondary" aria-hidden="true">{{ $walletCurrencyCode }}</span>
    @endif
</div>
