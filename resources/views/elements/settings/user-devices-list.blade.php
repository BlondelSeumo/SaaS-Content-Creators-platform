{{-- 2FA devices of one type (verified/unverified); privacy.js confirms and removes a device. --}}
<div class="list-group list-group-flush">
    @foreach($devices as $device)
        @if(($type == 'verified' && $device->verified_at) || ($type == 'unverified' && !$device->verified_at))
            <div class="list-group-item bg-transparent px-0 py-2 d-flex align-items-center gap-3">
                <span class="text-muted flex-shrink-0" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ __($device->device_type) }}">
                    @include('elements.icon', ['icon' => ['Mobile' => 'phone-portrait-outline', 'Tablet' => 'tablet-portrait-outline'][$device->device_type] ?? 'desktop-outline', 'variant' => 'medium', 'centered' => true, 'classes' => ''])
                </span>
                <div class="flex-grow-1 text-break">
                    <div class="fw-semibold">{{ $device->browser }} {{ __('on') }} {{ $device->platform }}</div>
                    <div class="small text-muted">{{ __('Created at') }}: {{ $device->created_at }}</div>
                </div>
                {{-- The plain close button of other removable settings rows (social links, receipts), not a raised .btn. --}}
                <button type="button" class="btn-close flex-shrink-0" data-device-signature="{{ $device->signature }}" aria-label="{{ __('Delete device') }}" title="{{ __('Delete device') }}"></button>
            </div>
        @endif
    @endforeach
</div>
