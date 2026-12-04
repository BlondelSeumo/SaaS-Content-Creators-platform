{{--
    Avatar or cover editor on the Profile settings page. The action buttons show on hover or
    keyboard focus, and always on touch screens (settings.css); profile.js wires upload/remove.
    The theme sizes .profile-cover-bg and .avatar-holder (ring and background included).
--}}
<div class="card {{ $assetType === 'cover' ? 'profile-cover-bg position-relative z-1 overflow-hidden' : 'avatar-holder position-relative z-2 overflow-visible bg-transparent border-0 shadow-none' }}">
    <img class="card-img-top {{ $assetType === 'cover' ? 'centered-and-cropped' : '' }}" src="{{ $assetSrc }}" alt="{{ $assetType === 'cover' ? __('Profile cover') : __('Profile avatar') }}">

    <div class="profile-asset-loading position-absolute top-0 start-0 w-100 h-100 z-3 pe-none bg-black bg-opacity-25 {{ $assetType === 'cover' ? '' : 'rounded-circle overflow-hidden' }} d-none">
        <div class="shimmer position-absolute top-0 start-0 w-100 h-100"></div>
    </div>

    <div class="card-img-overlay d-flex justify-content-center align-items-center">
        <div class="actions-holder d-flex gap-1">
            @if(getSetting('ai.images_enabled'))
                <button type="button" class="h-pill h-pill-media h-pill-media--light justify-content-center p-1 border-0 rounded-circle"
                        aria-haspopup="dialog" aria-controls="ai-profile-asset-dialog" aria-label="{{ $generateLabel }}"
                        data-ai-profile-asset="{{ $assetType }}"
                        data-bs-toggle="tooltip" data-bs-placement="top" title="{{ $generateLabel }}">
                    @include('elements.icon', ['icon' => 'sparkles-outline', 'variant' => 'medium', 'centered' => true, 'classes' => ''])
                </button>
            @endif
            <button type="button" class="h-pill h-pill-media h-pill-media--light justify-content-center p-1 border-0 rounded-circle upload-button"
                    aria-label="{{ $uploadLabel }}" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ $uploadLabel }}">
                @include('elements.icon', ['icon' => 'image', 'variant' => 'medium', 'centered' => true, 'classes' => ''])
            </button>
            <button type="button" class="h-pill h-pill-media h-pill-media--light justify-content-center p-1 border-0 rounded-circle"
                    data-remove-profile-asset="{{ $assetType }}"
                    aria-label="{{ $removeLabel }}" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ $removeLabel }}">
                @include('elements.icon', ['icon' => 'close', 'variant' => 'medium', 'centered' => true, 'classes' => ''])
            </button>
        </div>
    </div>
</div>
