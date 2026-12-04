<?php

namespace App\Services\Navigation;

use App\Model\MenuItem;
use App\Model\PublicPage;
use Illuminate\Support\Facades\DB;

/**
 * Reads and replaces the saved menu rows. All four menus load in one query,
 * once per request.
 */
class MenuLayoutStore
{
    /** @var array<string, list<array<string, mixed>>>|null */
    private ?array $rows = null;

    /** @var array<int, PublicPage|null> */
    private array $pages = [];

    /**
     * Saved rows of one menu in order. Empty means the menu uses its default.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $menu): array
    {
        if ($this->rows === null) {
            $this->rows = [];
            try {
                foreach (MenuItem::query()->orderBy('position')->orderBy('id')->get() as $item) {
                    $this->rows[$item->menu][] = [
                        'id' => $item->id,
                        'type' => $item->type,
                        'key' => $item->item_key,
                        'label' => (array) $item->label,
                        'icon' => $item->icon,
                        'public_page_id' => $item->public_page_id,
                        'url' => $item->url,
                        'open_in_new_tab' => $item->open_in_new_tab,
                        'enabled' => $item->enabled,
                    ];
                }
            } catch (\Exception $e) {
                // New code can be deployed before the upgrade adds the table.
                $this->rows = [];
            }
        }

        return $this->rows[$menu] ?? [];
    }

    public function page(int $id): ?PublicPage
    {
        if (!array_key_exists($id, $this->pages)) {
            $this->pages[$id] = PublicPage::query()->find($id);
        }

        return $this->pages[$id];
    }

    /**
     * Replaces one menu's rows with the given entries, in order.
     *
     * @param  list<array<string, mixed>>  $entries
     */
    public function replace(string $menu, array $entries): void
    {
        DB::transaction(function () use ($menu, $entries): void {
            MenuItem::query()->where('menu', $menu)->delete();
            foreach (array_values($entries) as $position => $entry) {
                MenuItem::query()->create([
                    'menu' => $menu,
                    'type' => $entry['type'],
                    'item_key' => $entry['key'] ?? null,
                    'label' => $entry['label'] ?? null,
                    'icon' => $entry['icon'] ?? null,
                    'public_page_id' => $entry['public_page_id'] ?? null,
                    'url' => $entry['url'] ?? null,
                    'open_in_new_tab' => (bool) ($entry['open_in_new_tab'] ?? false),
                    'position' => $position + 1,
                    'enabled' => (bool) ($entry['enabled'] ?? true),
                ]);
            }
        });
        $this->rows = null;
    }

    /** Removes one menu's rows, so it renders its default again. */
    public function reset(string $menu): void
    {
        MenuItem::query()->where('menu', $menu)->delete();
        $this->rows = null;
    }
}
