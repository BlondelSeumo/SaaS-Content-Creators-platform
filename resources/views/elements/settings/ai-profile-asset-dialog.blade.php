{{-- Generate avatar / Generate cover: an optional description, then a preview; the profile changes only on Use. --}}
<div class="modal fade" id="ai-profile-asset-dialog" tabindex="-1" aria-labelledby="ai-profile-asset-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header gap-2">
                @include('elements.icon', ['icon' => 'sparkles-outline', 'variant' => 'mediumish', 'classes' => 'text-primary'])
                <h5 class="modal-title" id="ai-profile-asset-title" data-avatar="{{ __('Generate avatar') }}" data-cover="{{ __('Generate cover') }}">{{ __('Generate avatar') }}</h5>
                <button type="button" class="btn-close ms-auto m-0" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body">
                <div class="ai-profile-asset-message alert alert-danger d-none" role="alert"></div>
                <form class="ai-profile-asset-form">
                    <div class="border rounded-3 p-2 composer-box">
                        <label for="ai-profile-asset-prompt" class="visually-hidden">{{ __('Description') }}</label>
                        <textarea id="ai-profile-asset-prompt" class="form-control border-0 shadow-none px-1" rows="3" maxlength="500"
                                  data-avatar="{{ __('Describe your avatar') }}" data-cover="{{ __('Describe your cover') }}"></textarea>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                        <span class="small text-body-secondary flex-fill">
                            {{ __('Leave it empty to use your AI preferences.') }}
                            <button type="button" class="form-action-link ai-profile-asset-preferences">{{ __('Edit preferences') }}</button>
                        </span>
                        <button type="submit" class="btn btn-primary creator-submit-button gap-2 ms-auto mb-0 ai-profile-asset-generate">
                            <span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
                            <span class="ai-profile-asset-generate-icon d-inline-flex">@include('elements.icon', ['icon' => 'sparkles-outline', 'variant' => 'xsmall'])</span>
                            <span class="ai-profile-asset-generate-label" data-idle="{{ __('Generate') }}" data-busy="{{ __('Generating') }}">{{ __('Generate') }}</span>
                        </button>
                    </div>
                </form>
                <div class="ai-profile-asset-result d-none" aria-live="polite">
                    <div class="position-relative">
                        <div class="ai-profile-asset-preview"></div>
                        <span class="spinner-border text-primary position-absolute top-50 start-50 translate-middle d-none ai-profile-asset-spinner" aria-hidden="true"></span>
                    </div>
                    <div class="d-flex flex-wrap justify-content-end gap-2 mt-3">
                        <button type="button" class="btn btn-outline-secondary creator-submit-button mb-0" data-ai-profile-asset-action="back">{{ __('Back') }}</button>
                        <button type="button" class="btn btn-outline-secondary creator-submit-button mb-0" data-ai-profile-asset-action="retry">{{ __('Try again') }}</button>
                        <button type="button" class="btn btn-primary creator-submit-button mb-0" data-ai-profile-asset-action="use">{{ __('Use') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
