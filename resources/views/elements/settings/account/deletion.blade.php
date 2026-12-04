{{-- Body of the Account "Danger zone" panel. --}}
@if($errors->has('delete_request'))
    <span class="invalid-feedback d-block mb-3" role="alert"><strong>{{$errors->first('delete_request')}}</strong></span>
@endif

@if($accountDeletionRequest ?? null)
    <ul class="onboarding-list list-group list-group-flush">
        <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3" role="status">
            <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 text-body-tertiary" aria-hidden="true">
                @include('elements.icon', ['icon' => 'trash-outline', 'variant' => 'mediumish'])
            </div>
            <div class="flex-grow-1 text-break">
                <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                    <h4 class="fs-6 lh-base mb-0">{{$accountDeletionNoticeTitle}}</h4>
                    @include('elements.settings.status-pill', ['state' => $accountDeletionStatusState, 'label' => $accountDeletionStatusLabel])
                </div>
                <p class="small text-muted mb-0 mt-1">{{$accountDeletionNoticeText}}</p>
                @if($accountDeletionRequest->eligible_for_deletion_at)
                    <p class="small text-muted mb-0">{{__('Earliest deletion date: :date.', ['date' => GenericHelper::userDate($accountDeletionRequest->eligible_for_deletion_at)->toDayDateTimeString()])}}</p>
                @endif
                @if($accountDeletionUsersMayCancel ?? false)
                    <form method="POST" action="{{route('my.settings.account.delete-request.cancel')}}" class="mt-3 mb-0">
                        @csrf
                        <button class="btn btn-outline-secondary btn-sm mb-0" type="submit">{{__('Cancel deletion request')}}</button>
                    </form>
                @endif
            </div>
        </li>
    </ul>
@elseif(!empty($accountDeletionBlockingReasons))
    <ul class="onboarding-list list-group list-group-flush">
        <li class="onboarding-row list-group-item bg-transparent px-0 py-3 d-flex align-items-start gap-3" role="status">
            <div class="onboarding-row-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 text-warning" aria-hidden="true">
                @include('elements.icon', ['icon' => 'alert-circle-outline', 'variant' => 'mediumish'])
            </div>
            <div class="flex-grow-1 text-break">
                <div class="d-flex align-items-center justify-content-between flex-wrap column-gap-3 row-gap-1">
                    <h4 class="fs-6 lh-base mb-0">{{__('Before deletion can continue')}}</h4>
                    @include('elements.settings.status-pill', ['state' => 'warning', 'label' => __('Needs attention')])
                </div>
                <p class="small text-muted mb-0 mt-1">{{__('Please resolve these account items first.')}}</p>
                <ul class="text-muted small ps-3 mb-0 mt-2">
                    @foreach($accountDeletionBlockingReasons as $blockingReason)
                        <li>{{$blockingReason}}</li>
                    @endforeach
                </ul>
            </div>
        </li>
    </ul>
@else
    <form method="POST" action="{{route('my.settings.account.delete-request')}}" class="mb-0">
        @csrf
        @if($accountDeletionRequiresAdminReview)
            <p class="small text-muted d-flex align-items-start gap-2">
                @include('elements.icon', ['icon' => 'shield-checkmark-outline', 'centered' => false])
                <span><strong>{{__('Admin review required')}}.</strong> {{$accountDeletionReviewText}}</span>
            </p>
        @endif
        <div class="mb-3">
            <label for="delete_reason">{{__('Reason')}}</label>
            <textarea id="delete_reason" name="reason" class="form-control" rows="3" maxlength="2000" placeholder="{{__('Optional')}}">{{old('reason')}}</textarea>
            @if($errors->has('reason'))
                <span class="invalid-feedback d-block" role="alert"><strong>{{$errors->first('reason')}}</strong></span>
            @endif
        </div>
        <div class="mb-3">
            <label for="delete_password">{{__('Current password')}}</label>
            @include('elements.password-field', [
                'id' => 'delete_password',
                'name' => 'delete_password',
                'errorName' => 'delete_password',
                'autocomplete' => 'current-password',
            ])
            @if($errors->has('delete_password'))
                <span class="invalid-feedback d-block" role="alert"><strong>{{$errors->first('delete_password')}}</strong></span>
            @endif
        </div>
        <div class="form-check mb-3">
            <input type="checkbox" class="form-check-input" id="delete_confirmation" name="delete_confirmation" value="1">
            <label class="form-check-label" for="delete_confirmation">{{__('I understand that an approved request can permanently delete my account and content.')}}</label>
            @if($errors->has('delete_confirmation'))
                <span class="invalid-feedback d-block" role="alert"><strong>{{$errors->first('delete_confirmation')}}</strong></span>
            @endif
        </div>
        <div class="d-grid">
            <button class="btn btn-danger mb-0" type="submit">{{__('Request account deletion')}}</button>
        </div>
    </form>
@endif
