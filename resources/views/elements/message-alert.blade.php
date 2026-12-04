@if(session()->has('error') || session()->has('success') || session()->has('warning'))
    <div class="alert-box {{isset($classes) ? $classes : ''}}">
@endif
@if(session()->has('error'))
    <div class="error-message alert text-white border-0 alert-dismissible alert-danger mb-0">
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="{{__('Close')}}"></button>
        {{ session()->get("error") }}
    </div>
@endif

@if(session()->has('success'))
    <div class="alert text-white border-0 alert-dismissible alert-success mb-0">
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="{{__('Close')}}"></button>
        {{ session()->get("success") }}
    </div>
@endif

@if(session()->has('warning'))
    <div class="alert text-white border-0 alert-dismissible alert-warning mb-0">
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="{{__('Close')}}"></button>
        {{ session()->get("warning") }}
    </div>
@endif

@if(session()->has('error') || session()->has('success') || session()->has('warning'))
    </div>
@endif
