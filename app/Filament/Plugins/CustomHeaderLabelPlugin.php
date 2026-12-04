<?php

namespace App\Filament\Plugins;

use App\Filament\Pages\Settings\ManageLicenseSettings;
use App\Providers\InstallerServiceProvider;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Illuminate\Support\Facades\View;

class CustomHeaderLabelPlugin implements Plugin
{
    public function getId(): string
    {
        return 'custom-header-label';
    }

    public function register(Panel $panel): void
    {
        $panel->renderHook('panels::global-search.before', fn () => View::make('filament.custom-header-label', $this->badge(
            // The License page has no menu entry; the badge is its way in for staff allowed to open it.
            ManageLicenseSettings::canAccess() ? ManageLicenseSettings::getUrl() : null,
        )));
    }

    public function boot(Panel $panel): void
    {
        // No-op
    }

    /** @return array{version: string, license: string, licensed: bool, label: string, support: ?string, supportExpired: bool, url: ?string} */
    public function badge(?string $url): array
    {
        $license = getLicenseType();
        $licensed = $license !== 'Unlicensed';
        $support = InstallerServiceProvider::getLicenseSupportStatus($licensed ? $this->savedLicense() : []);

        return [
            'version' => trim((string) file_get_contents(public_path('version'))),
            'license' => $license,
            'licensed' => $licensed,
            'label' => 'WhfgSnaf',
            'support' => match (true) {
                !$licensed => null,
                $support['active'] === true => $support['until']
                    ? __('Active until :date', ['date' => $support['until']->toFormattedDateString()])
                    : __('Active'),
                $support['active'] === false => __('Expired'),
                default => __('Support status unavailable'),
            },
            'supportExpired' => $licensed && $support['active'] === false,
            'url' => $url,
        ];
    }

    /** @return array<string, mixed> The activation response saved by the installer or the License page. */
    private function savedLicense(): array
    {
        $path = storage_path('app/installed');
        $saved = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($saved['data'] ?? null) ? $saved['data'] : [];
    }
}
