@if($notification['url'])
    <a href="{{$notification['url']}}" title="{{$notification['date']}}" class="notification-link stretched-link text-dark-r text-decoration-none {{$classes}}">{{$notification['text']}}@if($notification['excerpt'])<span class="text-body-secondary">: {{$notification['excerpt']}}</span>@endif</a>
@else
    <span class="text-dark-r {{$classes}}" title="{{$notification['date']}}">{{$notification['text']}}@if($notification['excerpt'])<span class="text-body-secondary">: {{$notification['excerpt']}}</span>@endif</span>
@endif
