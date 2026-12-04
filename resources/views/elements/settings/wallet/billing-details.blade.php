{{-- Fields of the Deposit "Billing details" card; they submit with the hidden #wallet-deposit form. --}}
<div class="row g-3">
    @foreach($billingFields as $billingField => $billingDefinition)
        <div class="col-12 col-md-6">
            <label class="form-label" for="deposit-billing-{{ $billingField }}">{{ $billingDefinition['label'] }}</label>
            <input id="deposit-billing-{{ $billingField }}" form="wallet-deposit" name="{{ $billingField }}"
                   class="form-control @error($billingField) is-invalid @enderror" type="text"
                   value="{{ $billingValues[$billingField] }}"
                   autocomplete="{{ $billingDefinition['autocomplete'] }}"
                   minlength="{{ $billingField === 'billing_address' ? 3 : 1 }}" maxlength="255" required>
            @error($billingField)<span class="invalid-feedback" role="alert">{{ $message }}</span>@enderror
        </div>
    @endforeach
    <div class="col-12 col-md-6">
        <label class="form-label" for="deposit-billing-country">{{ __('Country') }}</label>
        <select id="deposit-billing-country" form="wallet-deposit" name="country"
                class="form-select @error('country') is-invalid @enderror" required>
            <option value="">{{ __('Select country') }}</option>
            @foreach($countries as $country)
                <option value="{{ $country->name }}" @selected($billingValues['country'] === $country->name)>{{ $country->name }}</option>
            @endforeach
        </select>
        @error('country')<span class="invalid-feedback" role="alert">{{ $message }}</span>@enderror
    </div>
</div>
<div class="deposit-billing-error text-danger small mt-2 d-none">{{ __('Please complete all billing details') }}</div>
