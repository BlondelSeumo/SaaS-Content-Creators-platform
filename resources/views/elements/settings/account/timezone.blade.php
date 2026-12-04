{{-- account.js saves the choice as soon as it changes; an empty value follows the site timezone. --}}
<select class="form-select" id="user_timezone" aria-label="{{ __('Timezone') }}">
    <option value="">{{ __('Site default (:timezone)', ['timezone' => str_replace('_', ' ', $siteTimezone)]) }}</option>
    @foreach($timezoneOptions as $region => $zones)
        <optgroup label="{{ $region }}">
            @foreach($zones as $identifier => $label)
                <option value="{{ $identifier }}" @selected($userTimezone === $identifier)>{{ $label }}</option>
            @endforeach
        </optgroup>
    @endforeach
</select>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
    <span class="small text-muted">{{ __('Post scheduling, message times and dates follow this timezone.') }}</span>
    {{-- A plain link: theme buttons are uppercase, which is too loud for a secondary action here. --}}
    <a href="#" role="button" class="small" id="user_timezone_detect">{{ __("Use this device's timezone") }}</a>
</div>
