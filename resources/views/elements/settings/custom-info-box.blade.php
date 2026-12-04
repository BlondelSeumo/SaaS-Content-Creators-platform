{{-- An admin-written notice on a settings page (Withdraw, Release forms): a quiet note on a neutral box, not an alert.
     GenericHelper::getCustomInfoMessage keeps the admin's rich text and returns '' for a blank message. The icon is
     vertically centred on the text's first line (align-middle on a shared baseline), whatever the font. --}}
@if(GenericHelper::getCustomInfoMessage($message ?? null) !== '')
    <div class="custom-info-alert d-flex align-items-baseline gap-2 border rounded-3 bg-body-tertiary p-3 {{ $classes ?? 'mt-3' }}" role="note">
        <span class="text-body-secondary flex-shrink-0" aria-hidden="true">
            @include('elements.icon', ['icon' => 'information-circle-outline', 'variant' => 'medium', 'centered' => false, 'classes' => 'align-middle'])
        </span>
        <div class="flex-grow-1 text-break">{!! GenericHelper::getCustomInfoMessage($message) !!}</div>
    </div>
@endif
