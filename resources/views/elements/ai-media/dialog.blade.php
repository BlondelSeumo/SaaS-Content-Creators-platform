@if(AiMediaHelper::canOpen($aiMediaArea))
<div class="modal fade" id="ai-media-dialog" tabindex="-1" aria-labelledby="ai-media-dialog-title" aria-hidden="true" data-ai-media-config="{{ json_encode(AiMediaHelper::dialogConfig($aiMediaArea)) }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header gap-2">
                @include('elements.icon', ['icon' => 'sparkles-outline', 'variant' => 'mediumish', 'classes' => 'text-primary'])
                <h5 class="modal-title" id="ai-media-dialog-title">{{ __('Generate media') }}</h5>
                <div class="d-flex align-items-center gap-3 ms-auto">
                    <span class="ai-media-allowance small text-body-secondary d-none d-sm-inline" role="status" aria-live="polite"></span>
                    <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
            </div>
            <div class="modal-body">
                <div class="ai-media-message alert d-none" role="status" aria-live="polite"></div>
                <div class="ai-media-create">
                    <form class="ai-media-form d-none">
                        <fieldset class="ai-media-inputs">
                            <legend class="visually-hidden">{{ __('Generate media') }}</legend>
                            <div class="border rounded-3 p-2 composer-box ai-media-composer ai-media-reference-upload">
                                <div class="ai-media-reference-selected d-none mb-2">
                                    <div class="d-inline-flex align-items-center gap-2 bg-body-tertiary rounded-3 p-1 pe-2 mw-100">
                                        <img class="rounded-2 object-fit-cover flex-shrink-0 ai-media-reference-preview" width="36" height="36" alt="{{ __('Reference image') }}">
                                        <span class="small text-body-secondary">{{ __('This image will be sent to the configured AI provider.') }}</span>
                                        <button type="button" class="btn btn-link text-body-secondary p-0 mb-0 ai-media-reference-remove" aria-label="{{ __('Remove reference image') }}">
                                            @include('elements.icon', ['icon' => 'close-outline', 'variant' => 'small'])
                                        </button>
                                    </div>
                                </div>
                                <label for="ai-media-prompt" class="visually-hidden">{{ __('Prompt') }}</label>
                                <textarea id="ai-media-prompt" name="prompt" class="form-control border-0 shadow-none px-1" rows="3" maxlength="2000" required placeholder="{{ __('Describe the image or video you want to create.') }}"></textarea>
                                <div class="d-flex align-items-center flex-wrap gap-1 mt-2">
                                    <div class="d-flex gap-1 border-end pe-2 me-1 ai-media-type" role="radiogroup" aria-label="{{ __('Media type') }}">
                                        <input type="radio" class="btn-check" name="type" id="ai-media-type-image" value="image" autocomplete="off" checked>
                                        <label class="h-pill h-pill-primary ai-media-option small px-2 py-1 gap-1 mb-0" for="ai-media-type-image">
                                            @include('elements.icon', ['icon' => 'image-outline', 'variant' => 'xsmall'])
                                            <span>{{ __('Image') }}</span>
                                        </label>
                                        <input type="radio" class="btn-check" name="type" id="ai-media-type-video" value="video" autocomplete="off">
                                        <label class="h-pill h-pill-primary ai-media-option small px-2 py-1 gap-1 mb-0" for="ai-media-type-video">
                                            @include('elements.icon', ['icon' => 'videocam-outline', 'variant' => 'xsmall'])
                                            <span>{{ __('Video') }}</span>
                                        </label>
                                    </div>
                                    <div class="d-flex align-items-center gap-1 border-end pe-2 me-1" role="radiogroup" aria-labelledby="ai-media-format-label">
                                        <span class="small text-body-secondary me-1" id="ai-media-format-label">{{ __('Format') }}</span>
                                        <input type="radio" class="btn-check" name="aspect_ratio" id="ai-media-format-square" value="1:1" autocomplete="off" checked>
                                        <label class="h-pill h-pill-primary ai-media-option small px-2 py-1 mb-0" for="ai-media-format-square" data-bs-toggle="tooltip" data-bs-placement="top" data-tooltip-touch="true" title="{{ __('Square') }} (1:1)">
                                            @include('elements.icon', ['icon' => 'square-outline', 'variant' => 'xsmall'])
                                            <span class="visually-hidden">{{ __('Square') }}</span>
                                        </label>
                                        <input type="radio" class="btn-check" name="aspect_ratio" id="ai-media-format-landscape" value="16:9" autocomplete="off">
                                        <label class="h-pill h-pill-primary ai-media-option small px-2 py-1 mb-0" for="ai-media-format-landscape" data-bs-toggle="tooltip" data-bs-placement="top" data-tooltip-touch="true" title="{{ __('Landscape') }} (16:9)">
                                            @include('elements.icon', ['icon' => 'tablet-landscape-outline', 'variant' => 'xsmall'])
                                            <span class="visually-hidden">{{ __('Landscape') }}</span>
                                        </label>
                                        <input type="radio" class="btn-check" name="aspect_ratio" id="ai-media-format-portrait" value="9:16" autocomplete="off">
                                        <label class="h-pill h-pill-primary ai-media-option small px-2 py-1 mb-0" for="ai-media-format-portrait" data-bs-toggle="tooltip" data-bs-placement="top" data-tooltip-touch="true" title="{{ __('Portrait') }} (9:16)">
                                            @include('elements.icon', ['icon' => 'tablet-portrait-outline', 'variant' => 'xsmall'])
                                            <span class="visually-hidden">{{ __('Portrait') }}</span>
                                        </label>
                                    </div>
                                    <div class="ai-media-duration d-none">
                                        <div class="d-flex gap-1 border-end pe-2 me-1" role="radiogroup" aria-label="{{ __('Duration') }}">
                                            <input type="radio" class="btn-check" name="duration" id="ai-media-duration-5" value="5" autocomplete="off" checked>
                                            <label class="h-pill h-pill-primary ai-media-option small px-2 py-1 mb-0" for="ai-media-duration-5" title="{{ __('5 seconds') }}">{{ __(':seconds s', ['seconds' => 5]) }}</label>
                                            <input type="radio" class="btn-check" name="duration" id="ai-media-duration-10" value="10" autocomplete="off">
                                            <label class="h-pill h-pill-primary ai-media-option small px-2 py-1 mb-0" for="ai-media-duration-10" title="{{ __('10 seconds') }}">{{ __(':seconds s', ['seconds' => 10]) }}</label>
                                        </div>
                                    </div>
                                    <button type="button" class="h-pill h-pill-primary ai-media-option small px-2 py-1 gap-1 mb-0 ai-media-reference-choose" title="{{ __('Reference image (optional)') }}" aria-expanded="false" aria-controls="ai-media-references">
                                        @include('elements.icon', ['icon' => 'images-outline', 'variant' => 'xsmall'])
                                        <span>{{ __('Add photo') }}</span>
                                    </button>
                                    <button type="submit" class="btn btn-primary creator-submit-button gap-2 ms-auto mb-0 ai-media-submit">
                                        @include('elements.icon', ['icon' => 'sparkles-outline', 'variant' => 'xsmall'])
                                        <span>{{ __('Generate') }}</span>
                                    </button>
                                </div>
                            </div>
                            <div class="ai-media-references d-none border rounded-3 p-2 mt-2" id="ai-media-references">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="small fw-semibold">{{ __('Your images') }}</span>
                                    <button type="button" class="btn btn-link text-body-secondary p-1 mb-0 ai-media-reference-close" aria-label="{{ __('Close image selection') }}">
                                        @include('elements.icon', ['icon' => 'close-outline', 'variant' => 'small'])
                                    </button>
                                </div>
                                <p class="ai-media-references-message small text-body-secondary mb-2" role="status"></p>
                                <div class="row row-cols-4 row-cols-sm-6 g-2 ai-media-references-list">
                                    <div class="col">
                                        <button type="button" class="btn p-0 m-0 w-100 border rounded overflow-hidden ai-media-reference-upload-button" title="{{ __('Upload image') }}">
                                            <span class="ratio ratio-1x1 d-block">
                                                <span class="d-flex flex-column align-items-center justify-content-center gap-1 small text-body-secondary">
                                                    @include('elements.icon', ['icon' => 'cloud-upload-outline', 'variant' => 'small'])
                                                    <span>{{ __('Upload') }}</span>
                                                </span>
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </fieldset>
                    </form>
                    <div class="d-flex align-items-center gap-2 mt-4 mb-2">
                        <h6 class="mb-0">{{ __('Your generations') }}</h6>
                        <button type="button" class="btn btn-link text-body-secondary p-1 mb-0 ms-auto ai-media-refresh" title="{{ __('Refresh') }}" aria-label="{{ __('Refresh') }}">
                            @include('elements.icon', ['icon' => 'refresh-outline', 'variant' => 'small'])
                        </button>
                    </div>
                    <p class="ai-media-history-empty small text-body-secondary mb-0">{{ __('No generated media yet.') }}</p>
                    <div class="ai-media-history row row-cols-3 row-cols-sm-5 g-2"></div>
                    <p class="small text-body-secondary mb-0 mt-3">{{ AiMediaHelper::keepsGoingWhenClosed() ? __('Generation keeps going if you close this window.') : __('Keep this window open until your media is ready.') }} {{ __('Results are saved to your vault.') }}</p>
                </div>
                <div class="ai-media-result d-none" aria-live="polite">
                    <div class="ai-media-current-preview"></div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <p class="ai-media-current-prompt small text-body-secondary text-truncate flex-fill mb-0"></p>
                        <div class="d-flex flex-wrap gap-2 ms-auto ai-media-current-actions"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endif
