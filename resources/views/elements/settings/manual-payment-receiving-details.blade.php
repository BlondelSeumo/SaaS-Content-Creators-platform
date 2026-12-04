{{-- Where to send a manual deposit: copyable details as aligned label | value rows, with images (QR codes) beside them
     on wider screens and below them on phones. deposit.js copies values from [data-manual-receiving-copy]. --}}
@if(count($details))
    <div class="d-flex flex-column flex-sm-row align-items-sm-start gap-3 border rounded-3 p-3 mb-3" data-manual-receiving-details>
        <ul class="list-group list-group-flush flex-grow-1 overflow-hidden">
            @foreach($details as $detail)
                @if($detail['type'] !== 'image')
                    <li class="list-group-item bg-transparent px-0 py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col-5 small text-body-secondary text-break">{{ $detail['label'] }}</div>
                            <div class="col fw-semibold text-break">{{ $detail['value'] }}</div>
                            <div class="col-auto">
                                <button type="button" class="btn btn-sm btn-outline-secondary border-0 p-1 lh-1 mb-0"
                                        data-manual-receiving-copy data-copy-value="{{ $detail['value'] }}"
                                        aria-label="{{ __('Copy to Clipboard') }}: {{ $detail['label'] }}" title="{{ __('Copy to Clipboard') }}">
                                    @include('elements.icon', ['icon' => 'copy-outline', 'variant' => 'small'])
                                </button>
                            </div>
                        </div>
                    </li>
                @endif
            @endforeach
        </ul>
        @foreach($details as $detail)
            @if($detail['type'] === 'image')
                <a href="{{ $detail['url'] }}" target="_blank" rel="noopener noreferrer" class="d-block flex-shrink-0 align-self-center" title="{{ $detail['label'] }}">
                    <img src="{{ $detail['url'] }}" width="140" loading="lazy" class="d-block img-fluid bg-white border rounded p-2" alt="{{ $detail['label'] }}">
                </a>
            @endif
        @endforeach
    </div>
@endif
