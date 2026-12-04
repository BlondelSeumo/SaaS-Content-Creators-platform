<?php

namespace App\Services\Navigation;

use App\Model\MenuItem;
use App\Providers\NotificationServiceProvider;
use App\Providers\StreamsServiceProvider;
use Illuminate\Support\Str;

/**
 * Turns a menu's saved layout into what the views render and the admin edits.
 */
class NavigationMenuBuilder
{
    private const BADGE_CLASSES = [
        'notifications' => 'notifications-menu-count',
        'messages' => 'chat-menu-count',
        'streams' => 'streams-menu-count',
    ];

    /** @var array<string, int> */
    private array $badgeCounts = [];

    public function __construct(private MenuLayoutStore $store)
    {
    }

    /**
     * Every entry of a menu in order, including switched-off ones.
     *
     * Built-ins missing from a saved layout (added by a later release) take
     * their default place and state instead of staying hidden.
     *
     * @return list<array<string, mixed>>
     */
    public function layout(string $menu): array
    {
        $defaults = $this->defaultLayout($menu);
        $rows = $this->store->rows($menu);
        if ($rows === []) {
            return $defaults;
        }

        $available = NavigationMenus::availableKeys($menu);
        $entries = [];
        $seen = [];
        foreach ($rows as $row) {
            if ($row['type'] === MenuItem::TYPE_BUILTIN) {
                $key = (string) $row['key'];
                if (!in_array($key, $available, true) || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $entries[] = $this->builtinEntry($menu, $key, (bool) $row['enabled']);
            } elseif ($row['type'] === MenuItem::TYPE_LINK) {
                $entries[] = [
                    'type' => MenuItem::TYPE_LINK,
                    'key' => null,
                    'enabled' => (bool) $row['enabled'],
                    'locked' => false,
                    'label' => array_filter((array) $row['label'], 'is_string'),
                    'icon' => $row['icon'],
                    'public_page_id' => $row['public_page_id'],
                    'url' => $row['url'],
                    'open_in_new_tab' => (bool) $row['open_in_new_tab'],
                ];
            } elseif ($row['type'] === MenuItem::TYPE_SEPARATOR && NavigationMenus::hasSeparators($menu)) {
                $entries[] = $this->separatorEntry();
            }
        }

        $previous = null;
        foreach ($defaults as $default) {
            if ($default['type'] !== MenuItem::TYPE_BUILTIN) {
                continue;
            }
            if (!isset($seen[$default['key']])) {
                $default['enabled'] = $default['enabled'] && $this->fitsMobileBar($menu, $default['key'], $entries);
                array_splice($entries, $this->positionAfter($entries, $previous), 0, [$default]);
            }
            $previous = $default['key'];
        }

        return $entries;
    }

    /**
     * The items the current viewer sees, ready to render.
     *
     * @param  array<string, int>  $badgeCounts  Counts already known to the page, by badge name.
     * @return list<array<string, mixed>>
     */
    public function items(string $menu, array $badgeCounts = []): array
    {
        $items = [];
        foreach ($this->layout($menu) as $entry) {
            if (!$entry['enabled']) {
                continue;
            }
            $item = match ($entry['type']) {
                MenuItem::TYPE_SEPARATOR => ['type' => 'separator'],
                MenuItem::TYPE_LINK => $this->customLink($entry),
                default => $this->builtin($menu, $entry['key'], $badgeCounts),
            };
            if ($item === null) {
                continue;
            }
            // A separator never leads the menu or follows another one.
            if ($item['type'] === 'separator' && ($items === [] || end($items)['type'] === 'separator')) {
                continue;
            }
            $items[] = $item;
        }
        if ($items !== [] && end($items)['type'] === 'separator') {
            array_pop($items);
        }

        return $items;
    }

    /**
     * Checks and cleans entries submitted by the admin page.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>  Rows for {@see MenuLayoutStore::replace()}.
     *
     * @throws \InvalidArgumentException With a translated message when the layout is not allowed.
     */
    public function prepareForSave(string $menu, array $entries): array
    {
        $available = NavigationMenus::availableKeys($menu);
        $rows = [];
        $seen = [];
        $slots = 0;
        foreach ($entries as $entry) {
            $type = $entry['type'] ?? null;
            $enabled = (bool) ($entry['enabled'] ?? false);
            if ($type === MenuItem::TYPE_BUILTIN) {
                $key = (string) ($entry['key'] ?? '');
                if (!in_array($key, $available, true) || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $enabled = $enabled || NavigationMenus::isLocked($menu, $key);
                $slots += (int) ($enabled && NavigationMenus::countsTowardMobileBar($key));
                $rows[] = ['type' => $type, 'key' => $key, 'enabled' => $enabled];
            } elseif ($type === MenuItem::TYPE_LINK) {
                $slots += (int) $enabled;
                $rows[] = $this->linkRow($entry, $enabled);
            } elseif ($type === MenuItem::TYPE_SEPARATOR && NavigationMenus::hasSeparators($menu)) {
                $rows[] = ['type' => $type, 'enabled' => true];
            }
        }
        // Built-ins the form did not send keep their default place and stay off unless locked.
        foreach ($this->defaultLayout($menu) as $default) {
            if ($default['type'] === MenuItem::TYPE_BUILTIN && !isset($seen[$default['key']])) {
                $rows[] = ['type' => $default['type'], 'key' => $default['key'], 'enabled' => $default['locked']];
                $slots += (int) ($default['locked'] && NavigationMenus::countsTowardMobileBar($default['key']));
            }
        }
        if ($menu === NavigationMenus::MOBILE_BAR && $slots > NavigationMenus::MOBILE_BAR_SLOTS) {
            throw new \InvalidArgumentException(__('admin.menus.errors.mobile_bar_full', ['count' => NavigationMenus::MOBILE_BAR_SLOTS]));
        }

        return $rows;
    }

    /**
     * Whether prepared rows match the built-in layout, so nothing needs storing.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function isDefaultLayout(string $menu, array $rows): bool
    {
        $shape = fn (array $entries): array => array_map(
            fn (array $entry): array => [$entry['type'], $entry['key'] ?? null, (bool) $entry['enabled']],
            $entries,
        );

        return $shape($rows) === $shape($this->defaultLayout($menu));
    }

    /** @return list<array<string, mixed>> */
    public function defaultLayout(string $menu): array
    {
        $order = NavigationMenus::defaultOrder($menu);
        $entries = [];
        foreach ($order as $key) {
            $entries[] = $key === NavigationMenus::SEPARATOR
                ? $this->separatorEntry()
                : $this->builtinEntry($menu, $key, true);
        }
        foreach (array_diff(NavigationMenus::availableKeys($menu), $order) as $key) {
            $entries[] = $this->builtinEntry($menu, $key, false);
        }

        return $entries;
    }

    /** @return array<string, mixed> */
    private function builtinEntry(string $menu, string $key, bool $enabled): array
    {
        $locked = NavigationMenus::isLocked($menu, $key);

        return ['type' => MenuItem::TYPE_BUILTIN, 'key' => $key, 'enabled' => $enabled || $locked, 'locked' => $locked];
    }

    /** @return array<string, mixed> */
    private function separatorEntry(): array
    {
        return ['type' => MenuItem::TYPE_SEPARATOR, 'key' => null, 'enabled' => true, 'locked' => false];
    }

    /** @param  list<array<string, mixed>>  $entries */
    private function positionAfter(array $entries, ?string $key): int
    {
        foreach ($entries as $index => $entry) {
            if ($key !== null && $entry['key'] === $key) {
                return $index + 1;
            }
        }

        return $key === null ? 0 : count($entries);
    }

    /** @param  list<array<string, mixed>>  $entries */
    private function fitsMobileBar(string $menu, string $key, array $entries): bool
    {
        if ($menu !== NavigationMenus::MOBILE_BAR || !NavigationMenus::countsTowardMobileBar($key)) {
            return true;
        }
        $used = count(array_filter($entries, fn (array $entry): bool => $entry['enabled']
            && ($entry['key'] === null || NavigationMenus::countsTowardMobileBar($entry['key']))));

        return $used < NavigationMenus::MOBILE_BAR_SLOTS;
    }

    /**
     * @param  array<string, int>  $badgeCounts
     * @return array<string, mixed>|null
     */
    private function builtin(string $menu, string $key, array $badgeCounts): ?array
    {
        if ($key === 'create') {
            return ['type' => 'create', 'key' => $key, 'active' => false];
        }
        $resolved = NavigationMenus::resolve($menu, $key);
        if ($resolved === null) {
            return null;
        }
        $page = $resolved['page'];
        $badge = $resolved['badge'];

        return [
            'type' => 'link',
            'key' => $key,
            'label' => $resolved['label'],
            'icon' => $resolved['icon'],
            'url' => $resolved['url'],
            'active' => $resolved['active'],
            'new_tab' => (bool) $page?->open_in_new_tab,
            'rel' => $this->rel((bool) $page?->isExternal(), (bool) $page?->open_in_new_tab),
            'badge' => $badge === null ? null : [
                'class' => self::BADGE_CLASSES[$badge],
                'count' => $badgeCounts[$badge] ?? $this->badgeCount($badge),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>|null  Null when the destination is missing or not a web link.
     */
    private function customLink(array $entry): ?array
    {
        $page = $entry['public_page_id'] ? $this->store->page((int) $entry['public_page_id']) : null;
        $url = $page ? $page->getUrl() : $entry['url'];
        if (!is_string($url) || !Str::isUrl($url, ['http', 'https'])) {
            return null;
        }
        $label = $entry['label'][app()->getLocale()] ?? $entry['label'][config('app.fallback_locale', 'en')] ?? '';
        if ($label === '' && $page) {
            $label = $page->translated('short_title') ?: $page->translated('title');
        }
        if ($label === '') {
            return null;
        }
        $newTab = $page ? (bool) $page->open_in_new_tab : (bool) $entry['open_in_new_tab'];
        $external = $page ? $page->isExternal() : parse_url($url, PHP_URL_HOST) !== request()->getHost();

        return [
            'type' => 'link',
            'key' => null,
            'label' => $label,
            'icon' => $this->linkIcon((string) $entry['icon']),
            'url' => $url,
            'active' => $url === request()->url(),
            'new_tab' => $newTab,
            'rel' => $this->rel($external, $newTab),
            'badge' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function linkRow(array $entry, bool $enabled): array
    {
        $pageId = (int) ($entry['public_page_id'] ?? 0) ?: null;
        $url = $pageId ? null : trim((string) ($entry['url'] ?? ''));
        if (!$pageId && !Str::isUrl($url, ['http', 'https'])) {
            throw new \InvalidArgumentException(__('admin.menus.errors.invalid_url'));
        }
        if ($pageId && !$this->store->page($pageId)) {
            throw new \InvalidArgumentException(__('admin.menus.errors.missing_page'));
        }
        $label = array_filter(
            array_map(fn ($text): string => trim((string) $text), array_filter((array) ($entry['label'] ?? []), 'is_scalar')),
            fn (string $text): bool => $text !== '',
        );
        if (!$pageId && !isset($label[config('app.fallback_locale', 'en')])) {
            throw new \InvalidArgumentException(__('admin.menus.errors.missing_label'));
        }
        $icon = (string) ($entry['icon'] ?? '');
        if ($url !== null && strlen($url) > 2048) {
            throw new \InvalidArgumentException(__('admin.menus.errors.invalid_url'));
        }

        return [
            'type' => MenuItem::TYPE_LINK,
            'enabled' => $enabled,
            'label' => array_map(fn (string $text): string => Str::limit($text, 60, ''), $label),
            'icon' => $this->linkIcon($icon),
            'public_page_id' => $pageId,
            'url' => $url,
            'open_in_new_tab' => !$pageId && ($entry['open_in_new_tab'] ?? false),
        ];
    }

    /** Only icons that exist in the frontend icon set; the icon partial fails on unknown names. */
    private function linkIcon(string $icon): string
    {
        return preg_match('/^[a-z0-9-]{1,64}$/', $icon) && is_file(public_path("libs/ionicons/dist/svg/{$icon}.svg"))
            ? $icon
            : 'link-outline';
    }

    private function rel(bool $external, bool $newTab): ?string
    {
        $rel = trim(($external ? 'nofollow ' : '').($newTab ? 'noopener noreferrer' : ''));

        return $rel === '' ? null : $rel;
    }

    private function badgeCount(string $badge): int
    {
        return $this->badgeCounts[$badge] ??= (int) match ($badge) {
            'notifications' => NotificationServiceProvider::getUnreadNotifications()->total,
            'messages' => NotificationServiceProvider::getUnreadMessages(),
            'streams' => StreamsServiceProvider::getPublicLiveStreamsCount(),
            default => 0,
        };
    }
}
