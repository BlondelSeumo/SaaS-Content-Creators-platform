@if(!Auth::user()->email_verified_at) @include('elements.resend-verification-email-box') @endif

<form method="POST" action="{{route('my.settings.account.save')}}">
    @csrf

    <div class="mb-3">
        <label for="current_password">{{__('Current password')}}</label>
        @include('elements.password-field', [
            'id' => 'current_password',
            'name' => 'password',
            'errorName' => 'password',
            'autocomplete' => 'current-password',
        ])
        @if($errors->has('password'))
            <span class="invalid-feedback d-block" role="alert">
                <strong>{{$errors->first('password')}}</strong>
            </span>
        @endif
    </div>

    <div class="mb-3">
        <label for="new_password">{{__('New password')}}</label>
        @include('elements.password-field', [
            'id' => 'new_password',
            'name' => 'new_password',
            'errorName' => 'new_password',
            'autocomplete' => 'new-password',
        ])
        @if($errors->has('new_password'))
            <span class="invalid-feedback d-block" role="alert">
                <strong>{{$errors->first('new_password')}}</strong>
            </span>
        @endif
    </div>

    <div class="mb-3">
        <label for="confirm_password">{{__('Confirm password')}}</label>
        @include('elements.password-field', [
            'id' => 'confirm_password',
            'name' => 'confirm_password',
            'errorName' => 'confirm_password',
            'autocomplete' => 'new-password',
        ])
        @if($errors->has('confirm_password'))
            <span class="invalid-feedback d-block" role="alert">
                <strong>{{$errors->first('confirm_password')}}</strong>
            </span>
        @endif
    </div>
    <div class="d-grid">
        <button class="btn btn-primary mb-0" type="submit">{{__('Save')}}</button>
    </div>
</form>

@include('elements.settings.panel', [
    'panelId' => 'account-timezone-options',
    'panelTitle' => __('Timezone'),
    'panelDescription' => __('Choose the timezone your dates and times are shown in.'),
    'panelBody' => 'elements.settings.account.timezone',
    'panelClasses' => 'mt-4',
])

@if($emailChangeEnabled ?? false)
    @include('elements.settings.panel', [
        'panelId' => 'account-email-change-options',
        'panelTitle' => __('Change email'),
        'panelDescription' => __('View your current email or request a verified change.'),
        'panelOpen' => ($pendingEmailChange ?? null) || $errors->hasAny(['new_email', 'email_change_password', 'email_change']),
        'panelBody' => 'elements.settings.account.email-change',
        'panelClasses' => 'mt-3',
    ])
@endif

@if($accountDeletionEnabled ?? false)
    @include('elements.settings.panel', [
        'panelId' => 'account-delete-options',
        'panelTitle' => __('Danger zone'),
        'panelTitleClasses' => 'text-danger',
        'panelDescription' => __('Request permanent account deletion. Approval may be required.'),
        'panelOpen' => ($accountDeletionRequest ?? null) || $errors->hasAny(['delete_request', 'reason', 'delete_password', 'delete_confirmation']),
        'panelBody' => 'elements.settings.account.deletion',
        'panelClasses' => 'mt-3',
    ])
@endif
