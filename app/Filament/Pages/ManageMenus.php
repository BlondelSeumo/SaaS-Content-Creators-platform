<?php

namespace App\Filament\Pages;

use App\Model\MenuItem;
use App\Model\PublicPage;
use App\Providers\IconsServiceProvider;
use App\Providers\LocalesServiceProvider;
use App\Services\Navigation\MenuLayoutStore;
use App\Services\Navigation\NavigationMenuBuilder;
use App\Services\Navigation\NavigationMenus;
use App\Settings\GeneralSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Admin > Site > Menus: order, switch on/off and extend the user navigation menus.
 *
 * Uses the public-page permissions: viewing needs `ViewAny:PublicPage`, any
 * change needs `Update:PublicPage`.
 *
 * @property-read Schema $form
 */
class ManageMenus extends Page
{
    use HasUnsavedDataChangesAlert;

    /** Outline icons offered for custom links, from the frontend icon set. */
    private const LINK_ICONS = [
        'link', 'wallet', 'cash', 'card', 'gift', 'star', 'heart', 'flame', 'trophy', 'megaphone', 'pricetag',
        'cart', 'ticket', 'calendar', 'help-circle', 'information-circle', 'globe', 'mail', 'chatbubbles',
        'people', 'person', 'videocam', 'camera', 'images', 'musical-notes', 'game-controller', 'rocket',
        'diamond', 'ribbon', 'shield-checkmark', 'newspaper', 'book', 'home', 'search', 'settings',
        'notifications', 'lock-closed', 'download',
    ];

