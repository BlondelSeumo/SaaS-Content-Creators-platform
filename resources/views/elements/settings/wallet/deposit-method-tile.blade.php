{{-- One Deposit payment method tile: the logo on a white plate (or a manual method's icon), name and type, and a check
     mark when it is chosen. The short note is the tile's tooltip. The radio is a .btn-check, so the label is the control. --}}
<div class="{{ $method['column'] }}">
    <input type="radio" id="{{ $method['id'] }}" name="payment-radio-option" class="btn-check"
           value="{{ $method['value'] }}" data-method-name="{{ $method['name'] }}"
           @checked($method['id'] === $selectedDepositMethodId)
           @if(array_key_exists('manual_method_id', $method)) data-manual-method-id="{{ $method['manual_method_id'] }}" @endif>
    <label class="deposit-method d-flex align-items-center gap-3 w-100 h-100 mb-0 p-3 border rounded-3" for="{{ $method['id'] }}" title="{{ $method['note'] }}">
        <span @class(['deposit-method-logo d-inline-flex align-items-center justify-content-center flex-shrink-0 rounded-2', 'p-2 border bg-white' => $method['logo'], 'bg-body-tertiary text-body-secondary' => !$method['logo']]) aria-hidden="true">
            @if($method['logo'])
                <img class="mw-100 mh-100" src="{{ $method['logo'] }}" alt="">
            @else
                @include('elements.icon', ['icon' => $method['icon'], 'variant' => 'medium'])
            @endif
        </span>
        <span class="d-flex flex-column flex-grow-1 overflow-hidden">
            <span class="fw-semibold lh-sm text-body-emphasis text-truncate">{{ $method['name'] }}</span>
            <span class="small text-body-secondary text-truncate">{{ $method['type'] }}</span>
        </span>
        <span class="deposit-method-mark d-inline-flex align-items-center justify-content-center flex-shrink-0 rounded-circle border" aria-hidden="true">
            @include('elements.icon', ['icon' => 'checkmark', 'variant' => 'xsmall'])
        </span>
    </label>
</div>
