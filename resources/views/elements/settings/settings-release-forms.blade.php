<div class="settings-data-page settings-release-forms-page settings-ledger-page d-flex flex-column gap-4">
@if(getSetting('compliance.release_forms_custom_message_box'))
    @include('elements.settings.custom-info-box', [
        'message' => getSetting('compliance.release_forms_custom_message_box'),
        'classes' => 'mt-0 mb-0',
    ])
@endif

<div class="release-forms-history settings-ledger-section d-flex flex-column gap-3">
    <div class="settings-ledger-toolbar d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h6 class="m-0 fs-6 fw-semibold text-body-emphasis">{{__('Your release forms')}}</h6>
        <div class="d-flex align-items-center gap-3">
            @if(count($releaseFormRows ?? []))
                <span class="small text-body-secondary">{{trans_choice(':count form|:count forms', count($releaseFormRows), ['count' => count($releaseFormRows)])}}</span>
            @endif
            <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center mb-0" data-bs-toggle="modal" data-bs-target="#release-form-dialog">
                @include('elements.icon', ['icon' => 'add-outline', 'variant' => 'small', 'classes' => 'me-1']){{__('New release form')}}
            </button>
        </div>
    </div>

    @if(count($releaseFormRows ?? []))
        <div class="settings-ledger settings-release-forms-ledger border rounded-3 overflow-hidden">
            <div class="settings-ledger-head settings-release-forms-grid d-grid align-items-center gap-3 ps-2 ps-sm-3 pe-2 py-2 small fw-semibold text-body-tertiary bg-body-tertiary">
                <div>{{__('Form')}}</div>
                <div>{{__('Status')}}</div>
                <div class="d-none d-md-block">{{__('Submitted')}}</div>
                <div class="d-none d-md-block">{{__('Files')}}</div>
                <div></div>
            </div>

            @foreach($releaseFormRows as $releaseFormRow)
                <div class="settings-ledger-row settings-release-forms-grid d-grid align-items-center gap-3 ps-2 ps-sm-3 pe-2 py-3 border-top">
                    <div class="d-flex align-items-center gap-3">
                        <div class="d-inline-flex align-items-center justify-content-center flex-shrink-0 p-2 rounded-3 bg-secondary-subtle text-secondary-emphasis" aria-hidden="true">
                            @include('elements.icon',['icon'=>'document-text-outline','variant'=>'small','centered'=>false])
                        </div>
                        <div class="d-flex flex-column overflow-hidden small lh-sm">
                            <span class="fw-semibold text-body-emphasis text-truncate" title="{{ $releaseFormRow['title'] }}">{{ $releaseFormRow['title'] }}</span>
                            <div class="settings-ledger-meta small text-body-secondary text-truncate">
                                @if($releaseFormRow['notes'])
                                    <span class="settings-ledger-meta-part" title="{{ $releaseFormRow['notes'] }}">{{ $releaseFormRow['notes'] }}</span>
                                @endif
                                <span class="settings-ledger-meta-part d-md-none">{{ $releaseFormRow['submittedDate'] }}</span>
                                <span class="settings-ledger-meta-part d-md-none">{{ $releaseFormRow['filesLabel'] }}</span>
                            </div>
                            @if($releaseFormRow['rejectionReason'])
                                <div class="small text-danger-emphasis text-truncate" title="{{ $releaseFormRow['rejectionReason'] }}">
                                    {{__('Rejected reason')}}: {{ $releaseFormRow['rejectionReason'] }}
                                </div>
                            @endif
                        </div>
                    </div>

                    <div>
                        @include('elements.settings.status-pill', ['state' => $releaseFormRow['statusClass'], 'label' => $releaseFormRow['statusLabel']])
                    </div>

                    <div class="d-none d-md-block small text-body-secondary text-nowrap">{{ $releaseFormRow['submittedDate'] }}</div>

                    <div class="d-none d-md-block small text-body-secondary text-nowrap">{{ $releaseFormRow['filesLabel'] }}</div>

                    <div class="d-flex justify-content-end">
                        <div class="dropdown dropstart">
                            <a class="btn dropdown-toggle ellipsis-dropdown-toggle m-0" data-bs-toggle="dropdown" href="#" role="button" aria-label="{{__('Release form actions')}}" aria-haspopup="true" aria-expanded="false">
                                @include('elements.icon',['icon'=>'ellipsis-horizontal-outline','centered'=>false])
                            </a>
                            <div class="dropdown-menu">
                                @foreach($releaseFormRow['files'] as $file)
                                    <a href="{{ $file['url'] }}" target="_blank" rel="noopener" class="dropdown-item d-flex align-items-center">
                                        @include('elements.icon', ['icon' => 'document-text-outline', 'centered' => false, 'classes' => 'me-2'])
                                        {{ $file['label'] }}
                                    </a>
                                @endforeach
                                @if(count($releaseFormRow['files']))
                                    <div class="dropdown-divider"></div>
                                @endif
                                <button type="button" class="dropdown-item d-flex align-items-center text-danger" data-bs-toggle="modal" data-bs-target="#release-form-delete-dialog-{{ $releaseFormRow['id'] }}">
                                    @include('elements.icon', ['icon' => 'trash-outline', 'centered' => false, 'classes' => 'me-2'])
                                    {{__('Delete')}}
                                </button>
                            </div>
                        </div>

                        <form id="release-form-delete-form-{{ $releaseFormRow['id'] }}" action="{{ $releaseFormRow['deleteUrl'] }}" method="POST" class="d-none">
                            @csrf
                            @method('DELETE')
                        </form>
                    </div>
                </div>
            @endforeach
        </div>

        @foreach($releaseFormRows as $releaseFormRow)
            @include('elements.standard-dialog', [
                'dialogName' => 'release-form-delete-dialog-'.$releaseFormRow['id'],
                'title' => __('Delete release form'),
                'content' => __('Are you sure you want to delete this release form?'),
                'actionLabel' => __('Delete'),
                'actionFunction' => "document.getElementById('release-form-delete-form-".$releaseFormRow['id']."').submit();",
            ])
        @endforeach
    @else
        @include('elements.empty-state', [
            'icon' => 'document-text-outline',
            'title' => __('No release forms yet'),
            'copy' => __('Uploaded release forms and their review status will appear here.'),
        ])
    @endif
