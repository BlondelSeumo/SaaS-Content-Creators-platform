<div class="mobile-bottom-nav border-top z-index-3 py-1 neutral-bg">
    <div class="d-flex justify-content-between w-100 py-2 px-2">
        @foreach(GenericHelper::getNavigationMenu('mobile_bar', $notificationsCountOverride ?? null) as $item)
            @if($item['type'] === 'create')
                @include('elements.navigation.mobile-create')
            @else
                @include('elements.navigation.mobile-bar-item', ['item' => $item])
            @endif
        @endforeach
        <div class="dropup mobile-create-group mobile-more-group">
            <button type="button"
                    id="mobile-more-toggle"
                    class="h-pill h-pill-primary nav-link d-flex justify-content-between px-3 mobile-create-toggle mobile-more-toggle"
                    data-bs-toggle="dropdown"
                    data-bs-boundary="viewport"
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-label="{{__('More')}}">
                <span class="d-flex flex-column justify-content-center align-items-center">
                    <span class="icon-wrapper d-flex justify-content-center align-items-center">
                    @if(Auth::check())
                        <img src="{{Auth::user()->avatar}}" class="rounded-circle user-avatar w-32" alt="">
                    @else
                        @include('elements.icon',['icon'=>'ellipsis-horizontal-circle-outline','variant'=>'large'])
                    @endif
                    </span>
                    @include('elements.navigation.mobile-bar-label', ['label' => __('More')])
                </span>
                <span class="visually-hidden">{{__('More')}}</span>
            </button>
            <div class="dropdown-menu {{GenericHelper::getSiteDirection() === 'ltr' ? 'dropdown-menu-end' : ''}} mobile-create-dropdown mobile-more-dropdown"
                 aria-labelledby="mobile-more-toggle">
                @include('elements.user-more-menu-items', ['moreItems' => GenericHelper::getNavigationMenu('mobile_more')])
            </div>
        </div>
    </div>
</div>
