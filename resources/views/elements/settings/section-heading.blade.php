{{-- Settings section title with an optional muted description; see docs/settings-ui.md. --}}
<div class="{{ $classes ?? 'mb-3' }}">
    <h3 @if(!empty($id)) id="{{ $id }}" @endif class="fs-6 fw-bold mb-{{ empty($description) ? '0' : '1' }}">{{ $title }}</h3>
    @if(!empty($description))
        <p class="small text-muted mb-0">{{ $description }}</p>
    @endif
</div>
