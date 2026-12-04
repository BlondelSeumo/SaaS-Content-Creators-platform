<div class="notification-box position-relative d-flex align-items-center gap-3 px-3 px-md-4 py-3 {{$notification['unread'] ? 'unread' : ''}}">
    @if($notification['avatar'])
        <a href="{{$notification['profileUrl']}}" class="notification-avatar position-relative z-2 flex-shrink-0">
            <img class="rounded-circle object-fit-cover" src="{{$notification['avatar']}}" alt="{{$notification['name']}}" width="48" height="48">
            <span class="notification-type-icon position-absolute bottom-0 end-0 d-flex align-items-center justify-content-center rounded-circle bg-primary text-white">
                @include('elements.icon',['icon'=>$notification['icon'],'centered'=>false])
            </span>
        </a>
    @else
        <span class="notification-avatar notification-avatar-system flex-shrink-0 d-flex align-items-center justify-content-center rounded-circle bg-body-tertiary text-body-secondary">
            @include('elements.icon',['icon'=>$notification['icon'],'centered'=>false,'variant'=>'medium'])
        </span>
    @endif
    <div class="flex-grow-1 overflow-hidden">
        <div class="d-flex justify-content-between align-items-baseline gap-3">
            @if($notification['name'])
                <span class="fw-bold text-dark-r text-truncate">{{$notification['name']}}</span>
            @else
                @include('elements.notifications.notification-text', ['classes' => 'text-break'])
            @endif
            <span class="d-flex align-items-center gap-2 flex-shrink-0 small text-muted">
                @if($notification['unread'])
                    <span class="rounded-circle bg-primary p-1" title="{{__('Unread')}}"></span>
                @endif
                <span class="align-self-baseline">{{$notification['time']}}</span>
                @if($notification['url'])
                    @include('elements.icon',['icon'=>'chevron-forward-outline','centered'=>false])
                @endif
            </span>
        </div>
        @if($notification['name'])
            @include('elements.notifications.notification-text', ['classes' => 'd-block text-truncate'])
        @endif
    </div>
</div>
