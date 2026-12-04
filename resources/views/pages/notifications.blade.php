@extends('layouts.user-no-nav')

@section('page_title', __('Notifications'))

@section('styles')
    {!!
        Minify::stylesheet([
            '/css/pages/notifications.css'
         ])->withFullUrl()
    !!}
@stop

@section('scripts')
    {!!
        Minify::javascript([
            '/js/pages/notifications.js'
         ])->withFullUrl()
    !!}
@stop

@section('content')
    <div class="d-flex flex-wrap">
        <div class="col-12 pe-0 min-vh-100 pt-4 border-end px-0">
            <div class="px-3 pb-4 border-bottom d-flex align-items-center justify-content-between">
                <h5 class="text-truncate fw-bold text-dark-r mb-0">{{__('Notifications')}}</h5>
                @if($notificationsCountOverride->total > 0)
                    <form method="POST" action="{{route('my.notifications.read')}}" class="d-flex align-items-center gap-3 small flex-shrink-0">
                        @csrf
                        <span class="text-body-secondary">{{__(':count new', ['count' => $notificationsCountOverride->total])}}</span>
                        @if($hasUnreadElsewhere)
                            <button type="submit" class="border-0 bg-transparent p-0 text-primary">{{__('Mark all as read')}}</button>
                        @endif
                    </form>
                @endif
            </div>
            <div class="mt-3 inline-border-tabs">
                @include('elements.notifications.notifications-menu')
            </div>
            @include('elements.notifications.notifications-wrapper', ['notifications' => $notifications])
        </div>
    </div>
@stop
