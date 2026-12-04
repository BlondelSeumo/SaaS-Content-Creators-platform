@foreach($items as $item)
    @if($item['type'] === 'separator')
        <div class="dropdown-divider" role="separator"></div>
    @else
        <a class="dropdown-item d-flex align-items-center"
           href="{{ $item['url'] }}"
           @if($item['new_tab']) target="_blank" @endif
           @if($item['rel']) rel="{{ $item['rel'] }}" @endif
           @if($item['active']) aria-current="page" @endif>
            <span class="side-menu-create-option-icon position-relative">
                @include('elements.icon', ['icon' => $item['icon'], 'variant' => 'medium', 'centered' => false])
                @include('elements.navigation.badge', ['badge' => $item['badge']])
            </span>
            <span class="side-menu-create-option-label">{{ $item['label'] }}</span>
        </a>
    @endif
@endforeach
