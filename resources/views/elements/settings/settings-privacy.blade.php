<section class="settings-panel p-3 border rounded-3 bg-body-tertiary mb-3" aria-labelledby="privacy-visibility-heading">
    @include('elements.settings.section-heading', ['id' => 'privacy-visibility-heading', 'title' => __('Profile visibility'), 'classes' => 'mb-0'])
    <div class="list-group list-group-flush">
        @include('elements.settings.toggle-row', [
            'id' => 'public_profile',
            'label' => __('Is public account'),
            'description' => __('Having your profile set to private means:'),
            'details' => [
                __('It will be hidden for search engines and unregistered users entirely.'),
                __('It will also be generally hidden from suggestions and user searches on our platform.'),
            ],
            'checked' => (bool) Auth::user()->public_profile,
        ])
        @if(\App\Providers\ProfileMonetizationServiceProvider::openProfilesAllowed())
            @include('elements.settings.toggle-row', [
                'id' => 'open_profile',
                'label' => __('Open profile'),
                'description' => __('Having your profile set to open means:'),
                'details' => [
                    __('Both registered and unregistered users will be able to see your posts.'),
                    __('If account is private, the content will only be available for registered used.'),
                    __('Paid posts will still be locked for open profiles.'),
                ],
                'checked' => (bool) Auth::user()->open_profile,
            ])
        @endif
    </div>
</section>

<section class="settings-panel p-3 border rounded-3 bg-body-tertiary mb-3" aria-labelledby="privacy-interactions-heading">
    @include('elements.settings.section-heading', ['id' => 'privacy-interactions-heading', 'title' => __('Interactions'), 'classes' => 'mb-0'])
    <div class="list-group list-group-flush">
        @if($showCommentsSetting)
            @include('elements.settings.toggle-row', [
                'id' => 'allow_comments',
                'label' => __('Allow comments'),
                'description' => __('When off, comments on your posts and reels are hidden and nobody can add new ones.'),
                'checked' => Auth::user()->allowsComments(),
            ])
        @endif
        @include('elements.settings.toggle-row', [
            'id' => 'allow_messages',
            'label' => __('Allow direct messages'),
            'description' => __('When off, nobody can message you or reply to your stories. You can still send messages.'),
            'checked' => Auth::user()->allowsMessages(),
        ])
    </div>
</section>

@if($canSwitchTwoFactor)
    <section class="settings-panel p-3 border rounded-3 bg-body-tertiary mb-3" aria-labelledby="privacy-2fa-heading">
        @include('elements.settings.section-heading', ['id' => 'privacy-2fa-heading', 'title' => __('Two-factor authentication'), 'classes' => 'mb-0'])
        <div class="list-group list-group-flush">
            @include('elements.settings.toggle-row', [
                'id' => 'enable_2fa',
                'label' => __('Enable email 2FA'),
                'description' => __('If enabled, access from new devices will be restricted until verified.'),
                'checked' => (bool) Auth::user()->enable_2fa,
            ])
            @if($verifiedDevicesCount || $unverifiedDevicesCount)
                <div class="list-group-item bg-transparent px-0 py-3 allowed-devices {{Auth::user()->enable_2fa ? '' : 'd-none'}}">
                    @if($verifiedDevicesCount)
                        <h4 class="fs-6 fw-semibold mb-2">{{__("Allowed devices")}}</h4>
                        @include('elements.settings.user-devices-list', ['type' => 'verified'])
                    @endif
                    @if($unverifiedDevicesCount)
                        <h4 class="fs-6 fw-semibold mb-2 {{ $verifiedDevicesCount ? 'mt-3' : '' }}">{{__("Un-verified devices")}}</h4>
                        @include('elements.settings.user-devices-list', ['type' => 'unverified'])
                    @endif
                </div>
            @endif
        </div>
    </section>
@endif

@if(getSetting('security.allow_geo_blocking'))
    <section class="settings-panel p-3 border rounded-3 bg-body-tertiary mb-3" aria-labelledby="privacy-geoblocking-heading">
        @include('elements.settings.section-heading', ['id' => 'privacy-geoblocking-heading', 'title' => __('Geo-blocking'), 'classes' => 'mb-0'])
        <div class="list-group list-group-flush">
            @include('elements.settings.toggle-row', [
                'id' => 'enable_geoblocking',
                'label' => __('Enable Geo-blocking'),
                'description' => __('If enabled, visitors from certain countries will be restricted access.'),
                'checked' => (bool) Auth::user()->enable_geoblocking,
            ])
            <div class="list-group-item bg-transparent px-0 py-3">
                <label class="form-label" for="countrySelect">{{__('Country')}}</label>
                <select class="country-select form-select form-select-sm uifield-country" id="countrySelect" required multiple="multiple">
                    @foreach($countries as $country)
                        @if($country->name !== 'All')
                            <option>{{$country->name}}</option>
                        @endif
                    @endforeach
                </select>
            </div>
        </div>
    </section>
@endif

@include('elements.settings.device-delete-dialog')
