<div class="comments-empty-state py-4 px-3 d-flex flex-column align-items-center justify-content-center text-center {{$classes ?? ''}}">
    <div class="comments-empty-state-icon rounded-circle d-flex align-items-center justify-content-center mb-2" aria-hidden="true">
        <ion-icon name="chatbubble-outline"></ion-icon>
    </div>
    <div class="comments-empty-state-title fw-bold mb-1">{{ $title ?? __('No comments yet.') }}</div>
    @if(($copy ?? null) !== '')
        <div class="comments-empty-state-copy text-muted small">{{ $copy ?? __('Be the first to comment.') }}</div>
    @endif
</div>
