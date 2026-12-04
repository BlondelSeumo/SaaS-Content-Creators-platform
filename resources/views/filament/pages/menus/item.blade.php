<span @class(['admin-menus-item', 'admin-menus-item-off' => $isOff ?? false])>
    @if($item['icon'])
        <span class="admin-menus-icon" aria-hidden="true">@include('elements.icon', ['icon' => $item['icon'], 'variant' => '', 'centered' => false])</span>
    @else
        <span class="admin-menus-separator" aria-hidden="true"></span>
    @endif
    <span>{{ $item['label'] }}</span>
    @if($item['tag'])
        <x-filament::badge color="gray" size="sm">{{ $item['tag'] }}</x-filament::badge>
    @endif
</span>
