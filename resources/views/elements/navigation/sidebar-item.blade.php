<li class="nav-item">
    <a href="{{ $item['url'] }}"
       class="nav-link h-pill h-pill-primary {{ $item['active'] ? 'active' : '' }} d-flex justify-content-between"
       @if($item['new_tab']) target="_blank" @endif
       @if($item['rel']) rel="{{ $item['rel'] }}" @endif
       @if($item['active']) aria-current="page" @endif>
        <div class="d-flex justify-content-center align-items-center">
            <div class="icon-wrapper d-flex justify-content-center align-items-center position-relative">
                @include('elements.icon', ['icon' => $item['icon'], 'variant' => 'large'])
                @include('elements.navigation.badge', ['badge' => $item['badge']])
            </div>
            <span class="d-none d-md-block d-xl-block d-lg-block ms-2 text-truncate side-menu-label">{{ $item['label'] }}</span>
        </div>
    </a>
</li>
