{{-- One status style for every settings state: success, info, warning, danger or secondary (Bootstrap subtle colours). --}}
<span class="settings-status-pill badge rounded-pill bg-{{ $state }}-subtle text-{{ $state }}-emphasis d-inline-flex align-items-center gap-1 px-2 py-1 {{ $classes ?? '' }}">{{ $label }}</span>
