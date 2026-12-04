<div class="stream-chat-empty-state py-4 px-3 w-100 d-flex flex-column align-items-center justify-content-center text-center {{$classes ?? ''}}">
    <div class="stream-chat-empty-state-icon rounded-circle text-muted d-flex align-items-center justify-content-center mb-2" aria-hidden="true">
        <ion-icon name="{{$icon}}"></ion-icon>
    </div>
    <div class="stream-chat-empty-state-title fw-bold mb-1">{{$title}}</div>
    <div class="stream-chat-empty-state-copy text-muted small">{{$copy}}</div>
</div>