</div>
</div>

{{-- Uploads and typed values stay when the dialog closes; it reopens after a rejected submit. --}}
<div class="modal fade settings-form-dialog" tabindex="-1" id="release-form-dialog" aria-labelledby="release-form-dialog-title" data-open-on-load="{{ $errors->hasAny(['title', 'notes', 'files']) ? '1' : '0' }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="release-form-dialog-title">{{__('New release form')}}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{__('Close')}}"></button>
            </div>
            <div class="modal-body">
                <form id="release-form-form" class="release-forms-form verify-form" action="{{route('my.settings.release-forms.save')}}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="release-form-title">{{__('Title')}}</label>
                        <input id="release-form-title" name="title" type="text" class="form-control @error('title') is-invalid @enderror" value="{{old('title')}}" placeholder="{{__('Example: Partner release form')}}">
                        @error('title')
                            <span class="invalid-feedback" role="alert"><strong>{{$message}}</strong></span>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="release-form-notes">{{__('Notes')}}</label>
                        <textarea id="release-form-notes" name="notes" class="form-control @error('notes') is-invalid @enderror" rows="3" placeholder="{{__('Optional notes for admins')}}">{{old('notes')}}</textarea>
                        @error('notes')
                            <span class="invalid-feedback" role="alert"><strong>{{$message}}</strong></span>
                        @enderror
                    </div>

                    <div>
                        <label>{{__('Files')}}</label>
                        @include('elements.settings.upload-dropzone', ['helpId' => 'release-form-file-help', 'classes' => $errors->has('files') ? 'border-danger' : ''])
                        @error('files')
                            <span class="invalid-feedback d-block" role="alert"><strong>{{ $message }}</strong></span>
                        @enderror
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary mb-0" data-bs-dismiss="modal">{{__('Cancel')}}</button>
                <button type="submit" class="btn btn-primary mb-0" form="release-form-form">{{__('Submit for review')}}</button>
            </div>
        </div>
    </div>
</div>

@include('elements.uploaded-file-preview-template')
