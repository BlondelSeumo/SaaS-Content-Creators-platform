@if($ratesCanManage)
<form method="POST" action="{{route('my.settings.rates.save')}}">
    @csrf
    <section class="settings-panel p-3 border rounded-3 bg-body-tertiary" aria-labelledby="rates-heading">
        @include('elements.settings.section-heading', ['id' => 'rates-heading', 'title' => __('Subscription prices'), 'classes' => 'mb-0'])
        <div class="list-group list-group-flush">
            {{-- rates.js saves this switch immediately and swaps the free note for the prices and the offer. --}}
            @include('elements.settings.toggle-row', [
                'id' => 'paid-profile',
                'name' => 'paid-profile',
                'label' => __('Paid profile'),
                'description' => $ratesProfileTypeNote,
                'checked' => $ratesHasPaidProfile,
                'disabled' => $ratesProfileTypeLocked,
            ])
            <div data-free-profile-info class="list-group-item bg-transparent border-0 px-0 py-3 {{ $ratesHasPaidProfile ? 'd-none' : '' }}" role="status" aria-live="polite">
                <div class="d-flex align-items-start gap-3">
                    <span class="text-primary flex-shrink-0">
                        @include('elements.icon', ['icon' => 'information-circle-outline', 'variant' => 'medium', 'centered' => true])
                    </span>
                    <div>
                        {{-- lh-sm puts the title's letters level with the middle of the 24px icon beside it. --}}
                        <div class="fw-semibold lh-sm mb-1">{{ __('Your profile is free') }}</div>
                        <p class="small text-muted mb-0">{{ __('People can access your profile without a subscription. Enable Paid profile to configure monthly and bundle prices.') }}</p>
                    </div>
                </div>
            </div>
            {{-- Bundle columns hold per-month prices; rates.js updates each bundle's total as the choices change. --}}
            <div class="list-group-item bg-transparent border-0 px-0 py-0 paid-profile-rates {{ $ratesHasPaidProfile ? '' : 'd-none' }}">
                @if($ratesOffer)
                    <div class="d-flex align-items-start gap-2 py-3 border-bottom small text-body-secondary" role="status">
                        {{-- mt-1 lowers the 18px icon to the middle of the note's first line. --}}
                        @include('elements.icon', ['icon' => 'information-circle-outline', 'variant' => 'small', 'centered' => false, 'classes' => 'flex-shrink-0 mt-1'])
                        <span>{{ $ratesOffer['note'] }}</span>
                    </div>
                @endif
                <div class="row g-2 align-items-center py-3">
                    <div class="col">
                        <label for="profile_access_price" class="fw-semibold mb-0">{{ __('Monthly price') }}</label>
                    </div>
                    <div class="col-6 col-sm-5 col-md-4">
                        <div class="input-group">
                            @if($ratesCurrencyLeft)
                                <span class="input-group-text">{{ $ratesCurrencySymbol }}</span>
                            @endif
                            <input type="text" inputmode="decimal" class="form-control @error('profile_access_price') is-invalid @enderror" id="profile_access_price" name="profile_access_price" value="{{ old('profile_access_price', $ratesMonthlyPrice) }}" data-rates-monthly @error('profile_access_price') aria-describedby="profile_access_price_error" @enderror>
                            @if(!$ratesCurrencyLeft)
                                <span class="input-group-text">{{ $ratesCurrencySymbol }}</span>
                            @endif
                        </div>
                    </div>
                </div>
                @error('profile_access_price')
                    <div class="invalid-feedback d-block mt-0 mb-3" id="profile_access_price_error">{{ $message }}</div>
                @enderror

                <div class="border-top pt-3">
                    <div class="fw-semibold">{{ __('Bundles') }}</div>
                    <div class="small text-body-secondary">{{ __('Fans pay for several months at once and save.') }}</div>
                    @foreach($ratesBundles as $bundle)
                        <div class="row g-2 align-items-center py-2">
                            <div class="col">
                                <label for="{{ $bundle['field'] }}" class="mb-0">{{ $bundle['label'] }}</label>
                                <div class="small text-body-secondary" id="{{ $bundle['field'] }}_summary" data-bundle-summary="{{ $bundle['months'] }}">{{ $bundle['summary'] }}</div>
                            </div>
                            <div class="col-6 col-sm-5 col-md-4">
                                <select class="form-select @error($bundle['field']) is-invalid @enderror" id="{{ $bundle['field'] }}" name="{{ $bundle['field'] }}" data-bundle-months="{{ $bundle['months'] }}" @if($bundle['keepPrice']) data-keep-price="{{ $bundle['keepPrice'] }}" @endif aria-describedby="{{ $bundle['field'] }}_summary @error($bundle['field']) {{ $bundle['field'] }}_error @enderror">
                                    @foreach($bundle['options'] as $option)
                                        <option value="{{ $option['value'] }}" @selected((string) old($bundle['field'], $bundle['choice']) === $option['value'])>{{ $option['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        @error($bundle['field'])
                            <div class="invalid-feedback d-block mt-0 mb-2" id="{{ $bundle['field'] }}_error">{{ $message }}</div>
                        @enderror
                    @endforeach
                </div>

                <div class="d-grid border-top pt-3 mt-2">
                    <button class="btn btn-primary mb-0" type="submit">{{__('Save')}}</button>
                </div>
            </div>
        </div>
    </section>
</form>

{{-- The offer is a secondary group: an expandable panel that starts closed and opens on load while an offer is running or
     has ended (its header then names it) or when starting one was rejected. rates.js hides it with the prices for a free
     profile. See docs/settings-ui.md. --}}
@if($ratesOffer || $ratesOfferForm)
    @include('elements.settings.panel', [
        'panelId' => 'rates-offer-options',
        'panelTitle' => __('Limited-time offer'),
        'panelDescription' => $ratesOffer ? $ratesOffer['title'] : __('Discount all your prices for a few days. Your regular prices come back on their own.'),
        'panelOpen' => $ratesOffer || $errors->hasAny(['offer_discount', 'offer_days']),
        'panelBody' => 'elements.settings.rates-offer',
        'panelClasses' => 'mt-3 paid-profile-rates'.($ratesHasPaidProfile ? '' : ' d-none'),
    ])
@endif
@elseif($ratesProfileTypeNote)
    <section class="settings-panel p-3 border rounded-3 bg-body-tertiary" aria-labelledby="rates-heading">
        @include('elements.settings.section-heading', ['id' => 'rates-heading', 'title' => __('Subscription prices'), 'description' => $ratesProfileTypeNote, 'classes' => 'mb-0'])
    </section>
@endif
