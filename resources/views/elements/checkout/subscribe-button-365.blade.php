<button class="btn btn-round btn-outline-primary w-100 d-flex flex-wrap justify-content-between align-items-center column-gap-2 mt-2 mb-2 px-4 px-md-5 to-tooltip {{((Auth::check() && !GenericHelper::isEmailEnforcedAndValidated()) || (Auth::check() && !GenericHelper::creatorCanEarnMoney($user)) ) ? 'disabled' : ''}}"
        @if(Auth::check())
            @if(!Auth::user()->email_verified_at && getSetting('site.enforce_email_validation'))
                data-bs-placement="top"
                title="{{__('Please verify your account')}}"
            @elseif(!GenericHelper::creatorCanEarnMoney($user))
                data-bs-placement="top"
                title="{{__('This creator cannot earn money yet')}}"
            @else
                data-bs-toggle="modal"
                data-bs-target="#checkout-center"
                data-type="yearly-subscription"
                data-recipient-id="{{$user->id}}"
                data-amount="{{$user->profile_access_price_12_months ? $user->profile_access_price_12_months * 12 : 0}}"
                data-first-name="{{Auth::user()->first_name}}"
                data-last-name="{{Auth::user()->last_name}}"
                data-billing-address="{{Auth::user()->billing_address}}"
                data-country="{{Auth::user()->country}}"
                data-city="{{Auth::user()->city}}"
                data-state="{{Auth::user()->state}}"
                data-postcode="{{Auth::user()->postcode}}"
                data-available-credit="{{Auth::user()->wallet->total}}"
                data-username="{{$user->username}}"
                data-name="{{$user->name}}"
                data-avatar="{{$user->avatar}}"
            @endif
        @else
            data-bs-toggle="modal"
            data-bs-target="#login-dialog"
    @endif
>
    {{-- The bundle length with its discount (the running offer's, otherwise its saving against the monthly price; see ProfileController), then the total. --}}
    <span class="text-nowrap">
        {{trans_choice('months', 12,['number'=>12])}}
        @if(($bundleDiscounts['365'] ?? 0) > 0)
            ({{ __(':percent% off', ['percent' => $bundleDiscounts['365']]) }})
        @endif
    </span>
    <span class="text-nowrap">{{ __(':amount total', ['amount' => \App\Providers\SettingsServiceProvider::getWebsiteFormattedAmount(number_format($user->profile_access_price_12_months * 12, 2, '.', ''))]) }}</span>
</button>
