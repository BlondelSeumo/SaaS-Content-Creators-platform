{{-- Body of the Account "Change email" panel. --}}
@if($errors->has('email_change'))
    <span class="invalid-feedback d-block mb-3" role="alert"><strong>{{$errors->first('email_change')}}</strong></span>
@endif

<div class="mb-3">
    <label for="account_email">{{__('Account email')}}</label>
    <input class="form-control" id="account_email" value="{{Auth::user()->email}}" readonly>
    <small class="form-text text-muted">{{__('Use an email address you can access. Changes require verification.')}}</small>
</div>

@if($pendingEmailChange ?? null)
    <ul class="onboarding-list list-group list-group-flush">
        <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3" role="status">
            <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 text-body-tertiary" aria-hidden="true">
                @include('elements.icon', ['icon' => 'mail-unread-outline', 'variant' => 'mediumish'])
            </div>
            <div class="flex-grow-1 text-break">
                <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                    <h4 class="fs-6 lh-base mb-0">{{__('Email change pending')}}</h4>
                    @include('elements.settings.status-pill', ['state' => 'info', 'label' => __('Pending')])
                </div>
                <p class="small text-muted mb-0 mt-1">{{__('Verify :email to finish updating your account email.', ['email' => $pendingEmailChange->new_email])}}</p>
                @if($pendingEmailChange->expires_at)
                    <p class="small text-muted mb-0">{{__('Link expires: :date.', ['date' => GenericHelper::userDate($pendingEmailChange->expires_at)->toDayDateTimeString()])}}</p>
                @endif
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <form method="POST" action="{{route('my.settings.account.email.resend')}}" class="mb-0">
                        @csrf
                        <button class="btn btn-outline-primary btn-sm mb-0" type="submit">{{__('Resend email')}}</button>
                    </form>
                    <form method="POST" action="{{route('my.settings.account.email.cancel')}}" class="mb-0">
                        @csrf
                        <button class="btn btn-outline-secondary btn-sm mb-0" type="submit">{{__('Cancel change')}}</button>
                    </form>
                </div>
            </div>
        </li>
    </ul>
@else
    <form method="POST" action="{{route('my.settings.account.email.store')}}" class="mb-0">
        @csrf
        <div class="mb-3">
            <label for="new_email">{{__('New email')}}</label>
            <input type="email" class="form-control {{$errors->has('new_email') ? 'is-invalid' : ''}}" id="new_email" name="new_email" value="{{old('new_email')}}" autocomplete="email">
            @if($errors->has('new_email'))
                <span class="invalid-feedback d-block" role="alert"><strong>{{$errors->first('new_email')}}</strong></span>
            @endif
        </div>
        <div class="mb-3">
            <label for="email_change_password">{{__('Current password')}}</label>
            @include('elements.password-field', [
                'id' => 'email_change_password',
                'name' => 'email_change_password',
                'errorName' => 'email_change_password',
                'autocomplete' => 'current-password',
            ])
            @if($errors->has('email_change_password'))
                <span class="invalid-feedback d-block" role="alert"><strong>{{$errors->first('email_change_password')}}</strong></span>
            @endif
        </div>
        <div class="d-grid">
            <button class="btn btn-primary mb-0" type="submit">{{__('Send verification email')}}</button>
        </div>
    </form>
@endif
