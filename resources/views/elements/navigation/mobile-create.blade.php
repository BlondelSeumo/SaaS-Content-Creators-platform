@if(GenericHelper::isEmailEnforcedAndValidated() && $mobileCreateActionCount)
    @if($mobileCreateActionCount > 1)
        <div class="dropup mobile-create-group">
            <button type="button"
                    class="h-pill h-pill-primary nav-link d-flex justify-content-between px-3 mobile-create-toggle {{in_array(Route::currentRouteName(), $mobileCreateRoutes) ? 'active' : ''}}"
                    data-bs-toggle="dropdown"
                    aria-haspopup="true"
                    aria-expanded="false">
                <span class="d-flex flex-column justify-content-center align-items-center">
                    <span class="icon-wrapper d-flex justify-content-center align-items-center">
                        @include('elements.icon',['icon'=>'add-circle-outline','variant'=>'large'])
                    </span>
                    @include('elements.navigation.mobile-bar-label', ['label' => __('Create')])
                </span>
                <span class="visually-hidden">{{__('Toggle create menu')}}</span>
            </button>
            <div class="dropdown-menu mobile-create-dropdown">
                @foreach($mobileCreateOptions as $option)
                    <a class="dropdown-item d-flex align-items-center" href="{{$option['url']}}">
                        <span class="side-menu-create-option-icon">
                            @include('elements.icon',['icon'=>$option['icon'],'variant'=>'medium','centered'=>false])
                        </span>
                        <span class="side-menu-create-option-label">{{__('New')}} {{$option['label']}}</span>
                    </a>
                @endforeach
                @if($mobileStreamOption)
                    @if(count($mobileCreateOptions))
                        <div class="dropdown-divider"></div>
                    @endif
                    <a class="dropdown-item d-flex align-items-center" href="{{$mobileStreamOption['url']}}">
                        <span class="side-menu-create-option-icon">
                            @include('elements.icon',['icon'=>$mobileStreamOption['icon'],'variant'=>'medium','centered'=>false])
                        </span>
                        <span class="side-menu-create-option-label">{{$mobileStreamOption['label']}}</span>
                    </a>
                @endif
            </div>
        </div>
    @else
        <a href="{{$mobileSingleCreateOption['url']}}" class="h-pill h-pill-primary nav-link d-flex justify-content-between px-3 {{in_array(Route::currentRouteName(), $mobileCreateRoutes) ? 'active' : ''}}" aria-label="{{ $mobileSingleCreateOption['label'] }}">
            <div class="d-flex flex-column justify-content-center align-items-center">
                <div class="icon-wrapper d-flex justify-content-center align-items-center">
                    @include('elements.icon',['icon'=>'add-circle-outline','variant'=>'large'])
                </div>
                @include('elements.navigation.mobile-bar-label', ['label' => __('Create')])
            </div>
        </a>
    @endif
@endif
