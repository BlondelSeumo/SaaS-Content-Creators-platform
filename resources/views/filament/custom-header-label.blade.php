<div class="version-badge-wrapper">
    <a class="version-badge {{ $licensed ? '' : 'version-badge-unlicensed' }}" @if($url) href="{{ $url }}" @endif aria-describedby="version-badge-tooltip">
        v{{ $version }}
        <span class="version-tooltip" id="version-badge-tooltip" role="tooltip">
            <span class="version-tooltip-title">{{ str_rot13($label) }} {{ $license }}</span>
            <span class="version-tooltip-row">
                <span>{{ __('Version') }}</span>
                <span>v{{ $version }}</span>
            </span>
            @if($support)
                <span class="version-tooltip-row">
                    <span>{{ __('Support') }}</span>
                    <span class="{{ $supportExpired ? 'version-tooltip-alert' : '' }}">{{ $support }}</span>
                </span>
            @endif
            @if($url)
                <span class="version-tooltip-hint">{{ $licensed ? __('Click to view license details') : __('Click to activate your license') }}</span>
            @endif
        </span>
    </a>
</div>
