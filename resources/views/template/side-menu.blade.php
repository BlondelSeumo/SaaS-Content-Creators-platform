<div class="side-menu px-1 px-md-2 px-lg-3 {{ GenericHelper::isDarkMode() ? 'side-menu-theme-dark' : 'side-menu-theme-light' }}"
     data-theme-light-class="side-menu-theme-light"
     data-theme-dark-class="side-menu-theme-dark">
    @include('elements.side-menu-account', ['account' => GenericHelper::getSideMenuAccount()])
    <ul class="nav flex-column user-side-menu side-menu-primary-nav overflow-x-hidden overflow-y-auto">
        @foreach(GenericHelper::getNavigationMenu('desktop_sidebar', $notificationsCountOverride ?? null) as $item)
            @include('elements.navigation.sidebar-item', ['item' => $item])
        @endforeach
    </ul>
    <ul class="nav flex-column user-side-menu side-menu-footer-nav gap-2 position-relative z-2">
        @include('elements.side-menu-more', ['moreItems' => GenericHelper::getNavigationMenu('desktop_more')])

        @if(GenericHelper::isEmailEnforcedAndValidated())
            @if(GenericHelper::canViewCreationPage() && getSetting('streams.streaming_driver') !== 'none')
                <li class="nav-item-live">
                    <a role="button" class="btn btn-round btn-outline-danger w-100 side-menu-action-btn mb-0" href="{{route('my.streams.get')}}{{StreamsHelper::getUserInProgressStream() ? '' : '?action=create'}}">
                        <div class="d-none d-md-flex d-xl-flex d-lg-flex align-items-center justify-content-center text-truncate new-post-label side-menu-action-content">
                            <span class="side-menu-action-icon stream-on-label {{StreamsHelper::getUserInProgressStream() ? '' : 'd-none'}}">
                                <span class="side-menu-live-dot"><div class="blob red"></div></span>
                            </span>
                            <span class="side-menu-action-icon stream-off-label {{StreamsHelper::getUserInProgressStream() ? 'd-none' : ''}}">
                                @include('elements.icon',['icon'=>'ellipse','variant'=>'','classes'=>'flex-shrink-0'])
                            </span>
                            <span class="side-menu-action-text">
                                <span class="stream-on-label {{StreamsHelper::getUserInProgressStream() ? '' : 'd-none'}}">{{__('On air')}}</span>
                                <span class="stream-off-label {{StreamsHelper::getUserInProgressStream() ? 'd-none' : ''}}">{{__('Go live')}}</span>
                            </span>
                        </div>
                        <div class="d-block d-md-none d-flex align-items-center justify-content-center">@include('elements.icon',['icon'=>'add-circle-outline','variant'=>'medium','classes'=>'flex-shrink-0'])</div>
                    </a>
                </li>
            @endif
        @endif

        @include('elements.side-menu-create-actions', ['createOptions' => GenericHelper::getCreationMenuOptions()])


    </ul>
</div>
