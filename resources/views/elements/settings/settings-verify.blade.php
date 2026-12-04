<div class="onboarding-page verification-onboarding">
    @if(GenericHelper::isCreatorAccessEnforced() && GenericHelper::canAccessCreatorOnboarding())
        {{-- Phones only: from md up the settings menu beside the page already links to Creator. --}}
        <a class="onboarding-row-action d-inline-flex d-md-none align-items-center gap-1 mb-3" href="{{ route('my.settings', ['type' => 'creator']) }}">
            @include('elements.icon', ['icon' => 'arrow-back-outline', 'variant' => 'small', 'classes' => 'onboarding-back-icon'])
            {{ __('Back to creator setup') }}
        </a>
    @endif

    <form class="verify-form" action="{{ route('my.settings.verify.save') }}" method="POST">
        @csrf
        {{-- No visible heading: the page title already names this checklist. --}}
        <section aria-label="{{ __('Verification requirements') }}">
            <ul class="onboarding-list list-group list-group-flush">
                <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3">
                    <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 {{ $verificationEmailComplete ? 'text-success' : 'text-body-tertiary' }}" aria-hidden="true">
                        @include('elements.icon', ['icon' => $verificationEmailComplete ? 'checkmark-circle-outline' : 'mail-outline', 'variant' => 'mediumish'])
                    </div>
                    <div class="flex-grow-1 text-break">
                        <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                            <h4 class="fs-6 lh-base mb-0">{{ __('Email address') }}</h4>
                            @include('elements.settings.status-pill', ['state' => $verificationEmailComplete ? 'success' : 'warning', 'label' => $verificationEmailComplete ? __('Complete') : __('Needs confirmation')])
                        </div>
                        @if(!$verificationEmailComplete)
                            <a class="onboarding-row-action d-inline-flex align-items-start mt-1" href="{{ $verificationEmailActionUrl }}">{{ __('Confirm email') }}</a>
                        @endif
                    </div>
                </li>
                <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3">
                    <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 {{ $verificationBirthdateComplete ? 'text-success' : 'text-body-tertiary' }}" aria-hidden="true">
                        @include('elements.icon', ['icon' => $verificationBirthdateComplete ? 'checkmark-circle-outline' : 'calendar-outline', 'variant' => 'mediumish'])
                    </div>
                    <div class="flex-grow-1 text-break">
                        <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                            <h4 class="fs-6 lh-base mb-0">{{ __('Birthdate') }}</h4>
                            @include('elements.settings.status-pill', ['state' => $verificationBirthdateComplete ? 'success' : 'warning', 'label' => $verificationBirthdateComplete ? __('Complete') : __('Not provided')])
                        </div>
                        @if(!$verificationBirthdateComplete)
                            <a class="onboarding-row-action d-inline-flex align-items-start mt-1" href="{{ $verificationBirthdateActionUrl }}">{{ __('Add birthdate') }}</a>
                        @endif
                    </div>
                </li>
                <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3">
                    <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 {{ $verificationDocumentStatus === 'verified' ? 'text-success' : 'text-body-tertiary' }}" aria-hidden="true">
                        @if($verificationDocumentStatus === 'verified')
                            @include('elements.icon', ['icon' => 'checkmark-circle-outline', 'variant' => 'mediumish'])
                        @elseif($verificationDocumentStatus === 'pending')
                            @include('elements.icon', ['icon' => 'time-outline', 'variant' => 'mediumish'])
                        @elseif($verificationDocumentStatus === 'rejected')
                            @include('elements.icon', ['icon' => 'alert-circle-outline', 'variant' => 'mediumish', 'classes' => 'text-warning'])
                        @else
                            @include('elements.icon', ['icon' => 'shield-outline', 'variant' => 'mediumish'])
                        @endif
                    </div>
                    <div class="flex-grow-1 text-break">
                        <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                            <h4 class="fs-6 lh-base mb-0">{{ __('ID documents') }}</h4>
                            @if($verificationDocumentStatus === 'verified')
                                @include('elements.settings.status-pill', ['state' => 'success', 'label' => __('Approved')])
                            @elseif($verificationDocumentStatus === 'pending')
                                @include('elements.settings.status-pill', ['state' => 'info', 'label' => __('Awaiting review')])
                            @elseif($verificationDocumentStatus === 'rejected')
                                @include('elements.settings.status-pill', ['state' => 'danger', 'label' => __('Rejected')])
                            @else
                                @include('elements.settings.status-pill', ['state' => 'secondary', 'label' => __('Not submitted')])
                            @endif
                        </div>
                        <div role="status">
                            @if($verificationDocumentStatus === 'pending')
                                <p class="small text-muted mb-0 mt-1">{{ __('Your files have been received. No further upload is needed right now.') }} {{ __('You will be notified when your ID review is complete.') }}</p>
                            @elseif($verificationDocumentStatus === 'verified')
                                <p class="small text-muted mb-0 mt-1">{{ $verificationComplete ? __('Your identity verification is complete.') : __('Your ID documents have been approved.') }}</p>
                            @elseif($verificationDocumentStatus === 'rejected')
                                <p class="small text-muted mb-0 mt-1">{{ __('Review the explanation and submit new photos below.') }}</p>
                                <p class="small mb-0 mt-2 text-break">{{ $verificationRejectionReason }}</p>
                            @else
                                <p class="small text-muted mb-0 mt-1">{{ __('Submit your ID documents for review.') }}</p>
                            @endif
                        </div>
                    </div>
                </li>
            </ul>
        </section>

        @if($verificationCanSubmit)
            <section class="settings-panel p-3 border rounded-3 bg-body-tertiary mt-4" aria-labelledby="verification-documents-heading">
                @include('elements.settings.section-heading', [
                    'id' => 'verification-documents-heading',
                    'title' => $verificationDocumentStatus === 'rejected' ? __('Upload new ID documents') : __('Your ID documents'),
                    'description' => __('Please attach clear photos of your ID card back and front side.'),
                ])
                @if((string) $verificationInstructions !== '')
                    <aside class="onboarding-instructions text-break text-muted mb-3">
                        {{ $verificationInstructions }}
                    </aside>
                @endif

                <div class="mb-3">
                    @include('elements.settings.upload-dropzone', ['helpId' => 'verification-file-help'])
                </div>

                @if(getSetting('compliance.enforce_tos_check_on_id_verify'))
                    <div class="form-check settings-consent mb-1">
                        <input class="form-check-input @error('terms') is-invalid @enderror" id="terms" type="checkbox" name="terms" value="1" required @checked(old('terms'))>
                        <label class="form-check-label" for="terms">
                            {{ __('I have read and accept the') }} <a href="{{ route('pages.get', ['slug' => GenericHelper::getTOSPage()->slug]) }}">{{ __('Terms of Use') }}</a>.
                        </label>
                        @error('terms')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                @endif

                @if(getSetting('compliance.enforce_media_agreement_on_id_verify'))
                    <div class="form-check settings-consent mb-1">
                        <input class="form-check-input @error('media_checkbox') is-invalid @enderror" id="media_checkbox" type="checkbox" name="media_checkbox" value="1" required @checked(old('media_checkbox'))>
                        <label class="form-check-label" for="media_checkbox">
                            {{ __('I agree to the public use and display of my media on this site.') }}
                        </label>
                        @error('media_checkbox')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                @endif

                <div class="d-grid mt-3">
                    <button type="submit" class="btn btn-primary mb-0">{{ __('Submit for review') }}</button>
                </div>
            </section>
        @elseif((string) $verificationInstructions !== '')
            <section class="settings-panel p-3 border rounded-3 bg-body-tertiary mt-4" aria-labelledby="verification-guidance-heading">
                @include('elements.settings.section-heading', ['id' => 'verification-guidance-heading', 'title' => __('Verification guidance'), 'classes' => 'mb-2'])
                <div class="onboarding-instructions text-break text-muted">
                    {{ $verificationInstructions }}
                </div>
            </section>
        @endif
    </form>
    @include('elements.uploaded-file-preview-template')
</div>
