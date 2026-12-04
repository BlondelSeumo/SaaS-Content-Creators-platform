<li class="nav-item dropup side-menu-more-group position-relative">
    <button type="button"
            id="side-menu-more-toggle"
            class="side-menu-more-toggle nav-link h-pill h-pill-primary {{ collect($moreItems)->contains('active', true) ? 'active' : '' }} d-flex justify-content-between"
            data-bs-toggle="dropdown"
            data-bs-boundary="viewport"
            aria-haspopup="true"
            aria-expanded="false">
        <div class="d-flex justify-content-center align-items-center">
            <div class="icon-wrapper d-flex justify-content-center align-items-center">
                @include('elements.icon',['icon'=>'ellipsis-horizontal-circle-outline','variant'=>'large'])
            </div>
            <span class="d-none d-md-block d-xl-block d-lg-block ms-2 text-truncate side-menu-label">{{__('More')}}</span>
        </div>
    </button>
    <div class="dropdown-menu {{GenericHelper::getSiteDirection() === 'rtl' ? 'dropdown-menu-end' : ''}} side-menu-create-dropdown side-menu-more-dropdown"
         aria-labelledby="side-menu-more-toggle">
        @include('elements.user-more-menu-items', ['moreItems' => $moreItems])
    </div>
</li>
