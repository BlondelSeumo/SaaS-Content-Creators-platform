{{-- One request field of a manual deposit method; manual-deposit-method passes fieldId, fieldType and receiptRequired. --}}
<div class="mb-3">
    <div class="d-flex flex-wrap align-items-baseline justify-content-between column-gap-3">
        <label for="{{ $fieldId }}">{{ $field['label'] }}@if(!empty($field['required']) || ($fieldType === 'file' && !empty($receiptRequired))) <span aria-hidden="true">*</span>@endif</label>
        @if($fieldType === 'file')
            <span class="small text-body-secondary" id="{{ $fieldId }}-size">{{ GenericHelper::getManualUploadLimits($field) }}</span>
        @endif
    </div>
    @if($fieldType === 'file')
        {{-- The upload limits sit on the label row, so the help text under the picker stays one line. --}}
        @include('elements.settings.manual-payment-upload', [
            'uploadForm' => 'wallet-deposit', 'uploadDisabled' => true, 'uploadLimitsInLabel' => true,
            'uploadHelp' => $field['help_text'] ?? '', 'uploadRequired' => !empty($field['required']) || !empty($receiptRequired),
        ])
    @elseif($fieldType === 'textarea')
        <textarea id="{{ $fieldId }}" name="submitted_fields[{{ $field['key'] }}]" form="wallet-deposit"
                  class="form-control manual-request-field" rows="3" maxlength="{{ $field['max_length'] ?? 2000 }}" disabled
                  @if(!empty($field['required'])) required @endif>{{ old('submitted_fields.'.$field['key']) }}</textarea>
    @elseif($fieldType === 'select')
        <select id="{{ $fieldId }}" name="submitted_fields[{{ $field['key'] }}]" form="wallet-deposit"
                class="form-select manual-request-field" disabled @if(!empty($field['required'])) required @endif>
            <option value="">{{ __('Select an option') }}</option>
            @foreach($field['options'] ?? [] as $option)
                <option value="{{ $option['value'] }}" @selected(old('submitted_fields.'.$field['key']) == $option['value'])>{{ $option['label'] }}</option>
            @endforeach
        </select>
    @else
        <input id="{{ $fieldId }}" name="submitted_fields[{{ $field['key'] }}]" form="wallet-deposit"
               type="{{ $fieldType === 'email' ? 'email' : ($fieldType === 'phone' ? 'tel' : 'text') }}"
               class="form-control manual-request-field" maxlength="{{ $field['max_length'] ?? 255 }}" disabled
               value="{{ old('submitted_fields.'.$field['key']) }}" @if(!empty($field['required'])) required @endif>
    @endif
    @if(!empty($field['help_text']) && $fieldType !== 'file')<small class="form-text text-muted">{{ $field['help_text'] }}</small>@endif
    <span class="invalid-feedback">{{ __('Please enter a valid value.') }}</span>
</div>
