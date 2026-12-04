<?php

namespace App\Filament\Pages\Settings;

use App\Settings\StreamsSettings;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use BackedEnum;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ManageStreamsSettings extends SettingsPage
{
    use HasPageShield;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-video-camera';

    protected static ?string $slug = 'settings/streams';

    protected static string $settings = StreamsSettings::class;

    protected static ?string $title = 'Streams Settings';

    private const PUSHR_QUALITIES = ['360p', '480p', '576p', '720p', '1080p'];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['pushr_qualities'] = array_values(array_filter(
            self::PUSHR_QUALITIES,
            fn (string $quality): bool => (bool) ($data['pushr_allow_'.$quality] ?? false),
        ));

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // The list is hidden for other drivers and then absent, so saved qualities survive a driver switch.
        if (array_key_exists('pushr_qualities', $data)) {
            foreach (self::PUSHR_QUALITIES as $quality) {
                $data['pushr_allow_'.$quality] = in_array($quality, (array) $data['pushr_qualities'], true);
            }
        }
        unset($data['pushr_qualities']);

        return $data;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('streaming_driver')
                        ->label('Streaming driver')
                        ->options([
                            'none' => 'None',
                            'pushr' => 'Pushr',
                            'livekit' => 'LiveKit',
                        ])
                        ->default('none')
                        ->required()
                        ->reactive()
                        ->placeholder('Select a driver')
                        ->helperText("Select which streaming driver to use.")
                        ->columnSpanFull(),

                    // === Pushr ===
                    TextInput::make('pushr_key')->label('API key')
                        ->visible(fn ($get) => $get('streaming_driver') === 'pushr')
                        ->helperText("The PushrCDN API Key.")->required()
                        ->password()
                        ->revealable()
                        ->autocomplete('new-password'),
                    TextInput::make('pushr_zone_id')->label('Zone ID')
                        ->visible(fn ($get) => $get('streaming_driver') === 'pushr')
                        ->helperText("The PushrCDN Zone (bucket) ID.")->required(),
                    Select::make('pushr_encoder')
                        ->label('Encoder region')
                        ->options([
                            'eu' => 'eu (Europe)',
                        ])
                        ->helperText("Pushr stream encoder. For now, only `eu` (Europe) is available.")
                        ->required()
                        ->visible(fn ($get) => $get('streaming_driver') === 'pushr')
                        ->default('eu')->columnSpanFull(),

                    // One list for the five Pushr renditions; each still saves to its own pushr_allow_* setting.
                    CheckboxList::make('pushr_qualities')
                        ->label(__('Transcoded qualities'))
                        ->options(array_combine(self::PUSHR_QUALITIES, self::PUSHR_QUALITIES))
                        ->columns(5)
                        ->helperText(__('Viewers can switch between the selected qualities. Pushr bills each one per streaming hour.'))
                        ->visible(fn ($get) => $get('streaming_driver') === 'pushr')
                        ->columnSpanFull(),
                    Toggle::make('pushr_allow_mux')
                        ->label('Enable MUX')
                        ->helperText(__('Also delivers the original stream as-is, up to 4K.'))
                        ->visible(fn ($get) => $get('streaming_driver') === 'pushr'),
                    Toggle::make('pushr_allow_dvr')
                        ->label('Enable VODs')
                        ->helperText(__('Records each live stream so it can be watched again after it ends.'))
                        ->visible(fn ($get) => $get('streaming_driver') === 'pushr'),

                    // === LiveKit ===
                    TextInput::make('livekit_api_key')->label('API key')->visible(fn ($get) => $get('streaming_driver') === 'livekit')->required(),
                    TextInput::make('livekit_api_secret')
                        ->label('API secret')
                        ->visible(fn ($get) => $get('streaming_driver') === 'livekit')
                        ->required()
                        ->password()
                        ->revealable()
                        ->autocomplete('new-password'),
                    TextInput::make('livekit_ws_url')->label('WS URL')->helperText(__('Starts with wss://, from your LiveKit project.'))->visible(fn ($get) => $get('streaming_driver') === 'livekit')->required(),

                    Toggle::make('allow_free_streams')
                        ->label('Allow free streams')
                        ->helperText('If disabled, PPV only streams will be allowed.')
                        ->visible(fn ($get) => in_array($get('streaming_driver'), ['pushr', 'livekit'])),

                    TextInput::make('max_live_duration')
                        ->label('Max live stream duration')
                        ->numeric()
                        ->minValue(1)
                        ->suffix('hours')
                        ->helperText('Maximum duration allowed for a live stream.')
                        ->visible(fn ($get) => in_array($get('streaming_driver'), ['pushr', 'livekit']))
                        ->columnSpanFull()
                        ->required(),

                ]),
        ]);
    }
}
