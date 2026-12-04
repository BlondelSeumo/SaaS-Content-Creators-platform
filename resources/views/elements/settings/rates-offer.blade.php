{{--
    Body of the Rates "Limited-time offer" panel (elements.settings.panel): the running or ended offer with its prices
    and End offer now, or the form that starts one. The panel header names the offer, so the body starts with its status.
--}}
@if($ratesOffer)
    <div class="vstack gap-2 align-items-start">
        @include('elements.settings.status-pill', ['state' => $ratesOffer['state'], 'label' => $ratesOffer['stateLabel']])
        @if($ratesOffer['profileLabel'])
            <div class="small text-body-secondary">{{ __('Fans see “:label” on your profile.', ['label' => $ratesOffer['profileLabel']]) }}</div>
        @endif
        @if($ratesOffer['detail'])
            <div class="small text-body-secondary">{{ $ratesOffer['detail'] }}</div>
        @endif
    </div>
    @include('elements.settings.rates-offer-prices', ['offerRows' => $ratesOffer['rows']])
    <form method="POST" action="{{ route('my.settings.rates.offer.end') }}" class="d-grid mt-3">
        @csrf
        <button type="submit" class="btn btn-outline-secondary mb-0">{{ __('End offer now') }}</button>
    </form>
@else
    {{-- rates.js updates the offer prices and the end date as the choices change. --}}
    <form method="POST" action="{{ route('my.settings.rates.offer.start') }}" data-offer-form>
        @csrf
        <fieldset>
            <legend class="fs-6 fw-semibold mb-2">{{ __('Discount') }}</legend>
            <div class="d-flex flex-wrap gap-2">
                @foreach($ratesOfferForm['discounts'] as $discount)
                    <input type="radio" class="btn-check" name="offer_discount" id="offer_discount_{{ $discount['value'] }}" value="{{ $discount['value'] }}" autocomplete="off" @checked((int) old('offer_discount', $ratesOfferForm['defaultDiscount']) === $discount['value'])>
                    <label class="btn btn-sm btn-outline-primary rounded-pill shadow-none mb-0" for="offer_discount_{{ $discount['value'] }}">{{ $discount['label'] }}</label>
                @endforeach
            </div>
            @error('offer_discount')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </fieldset>
        <fieldset class="mt-3">
            <legend class="fs-6 fw-semibold mb-2">{{ __('Runs for') }}</legend>
            <div class="d-flex flex-wrap gap-2">
                @foreach($ratesOfferForm['days'] as $day)
                    <input type="radio" class="btn-check" name="offer_days" id="offer_days_{{ $day['value'] }}" value="{{ $day['value'] }}" autocomplete="off" data-ends-label="{{ $day['ends'] }}" @checked((int) old('offer_days', $ratesOfferForm['defaultDays']) === $day['value'])>
                    <label class="btn btn-sm btn-outline-primary rounded-pill shadow-none mb-0" for="offer_days_{{ $day['value'] }}">{{ $day['label'] }}</label>
                @endforeach
            </div>
            @error('offer_days')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </fieldset>
        @include('elements.settings.rates-offer-prices', ['offerRows' => $ratesOfferForm['rows']])
        <p class="small text-body-secondary mt-3 mb-0" data-offer-ends>{{ $ratesOfferForm['ends'] }}</p>
        <div class="d-grid mt-3">
            <button type="submit" class="btn btn-primary mb-0">{{ __('Start offer') }}</button>
        </div>
    </form>
@endif
