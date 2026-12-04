<div class="d-flex flex-wrap reel-create-page">
    <div class="col-12 px-0">
        @include('elements.uploaded-file-preview-template')
        @include('elements.vault.picker')
        @include('elements.ai-media.dialog', ['aiMediaArea' => 'reel'])
        @include('elements.attachments-uploading-dialog')

        <div class="d-flex justify-content-between align-items-center pt-4 pb-3 px-3 border-bottom">
            <h5 class="text-truncate fw-bold text-dark-r mb-0">
                {{ isset($editor) ? __('Edit reel') : __('Create a reel') }}
            </h5>
            <a href="{{ route('reels.index') }}" class="btn btn-sm btn-outline-primary">{{ __('View reels') }}</a>
        </div>

        <div class="px-3 py-3">
            @unless(isset($editor))
                @include('elements.creator-access-notice')
            @endunless

            <div class="row">
                <div class="col-md-6 mb-4">
                    @include('elements.reels.composer-preview')
                </div>

                <div class="col-md-6 mb-4">
                    <div class="reel-create-panel rounded-2 p-3">
                        @isset($editor)
                            @if($editor['publication_review'])
                                <div class="alert alert-warning" role="status">
                                    <strong>{{ $editor['publication_review']['label'] }}</strong>
                                    @if($editor['publication_review']['rejection_reason'])
                                        <p class="mb-0">{{ $editor['publication_review']['rejection_reason'] }}</p>
                                    @endif
                                </div>
                            @endif
                            <div class="alert alert-danger d-none" id="reel-edit-error" role="alert" tabindex="-1"></div>
                            <button type="button" id="reel-edit-reload" class="btn btn-outline-primary mb-3 d-none">{{ __('Reload reel') }}</button>
                        @endisset
                        @include('elements.reels.create-media')

                        <div class="mt-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <label for="reel-caption" class="mb-0">{{ __('Caption') }}</label>

                                @if(getSetting('ai.text_enabled'))
                                    <button type="button"
                                            class="form-action-link ai-suggest-link"
                                            data-ai-type="reel"
                                            data-ai-target="#reel-caption"
                                            data-loading-text="{{ __('Generating') }}">
                                        {{ __('Suggest text') }}
                                    </button>
                                @endif
                            </div>
                            <textarea id="reel-caption"
                                      class="form-control"
                                      rows="4"
                                      maxlength="2200"
                                      placeholder="{{ __('Write a caption...') }}"
                                      @isset($editor) aria-describedby="reel-edit-caption-error" @endisset>{{ $editor['caption'] ?? '' }}</textarea>
                            @isset($editor)<div class="invalid-feedback" id="reel-edit-caption-error"></div>@endisset
                        </div>

                        @if(getSetting('reels.allow_sounds') || !empty($editor['sound']))
                            @include('elements.stories.story-sound-selector', [
                                'idPrefix' => 'reel',
                                'label' => __('Sound'),
                                'helpText' => __('Start typing to search. Select a sound to attach it to this reel.'),
                                'videoUnavailableText' => null
                            ])
                        @endif

                        @isset($editor)
                            <div class="alert alert-info mt-3 d-none" id="reel-edit-review-notice" role="status">{{ __('Changes to the caption, media or sound will be submitted for review. The reel will be hidden from other viewers until approved.') }}</div>
                        @endisset

                        <div class="creator-form-footer d-flex flex-wrap justify-content-between align-items-center mt-4">
                            <div class="d-flex align-items-center">
                                @if(getSetting('reels.allow_public_reels') || isset($editor))
                                    <div class="form-check form-switch">
                                        <input type="checkbox" class="form-check-input" id="reel-is-public" name="is_public"
                                               @isset($editor) @checked($editor['is_public']) @disabled(!$editor['allow_public'] && !$editor['is_public']) aria-describedby="reel-edit-public-error" @endisset>
                                        <label class="form-check-label" for="reel-is-public" tabindex="0"
                                               data-bs-toggle="tooltip" data-bs-trigger="hover focus" data-tooltip-touch="true"
                                               title="{{ __('On: anyone can view. Off: follower or subscription access is required.') }}">
                                            {{ __('Is public') }}
                                        </label>
                                        @isset($editor)<div class="invalid-feedback" id="reel-edit-public-error"></div>@endisset
                                    </div>
                                @endif
                            </div>

                            <div class="creator-form-actions ms-auto d-flex flex-wrap justify-content-end align-items-center">
                                @isset($editor)
                                    <a href="{{ $editor['back_url'] }}" class="form-action-link">{{ __('Cancel') }}</a>
                                    <button type="button" id="btn-reel-share" class="btn btn-primary creator-submit-button mb-0" disabled>{{ __('Save changes') }}</button>
                                @else
                                    <button type="button" id="btn-reel-clear-draft" class="form-action-link">
                                        {{ __('Clear draft') }}
                                    </button>
                                    <button type="button"
                                            id="btn-reel-share"
                                            class="btn btn-primary creator-submit-button mb-0 {{!GenericHelper::canPublishContent() ? 'disabled' : ''}}"
                                            {{!GenericHelper::canPublishContent() ? 'disabled' : ''}}>
                                        {{ __('Publish reel') }}
                                    </button>
                                @endisset
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
