@if(!GenericHelper::isCreatorAccessEnforced())
    <p>{{ __('Everyone can publish on this site. No creator application is required.') }}</p>
@else
    <div class="onboarding-page creator-onboarding">
        @if($creatorSummaryHeading)
            <header class="creator-onboarding-header mb-4" role="status">
                <h2 class="fs-5 fw-bold mb-2">{{ $creatorSummaryHeading }}</h2>
                <p class="text-muted mb-0">{{ $creatorSummaryBody }}</p>
            </header>
        @endif

        {{-- No visible heading: the page title already names this checklist. --}}
        <section aria-label="{{ __('Publishing requirements') }}">
            <ul class="onboarding-list list-group list-group-flush">
                <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3">
                    <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 {{ $creatorEnrollment?->status === \App\Model\CreatorEnrollment::APPROVED_STATUS ? 'text-success' : 'text-body-tertiary' }}" aria-hidden="true">
                        @include('elements.icon', ['icon' => $creatorApplicationIcon, 'variant' => 'mediumish'])
                    </div>
                    <div class="flex-grow-1 text-break">
                        <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                            <h4 class="fs-6 lh-base mb-0">{{ __('Creator application') }}</h4>
                            @include('elements.settings.status-pill', ['state' => $creatorApplicationStatusState, 'label' => $creatorApplicationStatus])
                        </div>
                        <p class="small text-muted mb-0 mt-1">{{ $creatorApplicationCopy }}</p>
                        @if($creatorEnrollment?->status === \App\Model\CreatorEnrollment::REJECTED_STATUS || $creatorEnrollment?->status === \App\Model\CreatorEnrollment::REVOKED_STATUS)
                            <p class="small mb-0 mt-2 text-break">{{ $creatorEnrollment->rejection_reason }}</p>
                        @endif
                    </div>
                </li>
                @if($creatorRequiresIdentity)
                    <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3">
                        <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 {{ $creatorIdentityComplete ? 'text-success' : 'text-body-tertiary' }}" aria-hidden="true">
                            @include('elements.icon', ['icon' => $creatorIdentityIcon, 'variant' => 'mediumish'])
                        </div>
                        <div class="flex-grow-1 text-break">
                            <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                                <h4 class="fs-6 lh-base mb-0">{{ __('Identity verification') }}</h4>
                                @include('elements.settings.status-pill', ['state' => $creatorIdentityStatusState, 'label' => $creatorIdentityStatus])
                            </div>
                            <p class="small text-muted mb-0 mt-1">{{ $creatorIdentityCopy }}</p>
                            @if($creatorIdentityActionUrl)
                                <a class="onboarding-row-action d-inline-flex align-items-start mt-1" href="{{ $creatorIdentityActionUrl }}">{{ $creatorIdentityActionLabel }}</a>
                            @endif
                        </div>
                    </li>
                @endif
            </ul>
        </section>

        @if($creatorAcceptsApplications && (!$creatorEnrollment || $creatorEnrollment->status === \App\Model\CreatorEnrollment::REJECTED_STATUS))
            <form id="creator-application" class="settings-panel p-3 border rounded-3 bg-body-tertiary mt-4" method="POST" action="{{ route('my.settings.creator.apply') }}" aria-labelledby="creator-application-heading">
                @csrf
                {{-- The message field labels itself, so only instant activation needs a description. --}}
                @include('elements.settings.section-heading', [
                    'id' => 'creator-application-heading',
                    'title' => __('Your application'),
                    'description' => $creatorAgreement && GenericHelper::isInstantCreatorActivation() ? __('Accept the agreement to activate creator access.') : null,
                ])
                @if((string) $creatorApplicationInstructions !== '')
                    <div class="onboarding-instructions mb-3 text-break">
                        {{ $creatorApplicationInstructions }}
                    </div>
                @endif
                @if(!GenericHelper::isInstantCreatorActivation())
                    <div class="mb-3">
                        <label class="form-label" for="creator-application-message">{{ __('Tell us about your content and include any relevant links.') }}</label>
                        <textarea class="form-control @error('application_message') is-invalid @enderror" id="creator-application-message" name="application_message" rows="4" maxlength="5000" @required($creatorApplicationRequiresMessage)>{{ $creatorApplicationMessage }}</textarea>
                        @if(!$creatorApplicationRequiresMessage)
                            <div class="form-text">{{ __('Optional') }}</div>
                        @endif
                        @error('application_message')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                @endif
                @if($creatorAgreement)
                    <div class="form-check settings-consent mb-1">
                        <input class="form-check-input @error('agreement_accepted') is-invalid @enderror" type="checkbox" id="creator-agreement-accepted" name="agreement_accepted" value="1" required @checked(old('agreement_accepted'))>
                        <label class="form-check-label" for="creator-agreement-accepted">
                            {{ __('I have read and accept the') }} <a href="{{ route('pages.get', ['slug' => $creatorAgreement->slug]) }}" target="_blank" rel="noopener">{{ __('Creator Agreement') }}</a>.
                        </label>
                        @error('agreement_accepted')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                @endif
                <div class="d-grid mt-3">
                    <button type="submit" class="btn btn-primary mb-0">{{ $creatorEnrollment ? __('Apply again') : __('Apply') }}</button>
                </div>
            </form>
        @endif
    </div>
@endif