    protected static ?string $slug = 'menus';

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-bars-3';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Filament::auth()->user()?->can('ViewAny:PublicPage') ?? false;
    }

    public static function canEdit(): bool
    {
        return self::canAccess() && (Filament::auth()->user()?->can('Update:PublicPage') ?? false);
    }

    public function getTitle(): string
    {
        return __('admin.menus.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.menus.title');
    }

    public function mount(): void
    {
        $this->form->fill($this->savedState());
    }

    public function save(): void
    {
        abort_unless(self::canEdit(), 403);

        $data = $this->form->getState();
        $builder = app(NavigationMenuBuilder::class);
        $store = app(MenuLayoutStore::class);

        try {
            $layouts = [];
            foreach (NavigationMenus::menus() as $menu) {
                $layouts[$menu] = $builder->prepareForSave(
                    $menu,
                    array_map(fn (array $item): array => $this->entryFromFormItem($item), array_values($data[$menu] ?? [])),
                );
            }
        } catch (\InvalidArgumentException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        DB::transaction(function () use ($layouts, $builder, $store, $data): void {
            foreach ($layouts as $menu => $rows) {
                // A layout equal to the default is not stored, so later built-in changes still apply.
                $builder->isDefaultLayout($menu, $rows) ? $store->reset($menu) : $store->replace($menu, $rows);
            }
            $settings = app(GeneralSettings::class);
            $settings->mobile_menu_labels = (bool) ($data['mobile_menu_labels'] ?? false);
            $settings->save();
        });

        $this->form->fill($this->savedState());
        $this->rememberData();
        Notification::make()->success()->title(__('admin.menus.notifications.saved'))->send();
    }

    public function resetMenu(string $menu): void
    {
        abort_unless(self::canEdit(), 403);
        abort_unless(in_array($menu, NavigationMenus::menus(), true), 404);

        app(MenuLayoutStore::class)->reset($menu);
        $this->data[$menu] = $this->formItems(app(NavigationMenuBuilder::class)->defaultLayout($menu));
        Notification::make()->success()->title(__('admin.menus.notifications.reset'))->send();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->disabled(!self::canEdit())->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('menus')
                ->contained(false)
                ->tabs(array_map(fn (string $menu): Tab => $this->menuTab($menu), NavigationMenus::menus())),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save'),
        ]);
    }

    /**
     * The list on the left; the preview with its options and the page actions
     * on the right, where they stay in view while the list scrolls.
     */
    private function menuTab(string $menu): Tab
    {
        $isBar = $menu === NavigationMenus::MOBILE_BAR;
        $hasSeparators = NavigationMenus::hasSeparators($menu);

        return Tab::make(__('admin.menus.tabs.'.$menu))->schema([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Group::make([
                    $this->itemsRepeater($menu),
                    Actions::make(array_values(array_filter([
                        Action::make('addLink_'.$menu)
                            ->label(__('admin.menus.actions.add_link'))
                            ->icon(Heroicon::Plus)
                            ->color('gray')
                            ->visible(self::canEdit())
                            ->modalHeading(__('admin.menus.actions.add_link'))
                            ->modalSubmitActionLabel(__('admin.menus.actions.add'))
                            ->schema($this->linkSchema())
                            ->action(function (array $data) use ($menu): void {
                                $fits = $menu !== NavigationMenus::MOBILE_BAR
                                    || $this->usedMobileBarSlots($this->data[$menu] ?? []) < NavigationMenus::MOBILE_BAR_SLOTS;
                                $this->data[$menu][(string) Str::uuid()] = [...$this->formItemFromLink($data), 'enabled' => $fits];
                            }),
                        $hasSeparators ? Action::make('addSeparator_'.$menu)
                            ->label(__('admin.menus.actions.add_separator'))
                            ->icon(Heroicon::Minus)
                            ->color('gray')
                            ->visible(self::canEdit())
                            ->action(fn () => $this->data[$menu][(string) Str::uuid()] = $this->formItem([
                                'type' => MenuItem::TYPE_SEPARATOR, 'enabled' => true,
                            ])) : null,
                    ]))),
                ])->columnSpan(['default' => 1, 'lg' => 2]),
                Group::make([
                    Section::make(__('admin.menus.preview'))
                        ->compact()
                        ->schema(array_values(array_filter([
                            View::make('filament.pages.menus.preview')->viewData(fn (Get $get): array => [
                                'menu' => $menu,
                                'items' => $this->previewItems((array) $get($menu)),
                                'showLabels' => (bool) $get('mobile_menu_labels'),
                            ]),
                            $isBar ? Toggle::make('mobile_menu_labels')
                                ->label(__('admin.menus.fields.mobile_menu_labels'))
                                ->live() : null,
                            $isBar ? Text::make(fn (Get $get): string => __('admin.menus.hints.mobile_bar', [
                                'used' => $this->usedMobileBarSlots((array) $get($menu)),
                                'count' => NavigationMenus::MOBILE_BAR_SLOTS,
                            ])) : null,
                            $hasSeparators ? Text::make(__('admin.menus.hints.more')) : null,
                        ]))),
                    Actions::make([
                        // One save for the whole page, repeated per tab so it is always next to the preview.
                        Action::make('save_'.$menu)
                            ->label(__('admin.menus.actions.save'))
                            ->keyBindings($isBar ? ['mod+s'] : [])
                            ->visible(self::canEdit())
                            ->action(fn () => $this->save()),
                        Action::make('reset_'.$menu)
                            ->label(__('admin.menus.actions.reset'))
                            ->color('gray')
                            ->visible(self::canEdit())
                            ->requiresConfirmation()
                            ->modalDescription(__('admin.menus.hints.reset'))
                            ->action(fn () => $this->resetMenu($menu)),
                    ]),
                ])->columnSpan(1)->extraAttributes(['class' => 'admin-menus-side']),
            ]),
        ]);
    }

    private function itemsRepeater(string $menu): Repeater
    {
        $isType = fn (Repeater $component, array $arguments, array $types): bool => in_array(
            $component->getRawItemState($arguments['item'])['type'] ?? null,
            $types,
            true,
        );

        return Repeater::make($menu)
            ->hiddenLabel()
            ->table([
                TableColumn::make(__('admin.menus.fields.item'))->alignment(Alignment::Start),
                TableColumn::make(__('admin.menus.fields.shown'))->width('6rem'),
            ])
            ->compact()
            ->extraAttributes(['class' => 'admin-menus-list'])
            ->schema([
                Hidden::make('type'),
                Hidden::make('key'),
                Hidden::make('label'),
                Hidden::make('icon'),
                Hidden::make('public_page_id'),
                Hidden::make('url'),
                Hidden::make('open_in_new_tab'),
                Text::make(fn (Get $get): HtmlString => new HtmlString(view('filament.pages.menus.item', [
                    'item' => $this->describeItem($menu, $this->entryFromFormItem([
                        'type' => $get('type'), 'key' => $get('key'), 'label' => $get('label'), 'icon' => $get('icon'),
                    ])),
                    'isOff' => !$get('enabled') && $get('type') !== MenuItem::TYPE_SEPARATOR,
                ])->render())),
                Toggle::make('enabled')
                    ->hiddenLabel()
                    ->live()
                    ->visible(fn (Get $get): bool => $get('type') !== MenuItem::TYPE_SEPARATOR)
                    ->disabled(fn (Get $get): bool => NavigationMenus::isLocked($menu, (string) $get('key'))),
            ])
            ->reorderable()
            ->deleteAction(fn (Action $action) => $action->visible(
                fn (Repeater $component, array $arguments): bool => $component->isDeletable()
                    && $isType($component, $arguments, [MenuItem::TYPE_LINK, MenuItem::TYPE_SEPARATOR]),
            ))
            ->extraItemActions([
                Action::make('editLink')
                    ->label(__('admin.menus.actions.edit_link'))
                    ->icon(Heroicon::PencilSquare)
                    ->visible(fn (Repeater $component, array $arguments): bool => self::canEdit()
                        && $isType($component, $arguments, [MenuItem::TYPE_LINK]))
                    ->modalHeading(__('admin.menus.actions.edit_link'))
                    ->schema($this->linkSchema())
                    ->fillForm(fn (Repeater $component, array $arguments): array => $this->linkFormData(
                        $component->getRawItemState($arguments['item']),
                    ))
                    ->action(function (Repeater $component, array $arguments, array $data): void {
                        $items = $component->getRawState() ?? [];
                        $items[$arguments['item']] = [...$items[$arguments['item']], ...$this->formItemFromLink($data)];
                        $component->rawState($items);
                    }),
            ])
            // Adding happens through the buttons under the list, so both "add" actions sit together.
            ->addable(false);
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    private function linkSchema(): array
    {
        $locales = LocalesServiceProvider::getAvailableLanguagesFallbackFirst();
        $fallback = config('app.fallback_locale', $locales[0] ?? 'en');

        return [
            Tabs::make('labels')->tabs(array_map(
                fn (string $locale): Tab => Tab::make(strtoupper($locale))->schema([
                    TextInput::make("label.$locale")
                        ->label(__('admin.menus.fields.label'))
                        ->required($locale === $fallback)
                        ->maxLength(60),
                ]),
                $locales,
            )),
            Select::make('icon')
                ->label(__('admin.menus.fields.icon'))
                ->options($this->iconOptions())
                ->allowHtml()
                ->native(false)
                ->searchable()
                ->default('link-outline')
                ->required(),
            Radio::make('destination')
                ->label(__('admin.menus.fields.destination'))
                ->options([
                    'url' => __('admin.menus.fields.destination_url'),
                    'page' => __('admin.menus.fields.destination_page'),
                ])
                ->default('url')
                ->inline()
                ->live()
                ->required(),
            TextInput::make('url')
                ->label(__('admin.menus.fields.url'))
                ->placeholder('https://')
                ->maxLength(2048)
                ->rules(['url:http,https'])
                ->required(fn (Get $get): bool => $get('destination') !== 'page')
                ->visible(fn (Get $get): bool => $get('destination') !== 'page'),
            Toggle::make('open_in_new_tab')
                ->label(__('admin.menus.fields.open_in_new_tab'))
                ->visible(fn (Get $get): bool => $get('destination') !== 'page'),
            Select::make('public_page_id')
                ->label(__('admin.menus.fields.public_page'))
                ->options(fn (): array => PublicPage::query()->orderBy('page_order')->get()
                    ->mapWithKeys(fn (PublicPage $page): array => [$page->id => $page->translated('title') ?: $page->slug])
                    ->all())
                ->native(false)
                ->required(fn (Get $get): bool => $get('destination') === 'page')
                ->visible(fn (Get $get): bool => $get('destination') === 'page'),
        ];
    }

    /** @return array<string, mixed> */
    private function savedState(): array
    {
        $builder = app(NavigationMenuBuilder::class);
        $state = ['mobile_menu_labels' => (bool) getSetting('site.mobile_menu_labels')];
        foreach (NavigationMenus::menus() as $menu) {
            $state[$menu] = $this->formItems($builder->layout($menu));
        }

        return $state;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return array<string, array<string, mixed>>
     */
    private function formItems(array $entries): array
    {
        $items = [];
        foreach ($entries as $entry) {
            $items[(string) Str::uuid()] = $this->formItem($entry);
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function formItem(array $entry): array
    {
        return [
            'type' => $entry['type'],
            'key' => $entry['key'] ?? null,
            'enabled' => (bool) ($entry['enabled'] ?? true),
            // A hidden input carries one value, so the per-language labels travel as JSON.
            'label' => json_encode((object) ($entry['label'] ?? [])),
            'icon' => $entry['icon'] ?? null,
            'public_page_id' => $entry['public_page_id'] ?? null,
            'url' => $entry['url'] ?? null,
            'open_in_new_tab' => (bool) ($entry['open_in_new_tab'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function entryFromFormItem(array $item): array
    {
        $label = json_decode((string) ($item['label'] ?? ''), true);

        return [
            ...$item,
            'label' => is_array($label) ? $label : [],
            // Locked and separator rows have no editable switch; the builder decides for them.
            'enabled' => (bool) ($item['enabled'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function formItemFromLink(array $data): array
    {
        $isPage = ($data['destination'] ?? null) === 'page';

        return [
            'type' => MenuItem::TYPE_LINK,
            'key' => null,
            'label' => json_encode((object) array_filter((array) ($data['label'] ?? []), 'filled')),
            'icon' => $data['icon'] ?? 'link-outline',
            'public_page_id' => $isPage ? ($data['public_page_id'] ?? null) : null,
            'url' => $isPage ? null : ($data['url'] ?? null),
            'open_in_new_tab' => !$isPage && ($data['open_in_new_tab'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function linkFormData(array $item): array
    {
        $entry = $this->entryFromFormItem($item);

        return [
            'label' => $entry['label'],
            'icon' => $entry['icon'] ?: 'link-outline',
            'destination' => filled($entry['public_page_id'] ?? null) ? 'page' : 'url',
            'public_page_id' => $entry['public_page_id'] ?? null,
            'url' => $entry['url'] ?? null,
            'open_in_new_tab' => (bool) ($entry['open_in_new_tab'] ?? false),
        ];
    }

    /** @param  array<string|int, array<string, mixed>>  $items */
    private function usedMobileBarSlots(array $items): int
    {
        return count(array_filter($items, fn (array $item): bool => (bool) ($item['enabled'] ?? false)
            && ($item['type'] ?? null) !== MenuItem::TYPE_SEPARATOR
            && NavigationMenus::countsTowardMobileBar((string) ($item['key'] ?? ''))));
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{label: string, icon: ?string, tag: ?string}
     */
    private function describeItem(string $menu, array $entry): array
    {
        if ($entry['type'] === MenuItem::TYPE_SEPARATOR) {
            return ['label' => __('admin.menus.items.separator'), 'icon' => null, 'tag' => null];
        }
        if ($entry['type'] === MenuItem::TYPE_LINK) {
            $label = $entry['label'][config('app.fallback_locale', 'en')] ?? (string) (array_values($entry['label'])[0] ?? '');

            return [
                'label' => $label !== '' ? $label : __('admin.menus.items.link'),
                'icon' => $this->iconName((string) $entry['icon']),
                'tag' => __('admin.menus.items.link'),
            ];
        }
        $key = (string) $entry['key'];

        return [
            'label' => NavigationMenus::has($key) ? NavigationMenus::adminLabel($key) : $key,
            'icon' => $this->iconName(NavigationMenus::icon($key)),
            'tag' => match (true) {
                $key === 'login' => __('admin.menus.items.guests'),
                NavigationMenus::isLocked($menu, $key) => __('admin.menus.items.locked'),
                default => null,
            },
        ];
    }

    /**
     * @param  array<string|int, array<string, mixed>>  $items
     * @return list<array{label: string, icon: ?string, separator: bool}>
     */
    private function previewItems(array $items): array
    {
        $preview = [];
        foreach ($items as $item) {
            $entry = $this->entryFromFormItem($item);
            // Guests see a different, shorter menu; the preview shows the signed-in one.
            if (!$entry['enabled'] || ($entry['key'] ?? null) === 'login') {
                continue;
            }
            $described = $this->describeItem('', $entry);
            $preview[] = [
                'label' => $described['label'],
                'icon' => $described['icon'],
                'separator' => $entry['type'] === MenuItem::TYPE_SEPARATOR,
            ];
        }

        return $preview;
    }

    /** @return array<string, string> */
    private function iconOptions(): array
    {
        $options = [];
        foreach (self::LINK_ICONS as $name) {
            $options[$name.'-outline'] = '<span class="admin-menus-icon-option">'
                .IconsServiceProvider::readSvgContent($this->iconName($name.'-outline'))
                .e(Str::headline($name)).'</span>';
        }

        return $options;
    }

    /** A name the shared icon partial can render; it fails on unknown icons. */
    private function iconName(string $icon): string
    {
        return preg_match('/^[a-z0-9-]+$/', $icon) && is_file(public_path("libs/ionicons/dist/svg/{$icon}.svg"))
            ? $icon
            : 'link-outline';
    }
}
