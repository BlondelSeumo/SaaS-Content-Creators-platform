<?php

use App\Support\MigrationSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\LaravelSettings\Migrations\SettingsMigration;
use Spatie\LaravelSettings\Support\SettingsCacheFactory;

return new class extends SettingsMigration {
    public function up(): void
    {
        // Missing-only, so a saved minimum survives a retry. 1 keeps the previous behavior.
        if (!$this->migrator->exists('profiles.min_username_length')) {
            $this->migrator->add('profiles.min_username_length', 1);
        }
        $this->upgradeNavigationMenus();
        // Missing-only, so a saved format survives a retry. comma_dot (1,999.99) is how amounts were always shown.
        if (!$this->migrator->exists('payments.number_format')) {
            $this->migrator->add('payments.number_format', 'comma_dot');
        }
        // Missing-only, so a saved choice survives a retry. On is how tips always worked.
        if (!$this->migrator->exists('payments.tips_enabled')) {
            $this->migrator->add('payments.tips_enabled', true);
        }
        $this->clearSettingsCaches();
    }

    // v13.1 has no minimum username length; usernames are unchanged.
    public function down(): void
    {
        $this->downgradeNavigationMenus();
        // v13.1 always shows amounts as 1,999.99.
        $this->migrator->deleteIfExists('payments.number_format');
        // v13.1 always takes tips.
        $this->migrator->deleteIfExists('payments.tips_enabled');
        $this->migrator->deleteIfExists('profiles.min_username_length');
        $this->clearSettingsCaches();
    }

    // Admin > Site > Menus. No rows are added: an empty table renders the built-in menus unchanged.
    private function upgradeNavigationMenus(): void
    {
        if (!MigrationSchema::hasTable('menu_items')) {
            Schema::create('menu_items', function (Blueprint $table): void {
                $table->id();
                $table->string('menu', 32);
                $table->string('type', 16)->default('builtin');
                $table->string('item_key', 64)->nullable();
                $table->text('label')->nullable();
                $table->string('icon', 64)->nullable();
                $table->foreignId('public_page_id')->nullable()->constrained('public_pages')->cascadeOnDelete();
                $table->string('url', 2048)->nullable();
                $table->boolean('open_in_new_tab')->default(false);
                $table->unsignedInteger('position')->default(0);
                $table->boolean('enabled')->default(true);
                $table->timestamps();
                $table->index(['menu', 'position']);
            });
        }
        // Missing-only, so a saved choice survives a retry. Off keeps the icon-only mobile bar.
        if (!$this->migrator->exists('site.mobile_menu_labels')) {
            $this->migrator->add('site.mobile_menu_labels', false);
        }
    }

    // v13.1 has fixed menus; saved menu layouts and custom links are removed.
    private function downgradeNavigationMenus(): void
    {
        Schema::dropIfExists('menu_items');
        $this->migrator->deleteIfExists('site.mobile_menu_labels');
    }

    private function clearSettingsCaches(): void
    {
        // The browser updater needs the cache factory; the settings command is console-only.
        foreach (app(SettingsCacheFactory::class)->all() as $cache) {
            $cache->clear();
        }
    }
};
