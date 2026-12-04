<?php

namespace App\Services\Navigation;

use App\Model\User;
use App\Providers\AttachmentServiceProvider;
use App\Providers\GenericHelperServiceProvider;
use App\Providers\ProfileMonetizationServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * The fixed list of user navigation menus and their built-in items.
 *
 * Every built-in keeps its own visibility rule here. A saved layout
 * (Admin > Site > Menus) only chooses order and on/off, so it can never show
 * an item for a disabled feature or to a viewer who may not use it.
 */
class NavigationMenus
{
    public const DESKTOP_SIDEBAR = 'desktop_sidebar';
    public const DESKTOP_MORE = 'desktop_more';
    public const MOBILE_BAR = 'mobile_bar';
    public const MOBILE_MORE = 'mobile_more';

    /** The mobile bar fits five buttons; the More button always takes one. */
    public const MOBILE_BAR_SLOTS = 4;

    public const SEPARATOR = '-';

    /** @return list<string> */
    public static function menus(): array
    {
        return [self::MOBILE_BAR, self::MOBILE_MORE, self::DESKTOP_SIDEBAR, self::DESKTOP_MORE];
    }

    public static function hasSeparators(string $menu): bool
    {
        return in_array($menu, [self::DESKTOP_MORE, self::MOBILE_MORE], true);
    }

    /**
     * Built-in items enabled out of the box, in order. These reproduce the
     * menus as they were before they became editable.
     *
     * @return list<string>
     */
    public static function defaultOrder(string $menu): array
    {
        return match ($menu) {
            self::DESKTOP_SIDEBAR => [
                'home', 'notifications', 'messages', 'explore', 'vault', 'reels', 'streams',
                'bookmarks', 'lists', 'subscriptions', 'profile', 'login',
            ],
            self::DESKTOP_MORE => ['creator_onboarding', 'year_in_review', 'settings', 'my_streams', 'help'],
            self::MOBILE_BAR => ['home', 'notifications', 'create', 'messages', 'login'],
            self::MOBILE_MORE => [
                'profile', 'explore', 'reels', 'streams', 'bookmarks', 'lists', self::SEPARATOR,
                'creator_onboarding', 'vault', 'year_in_review', 'settings', 'my_streams',
            ],
            default => [],
        };
    }

