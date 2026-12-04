{{-- One tile in a `settings-stats row g-0 row-cols-* border rounded-3` strip; see docs/settings-ui.md. --}}
<div class="settings-stat col d-flex flex-column gap-1 p-3" @if(!empty($statTitle)) title="{{ $statTitle }}" @endif>
    <div class="d-flex align-items-center gap-1 small text-body-secondary">@include('elements.icon', ['icon' => $statIcon, 'variant' => 'small', 'centered' => false, 'classes' => '']) {{ $statLabel }}</div>
    <div class="fs-5 fw-bold lh-sm text-body-emphasis text-break {{ $statValueClasses ?? '' }}">{{ $statValue }}</div>
</div>
