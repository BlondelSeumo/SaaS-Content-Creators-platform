@foreach(\App\Services\Media\VaultAttachmentPresentation::cards($attachments, $payloads) as ['attachment' => $attachment, 'payload' => $payload, 'mediaLabel' => $mediaLabel, 'mediaIcon' => $mediaIcon, 'deleteReason' => $deleteReason])
    <article class="vault-card position-relative rounded-3 border" data-attachment-id="{{ $attachment->id }}" data-status="{{ $payload['transcoding_status'] }}" data-media-type="{{ $payload['type'] }}">
        @unless($picker)
            <div class="dropdown vault-card-menu position-absolute">
                <button type="button" class="ellipsis-dropdown-toggle vault-text-button vault-options-button p-0" data-bs-toggle="dropdown" aria-label="{{ __('Media options') }}" aria-haspopup="true" aria-expanded="false">
                    @include('elements.icon', ['icon' => 'ellipsis-horizontal', 'variant' => 'small'])
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <button type="button" class="dropdown-item vault-action" data-action="{{ $attachment->vault_archived_at ? 'restore' : 'archive' }}">{{ $attachment->vault_archived_at ? __('Restore') : __('Archive') }}</button>
                    <div class="dropdown-divider"></div>
                    <button type="button" class="dropdown-item vault-action {{ $deleteReason ? '' : 'text-danger' }}" data-action="delete" @if($deleteReason) disabled aria-disabled="true" aria-describedby="vault-delete-reason-{{ $attachment->id }}" @endif>{{ __('Delete permanently') }}</button>
                    @if($deleteReason)
                        <p class="vault-delete-hint m-0 small text-muted" id="vault-delete-reason-{{ $attachment->id }}">{{ $deleteReason }}</p>
                    @endif
                    @if($attachment->placements_count)
                        <button type="button" class="dropdown-item vault-usage small text-primary">{{ __('View uses') }}</button>
                    @endif
                </div>
            </div>
        @endunless
        <div class="vault-card-media position-relative overflow-hidden">
            <div class="vault-media-content position-absolute top-0 bottom-0 start-0 end-0">
                @if($payload['type'] === 'file')
                    @include('elements.attachments.file-card', ['file' => $payload])
                @elseif($payload['transcoding_status'] === 'completed' && $payload['path'])
                    @include('elements.feed.post-box-media-wrapper', ['attachment' => $attachment, 'isGallery' => false])
                @else
                    <div class="vault-media-placeholder d-flex flex-column align-items-center text-muted text-center p-3" role="status">
                        @include('elements.icon', ['icon' => $mediaIcon, 'variant' => 'large'])
                        <span class="small">{{ $payload['transcoding_message'] ?: __('Media unavailable') }}</span>
                    </div>
                @endif
            </div>
            <span class="vault-media-badge position-absolute d-inline-flex align-items-center gap-1 py-1 px-2 rounded-1 text-white lh-sm pe-none">
                @include('elements.icon', ['icon' => $mediaIcon, 'variant' => 'small'])
                <span>{{ $mediaLabel }}</span>
            </span>
        </div>
        <div class="vault-card-body">
            <div class="vault-card-meta d-flex align-items-center justify-content-between flex-wrap small text-muted">
                <time datetime="{{ $attachment->created_at?->toIso8601String() }}">{{ GenericHelper::userDate($attachment->created_at)?->format('M j, Y') }}</time>
                @if($picker)
                    <span>{{ __('Uses') }}: {{ $attachment->placements_count }}</span>
                @else
                    <button type="button" class="vault-text-button vault-usage" title="{{ __('View where this media is used') }}">{{ __('Uses') }}: {{ $attachment->placements_count }}</button>
                @endif
            </div>
            @if($picker)
                <button type="button" class="btn btn-sm btn-outline-primary w-100 mb-0 vault-select" @if($payload['transcoding_status'] !== 'completed') disabled @endif>{{ __('Select') }}</button>
            @elseif($payload['can_retry_transcoding'])
                <button type="button" class="btn btn-sm btn-outline-primary vault-retry mb-0">{{ __('Retry') }}</button>
            @endif
        </div>
    </article>
@endforeach
