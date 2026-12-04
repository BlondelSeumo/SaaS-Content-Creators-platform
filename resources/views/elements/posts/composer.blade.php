@php
    $youtubeEmbedsEnabled = $canCompose && getSetting('feed.youtube_embeds_enabled', false);
    $youtubeAllowedHosts = $youtubeEmbedsEnabled ? app(\App\Services\YouTubeEmbed::class)->allowedHosts() : [];
@endphp
<div class="post-composer" data-mode="{{ $isEditing ? 'edit' : 'create' }}" data-server-time="{{ GenericHelper::userDate(now())->format('Y-m-d\TH:i:s') }}" data-timezone="{{ str_replace('_', ' ', GenericHelper::userTimezone()) }}" data-enable-youtube-embeds="{{ $youtubeEmbedsEnabled ? 'true' : 'false' }}" @if($youtubeEmbedsEnabled) data-youtube-allowed-hosts="{{ json_encode($youtubeAllowedHosts) }}" @endif>
    {{-- One box holds the text, media, settings and toolbar, like the media prompt; the whole box takes dropped files. --}}
    <div class="post-composer-box composer-box border rounded-3 p-2">
        <div class="post-composer-caption">
            <label for="dropzone-uploader" class="visually-hidden">{{ __('Post text') }}</label>
            <div class="hl-textarea-wrap position-relative w-100">
                <div class="hl-backdrop position-absolute top-0 bottom-0 start-0 end-0 overflow-hidden rounded-1 pe-none" aria-hidden="true"><div class="hl-highlights"></div></div>
                <textarea id="dropzone-uploader" name="input-text" class="form-control border-0 shadow-none px-1 w-100 hl-textarea position-relative bg-transparent" rows="3" spellcheck="false" placeholder="{{ __('Write a new post, drag and drop files to add attachments.') }}">{{ isset($post) ? $post->text : '' }}</textarea>
                <span class="invalid-feedback px-1" role="alert"><strong class="post-invalid-feedback">{{ __('text_min_if_no_media', ['min' => (int)getSetting('feed.min_post_description')]) }}</strong></span>
            </div>
        </div>
        @if($youtubeEmbedsEnabled)
            <div class="post-composer-youtube-preview border rounded p-3 mt-2" role="status" aria-live="polite" hidden>
                <div class="d-flex align-items-center gap-3">
                    <ion-icon name="logo-youtube" class="fs-3 flex-shrink-0" aria-hidden="true"></ion-icon>
                    <div>
                        <div class="post-composer-youtube-title fw-semibold">{{ __('YouTube video') }}</div>
                        <div class="small text-body-secondary">{{ __('Added to the post gallery.') }}</div>
                    </div>
                </div>
            </div>
        @endif
        <div class="post-composer-media px-1">
            <div class="post-composer-media-count small text-muted" role="status" aria-live="polite" hidden></div>
            <div class="dropzone-previews dropzone post-composer-grid" aria-label="{{ __('Attached media') }}"></div>
            <div class="post-media-order-status visually-hidden" role="status" aria-live="polite"></div>
            <div id="post-media-reorder-help" class="visually-hidden">{{ __('Use the arrow keys to move this attachment.') }}</div>
            <p class="post-composer-file-order small text-body-secondary mt-2 mb-0" hidden>{{ __('Files appear below the media gallery. Reordering keeps the order within each group.') }}</p>
        </div>
        @include('elements.post-create-actions')
    </div>
</div>
