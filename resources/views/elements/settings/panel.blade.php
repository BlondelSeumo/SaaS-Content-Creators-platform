{{--
    Rounded, expandable settings panel; see docs/settings-ui.md.
    Pass 'panelOpen' => true when the panel needs attention (an error or a pending state).
    The body view receives the page's data plus 'panelBodyData'. Parameters are prefixed so
    partials inside the body (icons, pills, headings) never inherit them.
--}}
<div class="settings-panel p-3 border rounded-3 bg-body-tertiary {{ $panelClasses ?? 'mt-3' }}">
    <button
        type="button"
        class="settings-panel-header d-flex align-items-center justify-content-between gap-3 w-100 p-0 border-0 rounded-2 bg-transparent text-reset text-start"
        data-bs-toggle="collapse"
        data-bs-target="#{{ $panelId }}"
        aria-expanded="{{ !empty($panelOpen) ? 'true' : 'false' }}"
        aria-controls="{{ $panelId }}"
    >
        <span class="flex-grow-1 overflow-hidden">
            <span class="fw-bold d-block {{ $panelTitleClasses ?? '' }}">{{ $panelTitle }}</span>
            @if(!empty($panelDescription))
                <span class="text-muted small d-block {{ $panelDescriptionClasses ?? '' }}">{{ $panelDescription }}</span>
            @endif
        </span>
        <span class="settings-panel-caret d-inline-flex align-items-center flex-shrink-0 text-body-secondary" aria-hidden="true">
            @include('elements.icon', ['icon' => 'chevron-down-outline', 'variant' => '', 'centered' => false, 'classes' => ''])
        </span>
    </button>

    <div id="{{ $panelId }}" class="collapse {{ !empty($panelOpen) ? 'show' : '' }}">
        <div class="border-top mt-3 pt-3">
            @include($panelBody, $panelBodyData ?? [])
        </div>
    </div>
</div>
