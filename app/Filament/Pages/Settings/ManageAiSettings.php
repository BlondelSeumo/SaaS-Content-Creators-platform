<?php

namespace App\Filament\Pages\Settings;

use App\Services\Ai\AiAdminOptions;
use App\Settings\AISettings;
use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManageAiSettings extends SettingsPage
{
    use HasPageShield;

    // Providers that authenticate with an API key; Ollama is self-hosted and needs none.
    protected const KEYED_PROVIDERS = [
        'openai' => 'OpenAI',
        'anthropic' => 'Anthropic',
        'deepseek' => 'DeepSeek',
        'google' => 'Google',
        'xai' => 'xAI',
    ];

    // Settings that decide which provider each switched-on feature uses.
    protected const ROUTING_FIELDS = [
        'text_enabled', 'text_provider', 'images_enabled', 'image_provider',
        'media_generation_enabled', 'media_daily_image_limit', 'media_daily_video_limit',
    ];

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?string $slug = 'settings/ai';

    protected static string $settings = AISettings::class;

    protected static ?string $title = 'AI Settings';

    public function getTitle(): string
    {
        return __('AI Settings');
    }

    // Each feature tab starts with its own switch; API keys are shared, so Providers shows what uses each one.
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('AI Settings')
                ->columnSpanFull()
                ->persistTabInQueryString('tab')
                ->tabs([
                    $this->writingTab(),
                    $this->profileImagesTab(),
                    $this->mediaGenerationTab(),
                    $this->providersTab(),
                ]),
        ]);
    }

    protected function writingTab(): Tabs\Tab
    {
        $options = app(AiAdminOptions::class);

        return $this->featureTab(__('Writing'), Toggle::make('text_enabled')
            ->label(__('Enable writing suggestions'))
            ->helperText(__('Suggest bios and post, stream and story text.')), [
                Select::make('text_provider')
                    ->label(__('Provider'))
                    ->options($options->getTextProviders())
                    ->default('openai')
                    ->live()
                    ->required()
                    ->afterStateUpdated(fn ($state, callable $set) => $set('text_model', $options->getDefaultTextModelForProvider((string) $state))),
                Select::make('text_model')
                    ->label(__('Model'))
                    ->options(fn ($get): array => $options->getTextModelsForProvider((string) $get('text_provider')))
                    ->searchable()
                    ->required(),
                $this->advanced([
                    TextInput::make('text_max_tokens')
                        ->label(__('Default output budget'))
                        ->numeric()
                        ->required()
                        ->suffix(__('tokens'))
                        ->helperText(__('Models that think before answering get at least 1,024 tokens.')),
                ]),
            ]);
    }

    protected function profileImagesTab(): Tabs\Tab
    {
        $options = app(AiAdminOptions::class);

        return $this->featureTab(__('Profile images'), Toggle::make('images_enabled')
            ->label(__('Enable profile images'))
            ->helperText(__('Members generate an avatar or cover from their profile settings and preview it before using it.')), [
                Select::make('image_provider')
                    ->label(__('Provider'))
                    ->options($options->getImageProviders())
                    ->default('openai')
                    ->live()
                    ->required()
                    ->afterStateUpdated(fn ($state, callable $set) => $set('image_model', $options->getDefaultImageModelForProvider((string) $state))),
                Select::make('image_model')
                    ->label(__('Model'))
                    ->options(fn ($get): array => $options->getImageModelsForProvider((string) $get('image_provider')))
                    ->searchable()
                    ->required(),
            ]);
    }

    protected function mediaGenerationTab(): Tabs\Tab
    {
        return $this->featureTab(__('Post media'), Toggle::make('media_generation_enabled')
            ->label(__('Enable post media'))
            ->helperText(__('Creators generate images and videos for posts, messages, stories and reels.')), [
                Placeholder::make('media_provider')
                    ->label(__('Provider'))
                    ->content(fn ($get): string => filled($get('xai_api_key'))
                        ? __('xAI, using the xAI API key under Providers.')
                        : __('xAI. Add the xAI API key under Providers.'))
                    ->columnSpanFull(),
                CheckboxList::make('media_generation_areas')
                    ->label(__('Available in'))
                    ->options([
                        'post' => __('Posts'),
                        'message' => __('Messenger'),
                        'story' => __('Stories'),
                        'reel' => __('Reels'),
                    ])
                    ->columns(4)
                    ->columnSpanFull(),
                $this->mediaType('image', __('Images'), __('0 turns images off.'), 1000),
                $this->mediaType('video', __('Videos'), __('0 turns videos off.'), 100),
                $this->advanced([
                    TextInput::make('media_max_active')
                        ->label(__('Requests in progress per creator'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(5)
                        ->required(),
                ]),
            ]);
    }

    protected function providersTab(): Tabs\Tab
    {
        $url = fn (string $provider, string $name, string $default) => TextInput::make($provider.'_base_url')
            ->label(__(':provider base URL', ['provider' => $name]))
            ->placeholder($default);

        return Tabs\Tab::make(__('Providers'))
            ->columns(2)
            ->schema([
                ...array_map(fn (string $provider) => TextInput::make($provider.'_api_key')
                    ->label(__(':provider API key', ['provider' => self::KEYED_PROVIDERS[$provider]]))
                    ->password()
                    ->revealable()
                    ->autocomplete('new-password')
                    ->helperText(function ($get) use ($provider): string {
                        $features = $this->featuresUsing($provider, $this->routingValues($get));

                        return $features
                            ? __('Used by :features.', ['features' => implode(', ', $features)])
                            : __('Not used by any enabled feature.');
                    }), array_keys(self::KEYED_PROVIDERS)),
                Section::make(__('Advanced'))
                    ->description(__('Change these only for a proxy or a self-hosted server.'))
                    ->collapsed()
                    ->compact()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        $url('openai', 'OpenAI', 'https://api.openai.com/v1'),
                        $url('anthropic', 'Anthropic', 'https://api.anthropic.com'),
                        $url('deepseek', 'DeepSeek', 'https://api.deepseek.com'),
                        $url('google', 'Google', 'https://generativelanguage.googleapis.com'),
                        $url('xai', 'xAI', 'https://api.x.ai/v1'),
                        $url('ollama', 'Ollama', 'http://127.0.0.1:11434')
                            ->helperText(__('For self-hosted Ollama servers. No API key is normally required.')),
                    ]),
            ]);
    }

    // Hidden settings are not saved, so switching a feature off keeps its stored configuration.
    protected function featureTab(string $label, Toggle $switch, array $settings): Tabs\Tab
    {
        $toggle = $switch->getName();

        return Tabs\Tab::make($label)
            ->badge(fn ($get): string => $get($toggle) ? __('On') : __('Off'))
            ->badgeColor(fn ($get): string => $get($toggle) ? 'success' : 'gray')
            ->schema([
                $switch->live(),
                Group::make($settings)
                    ->columns(2)
                    ->visible(fn ($get): bool => (bool) $get($toggle)),
            ]);
    }

    protected function advanced(array $fields): Section
    {
        return Section::make(__('Advanced'))
            ->collapsed()
            ->compact()
            ->columns(2)
            ->columnSpanFull()
            ->schema($fields);
    }

    // A daily allowance of 0 turns that media type off and leaves its saved model untouched.
    protected function mediaType(string $type, string $label, string $offHint, int $max): Fieldset
    {
        return Fieldset::make($label)
            ->columns(2)
            ->schema([
                Select::make('media_'.$type.'_model')
                    ->label(__('Model'))
                    ->options(fn (): array => app(AiAdminOptions::class)->getMediaModels($type))
                    ->searchable()
                    ->required()
                    ->disabled(fn ($get): bool => (int) $get('media_daily_'.$type.'_limit') < 1),
                TextInput::make('media_daily_'.$type.'_limit')
                    ->label(__('Per creator per day'))
                    ->helperText($offHint)
                    ->integer()
                    ->minValue(0)
                    ->maxValue($max)
                    ->required()
                    ->live(onBlur: true),
            ]);
    }

    protected function routingValues(callable $get): array
    {
        return array_combine(self::ROUTING_FIELDS, array_map(fn (string $field) => $get($field), self::ROUTING_FIELDS));
    }

    /** @return list<string> labels of the switched-on features that call the given provider */
    protected function featuresUsing(string $provider, array $values): array
    {
        $media = ($values['media_generation_enabled'] ?? false)
            && ((int) ($values['media_daily_image_limit'] ?? 0) > 0 || (int) ($values['media_daily_video_limit'] ?? 0) > 0);
        $features = [
            __('Writing suggestions') => ($values['text_enabled'] ?? false) ? ($values['text_provider'] ?? null) : null,
            __('Profile images') => ($values['images_enabled'] ?? false) ? ($values['image_provider'] ?? null) : null,
            __('Post media') => $media ? 'xai' : null,
        ];

        return array_keys(array_filter($features, fn ($used) => $used === $provider));
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $values = array_replace(app(AISettings::class)->toArray(), $data);
        $enabled = (bool) ($values['media_generation_enabled'] ?? false);
        $rules = [
            'media_generation_enabled' => ['boolean'],
            'media_generation_areas' => ['array', $enabled ? 'min:1' : 'min:0', 'max:4'],
            'media_generation_areas.*' => ['string', 'distinct', Rule::in(['post', 'message', 'story', 'reel'])],
            'media_daily_image_limit' => ['integer', 'min:0', 'max:1000'],
            'media_daily_video_limit' => ['integer', 'min:0', 'max:100'],
            'media_max_active' => ['integer', 'min:1', 'max:5'],
        ];
        $messages = [];
        foreach (self::KEYED_PROVIDERS as $provider => $name) {
            $features = $this->featuresUsing($provider, $values);
            $rules[$provider.'_api_key'] = [Rule::requiredIf($features !== []), 'nullable', 'string', 'max:2048'];
            $messages['data.'.$provider.'_api_key.required'] = __('Add the :provider API key, or turn off :features.', [
                'provider' => $name, 'features' => implode(', ', $features),
            ]);
        }
        foreach (['image', 'video'] as $type) {
            $active = $enabled && (int) ($values['media_daily_'.$type.'_limit'] ?? 0) > 0;
            $rules['media_'.$type.'_model'] = [
                'required', 'string', 'max:128',
                ...($active ? [Rule::in(array_keys((array) config('ai.media_models.'.$type, [])))] : []),
            ];
        }
        // Filament shows an error under a field only when it is keyed by the field's `data.` state path.
        $rules = array_combine(array_map(fn (string $key) => 'data.'.$key, array_keys($rules)), $rules);
        $validator = Validator::make(['data' => $values], $rules, $messages);
        if ($validator->fails()) {
            // Opens the tab holding the error (a key on Providers, say), as Filament does for field rules.
            $this->dispatch('form-validation-error', livewireId: $this->getId());

            throw new ValidationException($validator);
        }

        return $data;
    }
}
