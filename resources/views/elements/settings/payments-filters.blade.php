@php
    $filterFields = [
        'status' => ['label' => __('Status'), 'default' => __('Any status'), 'options' => $paymentStatusOptions, 'value' => $paymentFilters['status']],
        'transactionType' => ['label' => __('Type'), 'default' => __('Any type'), 'options' => $paymentTypeOptions, 'value' => $paymentFilters['type']],
        'direction' => ['label' => __('Direction'), 'default' => __('All directions'), 'options' => $paymentDirectionOptions, 'value' => $paymentFilters['direction']],
        'sort' => ['label' => __('Sort by'), 'default' => null, 'options' => $paymentSortOptions, 'value' => $paymentFilters['sort']],
    ];
@endphp
<div class="dropdown app-filter-dropdown flex-shrink-0 m-0" id="payments-filter-menu">
    <button type="button" id="payments-filter-toggle" class="app-filter-toggle position-relative flex-shrink-0 ms-auto p-0 border-0 h-pill h-pill-primary rounded-circle {{ $hasActivePaymentFilters ? 'active' : '' }}"
            data-bs-toggle="dropdown"
            data-bs-boundary="viewport"
            data-bs-offset="0,8"
            aria-controls="payments-filters" aria-expanded="false" aria-label="{{ __('Filters').($activePaymentFilterCount ? ' ('.$activePaymentFilterCount.')' : '') }}" title="{{ __('Filters') }}">
        @include('elements.icon', ['icon' => 'options-outline', 'variant' => 'medium'])
        @if($activePaymentFilterCount)
            <span class="app-filter-count position-absolute rounded-pill text-white fw-bolder lh-1" aria-hidden="true">{{ $activePaymentFilterCount }}</span>
        @endif
    </button>
    <div class="dropdown-menu dropdown-menu-end app-filter-panel" id="payments-filters" aria-labelledby="payments-filter-toggle">
        <form class="d-flex flex-column gap-3" method="GET" action="{{ route('my.settings', ['type' => 'payments']) }}">
            @foreach($filterFields as $name => $field)
                <div>
                    <label class="form-label small mb-1" for="payments-filter-{{ $name }}">{{ $field['label'] }}</label>
                    <select id="payments-filter-{{ $name }}" class="form-select form-select-sm" name="{{ $name }}">
                        @if($field['default'] !== null)
                            <option value="all" {{ $field['value'] === 'all' ? 'selected' : '' }}>{{ $field['default'] }}</option>
                        @endif
                        @foreach($field['options'] as $value => $label)
                            <option value="{{ $value }}" {{ $field['value'] === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <div class="d-flex justify-content-end flex-wrap gap-2">
                @if($hasActivePaymentFilters)
                    <a class="btn btn-sm btn-outline-secondary mb-0 shadow-none" href="{{ route('my.settings', ['type' => 'payments']) }}">{{ __('Reset') }}</a>
                @endif
                <button class="btn btn-sm btn-primary mb-0 shadow-none" type="submit">{{ __('Apply filters') }}</button>
            </div>
        </form>
    </div>
</div>
