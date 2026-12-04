{{--
    Regular and offer prices as fans pay them (Rates page). Each row keeps its regular
    per-month price and length so rates.js can recompute the offer amount.
--}}
<div class="list-group list-group-flush border-top mt-3">
    @foreach($offerRows as $offerRow)
        <div class="list-group-item bg-transparent px-0 py-2 d-flex align-items-center justify-content-between gap-3 small" data-offer-row data-price="{{ $offerRow['price'] }}" data-months="{{ $offerRow['months'] }}">
            <span>{{ $offerRow['label'] }}</span>
            <span class="text-nowrap">
                @if($offerRow['regular'])
                    <s class="text-body-secondary me-2"><span class="visually-hidden">{{ __('Regular price') }}</span> {{ $offerRow['regular'] }}</s>
                @endif
                <span class="visually-hidden">{{ __('Offer price') }}</span>
                <span class="fw-semibold text-body-emphasis" data-offer-amount>{{ $offerRow['offer'] }}</span>
            </span>
        </div>
    @endforeach
</div>
