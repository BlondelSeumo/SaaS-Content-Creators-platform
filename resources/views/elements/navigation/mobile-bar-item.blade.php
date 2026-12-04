<a href="{{ $item['url'] }}"
   class="h-pill h-pill-primary nav-link d-flex justify-content-between px-3 {{ $item['active'] ? 'active' : '' }}"
   aria-label="{{ $item['label'] }}"
   @if($item['new_tab']) target="_blank" @endif
   @if($item['rel']) rel="{{ $item['rel'] }}" @endif
   @if($item['active']) aria-current="page" @endif>
    <div class="d-flex flex-column justify-content-center align-items-center">
        <div class="icon-wrapper d-flex justify-content-center align-items-center position-relative">
            @include('elements.icon', ['icon' => $item['icon'], 'variant' => 'large'])
            @include('elements.navigation.badge', ['badge' => $item['badge']])
        </div>
        @include('elements.navigation.mobile-bar-label', ['label' => $item['label']])
    </div>
</a>
