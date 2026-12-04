@if($menu === \App\Services\Navigation\NavigationMenus::MOBILE_BAR)
    <div class="admin-menus-preview-bar">
        @foreach($items as $item)
            <span class="admin-menus-preview-button">
                <span class="admin-menus-icon" aria-hidden="true">@include('elements.icon', ['icon' => $item['icon'], 'variant' => '', 'centered' => false])</span>
                @if($showLabels)
                    <span class="admin-menus-preview-caption">{{ $item['label'] }}</span>
                @else
                    <span class="fi-sr-only">{{ $item['label'] }}</span>
                @endif
            </span>
        @endforeach
        <span class="admin-menus-preview-button">
            <span class="admin-menus-preview-avatar" aria-hidden="true"></span>
            @if($showLabels)
                <span class="admin-menus-preview-caption">{{ __('admin.menus.items.more') }}</span>
            @else
                <span class="fi-sr-only">{{ __('admin.menus.items.more') }}</span>
            @endif
        </span>
    </div>
@else
    <ul class="admin-menus-preview-list">
        @foreach($items as $item)
            @if($item['separator'])
                <li class="admin-menus-preview-divider" role="separator"></li>
            @else
                <li class="admin-menus-item">
                    <span class="admin-menus-icon" aria-hidden="true">@include('elements.icon', ['icon' => $item['icon'], 'variant' => '', 'centered' => false])</span>
                    <span>{{ $item['label'] }}</span>
                </li>
            @endif
        @endforeach
    </ul>
@endif
