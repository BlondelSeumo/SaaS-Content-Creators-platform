@include('elements.navigation.dropdown-items', ['items' => $moreItems])

@if(getSetting('site.allow_theme_switch') || getSetting('site.allow_language_switch'))
    <div class="dropdown-divider" role="separator"></div>

    @if(getSetting('site.allow_theme_switch'))
        <button type="button"
                class="dropdown-item d-flex align-items-center dark-mode-switcher"
                data-current-theme="{{ GenericHelper::getSiteTheme() }}"
                aria-label="{{ GenericHelper::getThemeSwitchLabel() }}">
            <span class="side-menu-create-option-icon">
                <span data-theme-light-class="d-none" class="d-inline-flex align-items-center {{ GenericHelper::isDarkMode() ? '' : 'd-none' }}">
                    @include('elements.icon',['icon'=>'contrast-outline','variant'=>'medium','centered'=>false])
                </span>
                <span data-theme-dark-class="d-none" class="d-inline-flex align-items-center {{ GenericHelper::isDarkMode() ? 'd-none' : '' }}">
                    @include('elements.icon',['icon'=>'contrast-outline','variant'=>'medium','centered'=>false])
                </span>
            </span>
            <span class="side-menu-create-option-label"
                  data-theme-toggle-label
                  data-theme-light-label="{{ __('Light mode') }}"
                  data-theme-dark-label="{{ __('Dark mode') }}">
                {{ GenericHelper::getThemeSwitchLabel() }}
            </span>
        </button>
    @endif

    @if(getSetting('site.allow_language_switch'))
        <button type="button"
                class="dropdown-item d-flex align-items-center user-more-language-switcher"
                data-bs-toggle="modal"
                data-bs-target="#language-selector-dialog">
            <span class="side-menu-create-option-icon">
                @include('elements.icon',['icon'=>'language','variant'=>'medium','centered'=>false])
            </span>
            <span class="side-menu-create-option-label">{{__('Language')}}</span>
        </button>
    @endif
@endif

@auth
    <div class="dropdown-divider" role="separator"></div>

    <button type="submit"
            form="user-navigation-logout-form"
            class="dropdown-item d-flex align-items-center side-menu-more-session-action">
        <span class="side-menu-create-option-icon">
            @include('elements.icon',['icon'=>'log-out-outline','variant'=>'medium','centered'=>false])
        </span>
        <span class="side-menu-create-option-label">{{__('Log out')}}</span>
    </button>
@endauth
