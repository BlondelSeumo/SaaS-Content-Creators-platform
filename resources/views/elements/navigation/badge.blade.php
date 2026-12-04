@if($badge)
    <div class="menu-notification-badge {{ $badge['class'] }} {{ $badge['count'] > 0 ? '' : 'd-none' }}">
        {{ $badge['count'] }}
    </div>
@endif
