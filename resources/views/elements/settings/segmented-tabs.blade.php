{{--
    Segmented tabs (links). Each tab: url, label, active, optional icon and count.
    'tabsFill' gives every tab the same width. 'tabsTrackClasses' replaces the track's border and muted surface where the
    tabs sit on a coloured surface (the Wallet banner); see docs/settings-ui.md.
--}}
<nav class="settings-segmented nav {{ !empty($tabsFill) ? 'nav-justified' : '' }} flex-nowrap gap-1 p-1 mw-100 overflow-x-auto rounded-3 {{ $tabsTrackClasses ?? 'border bg-body-tertiary' }} {{ $tabsClasses ?? '' }}" aria-label="{{ $tabsLabel }}">
    @foreach($tabs as $tab)
        <a href="{{ $tab['url'] }}" class="settings-segmented-item nav-item d-inline-flex align-items-center justify-content-center gap-2 px-3 py-2 rounded-2 small fw-semibold text-nowrap text-decoration-none {{ $tab['active'] ? 'active' : '' }}" @if($tab['active']) aria-current="page" @endif>
            @if(!empty($tab['icon']))
                @include('elements.icon', ['icon' => $tab['icon'], 'variant' => 'small', 'centered' => false, 'classes' => ''])
            @endif
            {{ $tab['label'] }}
            @if(isset($tab['count']))
                <span class="badge rounded-pill px-2 py-1 {{ $tab['active'] ? 'bg-primary-subtle text-primary-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">{{ $tab['count'] }}</span>
            @endif
        </a>
    @endforeach
</nav>
