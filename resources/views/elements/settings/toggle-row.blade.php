{{--
    Instant-save setting row inside a `list-group list-group-flush`: label and help on the left,
    switch on the right. Page scripts bind to the input id/classes; see docs/settings-ui.md.
--}}
<div @if(!empty($rowId)) id="{{ $rowId }}" @endif class="list-group-item bg-transparent px-0 py-3 d-flex align-items-start justify-content-between gap-3">
    <div class="flex-grow-1 text-break">
        <label class="d-block fw-semibold mb-0" for="{{ $id }}">{{ $label }}</label>
        @if(!empty($description))
            <div class="small text-muted">{{ $description }}</div>
        @endif
        @if(!empty($details))
            <ul class="small text-muted ps-3 mt-1 mb-0">
                @foreach($details as $detail)
                    <li>{{ $detail }}</li>
                @endforeach
            </ul>
        @endif
        @if(!empty($hint))
            <div class="small text-muted mt-1 d-none" id="{{ $hintId }}">{{ $hint }}</div>
        @endif
    </div>
    <div class="form-check form-switch m-0 flex-shrink-0">
        <input type="checkbox" role="switch" class="form-check-input {{ $inputClasses ?? '' }}" id="{{ $id }}" @if(!empty($name)) name="{{ $name }}" @endif @checked($checked ?? false) @disabled($disabled ?? false)>
    </div>
</div>