    /**
     * Built-ins a menu may hold. The create button only exists on the mobile bar.
     *
     * @return list<string>
     */
    public static function availableKeys(string $menu): array
    {
        if (!in_array($menu, self::menus(), true)) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::definitions()),
            fn (string $key): bool => $key !== 'create' || $menu === self::MOBILE_BAR,
        ));
    }

    /**
     * Items that cannot be switched off, so a layout cannot remove the way
     * home, the way to sign in, or mobile content creation.
     */
    public static function isLocked(string $menu, string $key): bool
    {
        return in_array($key, match ($menu) {
            self::DESKTOP_SIDEBAR => ['home', 'login'],
            self::MOBILE_BAR => ['home', 'create', 'login'],
            default => [],
        }, true);
    }

    /** Guest-only items never share the bar with the signed-in ones, so they take no slot. */
    public static function countsTowardMobileBar(string $key): bool
    {
        return $key !== 'login';
    }

    public static function has(string $key): bool
    {
        return isset(self::definitions()[$key]);
    }

    /** Name shown in the admin list; some frontend labels change with the viewer. */
    public static function adminLabel(string $key): string
    {
        if ($key === 'creator_onboarding') {
            return __('Become a creator');
        }
        $label = self::definitions()[$key]['label'] ?? null;

        return $label ? (string) $label() : $key;
    }

    public static function icon(string $key): string
    {
        return (string) (self::definitions()[$key]['icon'] ?? 'link-outline');
    }

    /**
     * @return array{label: string, icon: string, url: string, active: bool, badge: ?string, page: ?\App\Model\PublicPage}|null
     *         Null when the viewer must not see the item in this menu.
     */
    public static function resolve(string $menu, string $key): ?array
    {
        $definition = self::definitions()[$key] ?? null;
        if ($definition === null || !$definition['visible']($menu)) {
            return null;
        }
        $page = isset($definition['page']) ? $definition['page']() : null;
        if (isset($definition['page']) && $page === null) {
            return null;
        }

        return [
            'label' => (string) $definition['label'](),
            'icon' => $definition['icon'],
            'url' => $page ? $page->getUrl() : (string) $definition['url'](),
            'active' => (bool) $definition['active'](),
            'badge' => $definition['badge'] ?? null,
            'page' => $page,
        ];
    }

    /**
     * Labels use the frontend language files, so they follow the viewer's language.
     *
     * @return array<string, array{label: string|\Closure, icon: string, url: \Closure, active: \Closure, visible: \Closure, badge?: string, page?: \Closure}>
     */
    private static function definitions(): array
    {
        $route = fn (): ?string => Route::currentRouteName();
        $verified = fn (): bool => (bool) GenericHelperServiceProvider::isEmailEnforcedAndValidated();
        $streaming = fn (): bool => getSetting('streams.streaming_driver') !== 'none';
        $never = fn (): bool => false;

        return [
            'home' => [
                'label' => fn () => __('Home'),
                'icon' => 'home-outline',
                'url' => fn () => Auth::check() ? route('feed') : route('home'),
                'active' => fn () => $route() === 'feed',
                'visible' => fn () => true,
            ],
            'notifications' => [
                'label' => fn () => __('Notifications'),
                'icon' => 'notifications-outline',
                'url' => fn () => route('my.notifications'),
                'active' => fn () => $route() === 'my.notifications',
                // The mobile bar has always shown these two to any signed-in user.
                'visible' => fn (string $menu) => $menu === self::MOBILE_BAR ? Auth::check() : $verified(),
                'badge' => 'notifications',
            ],
            'messages' => [
                'label' => fn () => __('Messages'),
                'icon' => 'chatbubble-outline',
                'url' => fn () => route('my.messenger.get'),
                'active' => fn () => $route() === 'my.messenger.get',
                'visible' => fn (string $menu) => $menu === self::MOBILE_BAR ? Auth::check() : $verified(),
                'badge' => 'messages',
            ],
            // Rendered by the mobile bar's own create button; never a plain link.
            'create' => [
                'label' => fn () => __('Create'),
                'icon' => 'add-circle-outline',
                'url' => fn () => '',
                'active' => $never,
                'visible' => fn () => true,
            ],
            'explore' => [
                'label' => fn () => __('Explore'),
                'icon' => 'compass-outline',
                'url' => fn () => route('search.get'),
                'active' => fn () => $route() === 'search.get' && request()->get('filter') !== 'live',
                // The mobile More menu has only ever listed Explore for signed-in users.
                'visible' => fn (string $menu) => ($menu !== self::MOBILE_MORE || Auth::check())
                    && GenericHelperServiceProvider::shouldRenderExploreMenu(),
            ],
            'vault' => [
                'label' => fn () => __('Media Vault'),
                'icon' => 'albums-outline',
                'url' => fn () => route('my.vault.index'),
                'active' => fn () => request()->routeIs('my.vault.*'),
                'visible' => fn () => $verified() && AttachmentServiceProvider::isVaultEnabled(),
            ],
            'reels' => [
                'label' => fn () => __('Reels'),
                'icon' => 'film-outline',
                'url' => fn () => route('reels.index'),
                'active' => fn () => in_array($route(), ['reels.index', 'reels.get'], true),
                'visible' => fn () => $verified() && getSetting('reels.reels_enabled'),
            ],
            'streams' => [
                'label' => fn () => __('Streams'),
                'icon' => 'play-circle-outline',
                'url' => fn () => route('search.get', ['filter' => 'live']),
                'active' => fn () => in_array($route(), ['public.stream.get', 'public.vod.get'], true)
                    || ($route() === 'search.get' && request()->get('filter') === 'live'),
                'visible' => fn () => $verified() && $streaming(),
                'badge' => 'streams',
            ],
            'bookmarks' => [
                'label' => fn () => __('Bookmarks'),
                'icon' => 'bookmark-outline',
                'url' => fn () => route('my.bookmarks'),
                'active' => fn () => $route() === 'my.bookmarks',
                'visible' => $verified,
            ],
            'lists' => [
                'label' => fn () => __('Lists'),
                'icon' => 'list-outline',
                'url' => fn () => route('my.lists.all'),
                'active' => fn () => in_array($route(), ['my.lists.all', 'my.lists.show'], true),
                'visible' => $verified,
            ],
            'subscriptions' => [
                'label' => fn () => __('Subscriptions'),
                'icon' => 'people-circle-outline',
                'url' => fn () => route('my.settings', ['type' => 'subscriptions']),
                'active' => fn () => $route() === 'my.settings' && request()->route('type') === 'subscriptions',
                'visible' => fn () => $verified()
                    && ProfileMonetizationServiceProvider::shouldShowSubscriptionsForUser(Auth::user()),
            ],
            'profile' => [
                'label' => fn () => __('My profile'),
                'icon' => 'person-circle-outline',
                'url' => fn () => route('profile', ['username' => Auth::user()->username]),
                'active' => fn () => $route() === 'profile' && request()->route('username') === Auth::user()->username,
                'visible' => $verified,
            ],
            'wallet' => [
                'label' => fn () => __('Add funds'),
                'icon' => 'wallet-outline',
                'url' => fn () => route('my.settings', ['type' => 'wallet', 'active' => 'deposit']),
                'active' => fn () => $route() === 'my.settings' && request()->route('type') === 'wallet',
                // Suspended accounts lose the wallet settings tab.
                'visible' => fn () => $verified() && !(Auth::user() instanceof User && Auth::user()->isBanned()),
            ],
            'creator_onboarding' => [
                'label' => fn () => GenericHelperServiceProvider::getCreatorOnboardingLabel(),
                'icon' => 'person-add-outline',
                'url' => fn () => GenericHelperServiceProvider::getCreatorOnboardingUrl(),
                'active' => fn () => $route() === 'my.settings' && request()->route('type') === 'creator',
                'visible' => fn () => $verified() && GenericHelperServiceProvider::needsCreatorOnboarding(),
            ],
            'year_in_review' => [
                'label' => fn () => __('Year in review'),
                'icon' => 'sparkles-outline',
                'url' => fn () => (string) GenericHelperServiceProvider::getYearInReviewUrl(),
                'active' => $never,
                'visible' => fn () => $verified() && GenericHelperServiceProvider::getYearInReviewUrl() !== null,
            ],
            'settings' => [
                'label' => fn () => __('Settings'),
                'icon' => 'settings-outline',
                'url' => fn () => route('my.settings'),
                'active' => fn () => $route() === 'my.settings' && request()->route('type') !== 'subscriptions',
                'visible' => $verified,
            ],
            'my_streams' => [
                'label' => fn () => __('My streams'),
                'icon' => 'play-circle-outline',
                'url' => fn () => route('my.streams.get'),
                'active' => fn () => str_starts_with((string) $route(), 'my.streams.'),
                'visible' => fn () => $verified() && $streaming(),
            ],
            'help' => [
                'label' => fn () => __('Help and support'),
                'icon' => 'help-circle-outline',
                // Follows the page with the Help role, including an external destination.
                'page' => fn () => GenericHelperServiceProvider::getHelpPage(),
                'url' => fn () => '',
                'active' => fn () => GenericHelperServiceProvider::isHelpPageActive(),
                'visible' => fn () => true,
            ],
            'login' => [
                'label' => fn () => __('Login'),
                'icon' => 'log-in-outline',
                'url' => fn () => route('login'),
                'active' => fn () => $route() === 'login',
                'visible' => fn () => !Auth::check(),
            ],
        ];
    }
}
