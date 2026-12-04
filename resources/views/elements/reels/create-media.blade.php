<div class="d-flex align-items-center justify-content-between mb-1">
    <label class="mb-0">{{ __('Reel media') }}</label>
    @if(isset($editor) ? $editor['can_upload'] : GenericHelper::canPublishContent())
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2">
            @include('elements.vault.button', ['vaultTextOnly' => true, 'vaultButtonLabel' => 'Use vault'])
            @include('elements.ai-media.button', ['aiMediaArea' => 'reel', 'aiMediaTextOnly' => true])
        </div>
    @endif
</div>
<div class="dropzone-previews dropzone w-100 ppl-0 pe-0 pt-1 pb-1 border rounded reel-upload-zone file-upload-button {{(!isset($editor) && !GenericHelper::canPublishContent()) ? 'is-disabled disabled' : ''}}">
    @if((!isset($editor) && !GenericHelper::canPublishContent()))
        <div class="upload-zone-disabled-message">{{ __('Drop files here to upload') }}</div>
    @endif
</div>
<p class="mb-0 mt-2">
    <small class="form-text text-muted">
        {{ __('Upload one video and an optional cover image.') }}
    </small>
</p>
<div id="reel-orientation-warning" class="reel-orientation-warning d-none mt-2">
    <div class="reel-orientation-warning-icon align-items-center rounded-2 d-flex justify-content-center">
        <ion-icon name="phone-portrait-outline"></ion-icon>
    </div>
    <div>
        <div class="fw-bold">{{ __('Vertical videos work best for Reels.') }}</div>
        <div class="small">{{ __('Landscape or square videos may be cropped in Explore and fullscreen playback.') }}</div>
    </div>
</div>

