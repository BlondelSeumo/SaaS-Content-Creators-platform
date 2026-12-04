<div class="user-details side-menu-account mw-100 mb-4 d-flex align-items-center flex-row-no-rtl">
    <a href="{{ $account ? $account['profileUrl'] : route('login') }}"
       class="side-menu-account-link side-menu-account-avatar-link d-inline-flex ms-0 ms-md-2"
       aria-label="{{ $account ? __('My profile') : __('Login') }}">
        @if($account)
            <img src="{{ $account['user']->avatar }}" class="rounded-circle user-avatar" alt="">
        @else
            <div class="avatar-placeholder">
                @include('elements.icon',['icon'=>'person-circle','variant'=>'xlarge text-muted'])
            </div>
        @endif
    </a>
    @if($account)
        <div class="side-menu-account-copy d-none d-lg-flex justify-content-center flex-column overflow-hidden">
            <a href="{{ $account['profileUrl'] }}"
               class="side-menu-account-link side-menu-account-username fs-6 d-block fw-semibold mw-100 text-truncate pe-3">
                <span>@</span>{{ $account['user']->username }}
            </a>
            <div class="side-menu-account-stats align-items-center d-flex flex-wrap fw-normal mt-1">
                @if($account['statsAreLinked'])
                    <a href="{{ $account['followersUrl'] }}" class="side-menu-account-stat" data-side-menu-stat="followers">
                        {!! $account['fansLabel'] !!}
                    </a>
                @else
                    <span class="side-menu-account-stat" data-side-menu-stat="followers">
                        {!! $account['fansLabel'] !!}
                    </span>
                @endif
                <span class="side-menu-account-stat-group gap-2 align-items-center d-inline-flex">
                    <span class="side-menu-account-stat-separator" aria-hidden="true">·</span>
                    @if($account['statsAreLinked'])
                        <a href="{{ $account['followingUrl'] }}" class="side-menu-account-stat" data-side-menu-stat="following">
                            {!! $account['followingLabel'] !!}
                        </a>
                    @else
                        <span class="side-menu-account-stat" data-side-menu-stat="following">
                            {!! $account['followingLabel'] !!}
                        </span>
                    @endif
                </span>
            </div>
        </div>
    @endif
</div>
