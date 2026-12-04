{{-- Dropzone target shared by settings uploads; the page script attaches Dropzone to it. --}}
<div class="dropzone-previews dropzone settings-upload-dropzone w-100 p-3 border rounded bg-body-tertiary {{ $classes ?? '' }}" aria-describedby="{{ $helpId }}">
    <div class="dz-message my-0" data-dz-message>
        <button type="button" class="d-flex flex-column align-items-center justify-content-center gap-2 w-100 py-3 px-0 mb-0 border-0 bg-transparent text-reset fs-6">
            <span class="d-inline-flex" aria-hidden="true">
                @include('elements.icon', ['icon' => 'cloud-upload-outline', 'variant' => 'medium', 'classes' => 'text-muted'])
            </span>
            <span>{{ __('Drop files here or') }} <span class="text-primary text-decoration-underline">{{ __('Browse files') }}</span></span>
        </button>
    </div>
</div>
<small id="{{ $helpId }}" class="form-text text-muted d-block mt-2">{{ __('Allowed file types') }}: {{ str_replace(',', ', ', AttachmentHelper::filterExtensions('manualPayments')) }}. {{ __('Max size') }}: 4 {{ __('MB') }}.</small>
