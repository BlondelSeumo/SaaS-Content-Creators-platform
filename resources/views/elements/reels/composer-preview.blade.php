<div class="reel-preview-wrapper rounded-4 overflow-hidden card border-0">
    <div class="card-body p-3 reel-preview-stage rounded-4">
        <div id="reel-preview" class="reel-canvas rounded-4 my-0 mx-auto overflow-hidden {{ isset($editor) ? '' : 'is-empty is-no-media' }}">
            <div class="reel-preview-top-controls d-flex gap-2 pe-none position-absolute" aria-hidden="true">
                <span class="reel-preview-control align-items-center rounded-circle text-white d-flex justify-content-center p-0">
                    <ion-icon name="pause-outline"></ion-icon>
                </span>
                <span class="reel-preview-control align-items-center rounded-circle text-white d-flex justify-content-center p-0">
                    <ion-icon name="volume-mute-outline"></ion-icon>
                </span>
            </div>

            <div class="pe-none z-2 reel-legibility--top top-0" aria-hidden="true"></div>
            <div class="pe-none z-2 reel-legibility--bottom bottom-0" aria-hidden="true"></div>

            <video id="reel-preview-video" class="{{ isset($editor) ? '' : 'd-none' }}" autoplay muted loop playsinline
                    @isset($editor) src="{{ $editor['video_url'] }}" poster="{{ $editor['cover']['url'] ?? $editor['video_thumbnail'] }}" @endisset></video>
            <img id="reel-preview-cover" class="d-none" alt="">

            <div class="reel-preview-actions d-flex flex-column gap-2 pe-none position-absolute" aria-hidden="true">
                <span class="reel-preview-action">
                    <ion-icon name="heart-outline"></ion-icon>
                    <small>0</small>
                </span>
                <span class="reel-preview-action">
                    <ion-icon name="chatbubble-outline"></ion-icon>
                    <small>0</small>
                </span>
                <span class="reel-preview-action">
                    <ion-icon name="bookmark-outline"></ion-icon>
                    <small>0</small>
                </span>
                <span class="reel-preview-action">
                    <ion-icon name="share-social-outline"></ion-icon>
                </span>
                <span class="reel-preview-action">
                    <ion-icon name="eye-outline"></ion-icon>
                    <small>0</small>
                </span>
            </div>

            <div class="reel-preview-overlay text-white pe-none position-absolute" aria-hidden="true">
                <div class="reel-preview-user-row align-items-center d-flex gap-2 mb-2">
                    <span class="reel-preview-avatar rounded-circle overflow-hidden">
                        <img alt="" src="{{ Auth::user()->avatar }}">
                    </span>
                    <span class="reel-preview-username fw-bolder">{{ '@'.Auth::user()->username }}</span>
                </div>
                <div class="reel-preview-caption lh-sm overflow-hidden {{ empty($editor['caption']) ? 'd-none' : '' }}">{{ $editor['caption'] ?? '' }}</div>
                <div class="reel-preview-sound mt-1 overflow-hidden text-nowrap {{ empty($editor['sound']['title']) ? 'd-none' : '' }}">
                    <ion-icon name="musical-notes-outline"></ion-icon>
                    <span>{{ $editor['sound']['title'] ?? '' }}@if(!empty($editor['sound']['artist'])) - {{ $editor['sound']['artist'] }}@endif</span>
                </div>
            </div>

            <div class="reel-preview-progress pe-none" aria-hidden="true">
                <span></span>
            </div>

            <div class="reel-preview-empty py-3 px-3 text-center top-50 z-1" aria-hidden="true">
                <div class="reel-preview-empty__title fs-6 fw-bolder mb-1">{{ __('Your reel preview') }}</div>
                <div class="reel-preview-empty__sub lh-sm">{{ __('Upload a vertical video to see it here.') }}</div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-transparent border-0 pt-0 text-center pt-1">
        <small class="text-muted">{{ __('Preview of how your reel will appear.') }}</small>
    </div>
</div>
