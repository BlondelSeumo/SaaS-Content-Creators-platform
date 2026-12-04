<?php

use App\Support\MigrationSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\LaravelSettings\Migrations\SettingsMigration;
use Spatie\LaravelSettings\Support\SettingsCacheFactory;

return new class extends SettingsMigration {
    public $withinTransaction = false;

    public function up(): void
    {
        $this->upgradePublicPageRoles();
        $this->upgradeReferralCommissions();
        $this->upgradeYearInReview();
        $this->upgradeAiMediaGenerations();
        $this->upgradeAiModels();
        $this->upgradeAgeGate();
        $this->upgradeTwoFactorMode();
        $this->upgradeGiphyKey();
        $this->upgradeVizzionPay();
        $this->clearCaches();
    }

    public function down(): void
    {
        $this->downgradeVizzionPay();
        $this->downgradeGiphyKey();
        $this->downgradeTwoFactorMode();
        $this->downgradeAgeGate();
        $this->downgradeAiModels();
        $this->downgradeAiMediaGenerations();
        $this->downgradeYearInReview();
        $this->downgradeReferralCommissions();
        $this->downgradePublicPageRoles();
        $this->clearSettingsCaches();
    }

    /** @return array<string, string> Role column => slug the page was previously resolved by. */
    private function publicPageRoles(): array
    {
        return ['is_help' => 'help', 'is_creator_agreement' => 'creator-agreement'];
    }

    // Help and Creator Agreement links resolve by page role instead of a fixed slug.
    private function upgradePublicPageRoles(): void
    {
        // New columns go before the timestamps, after the last column of the original table.
        $after = 'content';
        foreach ($this->publicPageRoles() as $column => $slug) {
            if (!MigrationSchema::hasColumn('public_pages', $column)) {
                Schema::table('public_pages', fn (Blueprint $table) => $table->boolean($column)->default(false)->after($after));
            }
            $after = $column;
            // Retries keep an assigned role; only an unassigned role adopts the legacy slug.
            if (!DB::table('public_pages')->where($column, true)->exists()) {
                DB::table('public_pages')->where('slug', $slug)->update([$column => true]);
            }
        }
    }

    // Pages keep their slugs, which the older release resolves Help and Creator Agreement by.
    private function downgradePublicPageRoles(): void
    {
        MigrationSchema::dropColumns('public_pages', array_keys($this->publicPageRoles()));
    }

    // Referral commission models: payment completion keys, reward snapshots and the earnings default.
    private function upgradeReferralCommissions(): void
    {
        $this->upgradeTransactions();
        $this->upgradeRewards();
        $this->retainRewardsAfterDeletion();
        $this->baselineSettledPayments();
        if (!$this->migrator->exists('payments.referrals_commission_model')) {
            $this->migrator->add('payments.referrals_commission_model', 'earnings');
        }
    }

    // Reward rows keep their original amounts; the v13.1 snapshot, reversal and completion fields are removed.
    private function downgradeReferralCommissions(): void
    {
        $this->migrator->deleteIfExists('payments.referrals_commission_model');
        $this->setRewardDeleteRule('cascade');
        MigrationSchema::dropColumns(
            'rewards',
            ['generation_key', 'commission_percentage', 'commission_base_amount', 'currency', 'reversed_amount', 'reversed_at'],
            ['reward_generation_key_unique'],
        );
        MigrationSchema::dropColumns('transactions', ['financial_completed_at', 'financial_completion_key'], ['tx_financial_completion_key_unique']);
    }

    // Year in review: private yearly recap snapshots and their Users settings, off by default.
    private function upgradeYearInReview(): void
    {
        if (!MigrationSchema::hasTable('year_in_reviews')) {
            Schema::create('year_in_reviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->longText('data');
                $table->timestamps();
                $table->unique(['user_id', 'year']);
            });
        }
        // Missing-only, so saved values and frozen reporting periods survive a retry.
        foreach ($this->yearInReviewSettings() as $key => $value) {
            if (!$this->migrator->exists($key)) {
                $this->migrator->add($key, $value);
            }
        }
    }

    // v13.0 has no place for saved recaps or frozen reporting periods; they are removed.
    private function downgradeYearInReview(): void
    {
        Schema::dropIfExists('year_in_reviews');
        foreach (array_keys($this->yearInReviewSettings()) as $key) {
            $this->migrator->deleteIfExists($key);
        }
    }

    /** @return array<string, mixed> */
    private function yearInReviewSettings(): array
    {
        return [
            'profiles.year_in_review_enabled' => false,
            'profiles.year_in_review_audience' => 'everyone',
            'profiles.year_in_review_include_earnings' => true,
            'profiles.year_in_review_cutoff' => '11-30',
            'profiles.year_in_review_release' => '12-01',
            'profiles.year_in_review_until' => '01-31',
            'profiles.year_in_review_periods' => [],
            'profiles.year_in_review_sound_id' => null,
        ];
    }

    // AI image/video generation requests, recoverable by cron and queue workers.
    private function upgradeAiMediaGenerations(): void
    {
        if (!MigrationSchema::hasTable('ai_media_generations')) {
            Schema::create('ai_media_generations', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('request_key', 64);
                $table->string('type', 10);
                $table->string('area', 16);
                $table->string('provider', 32)->default('xai');
                $table->string('model', 128);
                $table->longText('prompt');
                $table->longText('options');
                $table->uuid('reference_id')->nullable();
                $table->string('reference_fingerprint', 64)->nullable();
                $table->string('provider_request_id', 191)->nullable();
                $table->text('result_url')->nullable();
                $table->uuid('attachment_id')->nullable();
                $table->string('status', 24);
                $table->boolean('quota_reserved')->default(true);
                $table->string('lease_token', 40)->nullable();
                $table->timestamp('lease_until')->nullable();
                $table->timestamp('next_check_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->string('error_code', 64)->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'request_key'], 'ai_media_user_request_unique');
                $table->index(['user_id', 'type', 'created_at'], 'ai_media_user_quota_idx');
                $table->index(['status', 'next_check_at'], 'ai_media_due_idx');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('reference_id')->references('id')->on('attachments')->nullOnDelete();
                $table->foreign('attachment_id')->references('id')->on('attachments')->nullOnDelete();
            });
        }
        // Missing-only, so saved AI media settings survive a retry.
        foreach ($this->aiMediaSettings() as $key => $value) {
            if (!$this->migrator->exists($key)) {
                $this->migrator->add($key, $value);
            }
        }
    }

    // v13.0 has no place for generation requests or their settings; generated
    // media is an ordinary vault attachment and stays with its owner.
    private function downgradeAiMediaGenerations(): void
    {
        Schema::dropIfExists('ai_media_generations');
        foreach (array_keys($this->aiMediaSettings()) as $key) {
            $this->migrator->deleteIfExists($key);
        }
    }

    // AI models: saved models the provider has shut down move to that provider's current default.
    // `ai.text_temperature` is no longer read but stays stored, so a rollback finds it unchanged.
    private function upgradeAiModels(): void
    {
        foreach (['ai.text_model', 'ai.image_model'] as $key) {
            if ($this->migrator->exists($key)) {
                $this->migrator->update($key, fn ($model) => is_string($model) ? $this->currentAiModel($model) : $model);
            }
        }
    }

    // Nothing to reverse: a shut-down model cannot be restored usefully, and v13.0 accepts the current IDs.
    private function downgradeAiModels(): void
    {
    }

    // Shut down or retiring by December 2026, per the providers' deprecation pages (checked 10 November 2026).
    private function currentAiModel(string $model): string
    {
        if (str_starts_with($model, 'imagen-')) return 'gemini-3.1-flash-image';

        return [
            'dall-e-2' => 'gpt-image-2.6-flare',
            'dall-e-3' => 'gpt-image-2.6-flare',
            'gpt-image-1' => 'gpt-image-2.6-flare',
            'gpt-image-1-mini' => 'gpt-image-2.6-flare',
            'gpt-5' => 'gpt-6.1-sol',
            'gpt-5-mini' => 'gpt-6.1-terra',
            'gemini-2.0-flash' => 'gemini-3.6-flash',
            'gemini-2.0-flash-lite' => 'gemini-3.5-flash-lite',
            'gemini-3-pro-preview' => 'gemini-3.6-flash',
            'gemini-3.1-flash-lite-preview' => 'gemini-3.1-flash-lite',
        ][$model] ?? $model;
    }

    /** @return array<string, mixed> */
    private function aiMediaSettings(): array
    {
        return [
            'ai.media_generation_enabled' => false,
            'ai.media_generation_areas' => ['post', 'message', 'story', 'reel'],
            'ai.media_image_model' => 'grok-imagine-image-2.0',
            'ai.media_video_model' => 'grok-imagine-video-1.5-lite',
            'ai.media_daily_image_limit' => 10,
            'ai.media_daily_video_limit' => 1,
            'ai.media_max_active' => 1,
        ];
    }

    /** @return list<string> Flags the age gate driver replaced. */
    private function legacyAgeGateFlags(): array
    {
        return ['compliance.enable_age_verification_dialog', 'compliance.age_gate_enabled', 'compliance.age_gate_mode'];
    }

    // Age gate: the driver is the one saved choice. A site still running on the older flags keeps its gate.
    private function upgradeAgeGate(): void
    {
        $driver = $this->savedSetting('compliance.age_gate_driver');
        if (!in_array($driver, ['built_in', 'ageverif_checker', 'ageverif_oauth'], true)) {
            $driver = match (true) {
                (bool) $this->savedSetting('compliance.age_gate_enabled') => $this->savedSetting('compliance.age_gate_mode') === 'oauth' ? 'ageverif_oauth' : 'ageverif_checker',
                (bool) $this->savedSetting('compliance.enable_age_verification_dialog') => 'built_in',
                default => 'none',
            };
            $this->migrator->exists('compliance.age_gate_driver')
                ? $this->migrator->update('compliance.age_gate_driver', fn () => $driver)
                : $this->migrator->add('compliance.age_gate_driver', $driver);
        }
        foreach ($this->legacyAgeGateFlags() as $key) {
            $this->migrator->deleteIfExists($key);
        }
    }

    // v13.0 requires the flags and reads them as fallbacks; they are rebuilt from the driver, so nothing is lost.
    private function downgradeAgeGate(): void
    {
        $driver = $this->savedSetting('compliance.age_gate_driver');
        $flags = [
            $driver === 'built_in',
            in_array($driver, ['ageverif_checker', 'ageverif_oauth'], true),
            $driver === 'ageverif_oauth' ? 'oauth' : 'checker',
        ];
        foreach (array_combine($this->legacyAgeGateFlags(), $flags) as $key => $value) {
            if (!$this->migrator->exists($key)) {
                $this->migrator->add($key, $value);
            }
        }
    }

    /** @return list<string> Toggles the two-factor mode replaced. */
    private function legacyTwoFactorToggles(): array
    {
        return ['security.enable_2fa', 'security.default_2fa_on_register', 'security.allow_users_2fa_switch'];
    }

    // Email 2FA: one mode replaces three toggles. A saved mode is kept on retry.
    private function upgradeTwoFactorMode(): void
    {
        if (!$this->migrator->exists('security.two_factor_mode')) {
            [$enabled, $newUsers, $switchable] = array_map(fn (string $key) => (bool) $this->savedSetting($key), $this->legacyTwoFactorToggles());
            $this->migrator->add('security.two_factor_mode', match (true) {
                !$enabled => 'off',
                // Only "on for new users and locked" becomes required, which now also covers accounts that had 2FA off.
                !$switchable && $newUsers => 'required',
                // "Off for new users and locked" had no way to turn 2FA on; users get the switch back rather than a forced code.
                !$newUsers => 'optional',
                default => 'default_on',
            });
        }
        foreach ($this->legacyTwoFactorToggles() as $key) {
            $this->migrator->deleteIfExists($key);
        }
    }

    // v13.0 requires the toggles. With 2FA off, the two saved sub-toggles are not known and return to their defaults.
    private function downgradeTwoFactorMode(): void
    {
        $mode = $this->savedSetting('security.two_factor_mode');
        $toggles = [$mode !== null && $mode !== 'off', in_array($mode, ['default_on', 'required'], true), $mode !== 'required'];
        foreach (array_combine($this->legacyTwoFactorToggles(), $toggles) as $key => $value) {
            if (!$this->migrator->exists($key)) {
                $this->migrator->add($key, $value);
            }
        }
        $this->migrator->deleteIfExists('security.two_factor_mode');
    }

    /** @return list<string> Per-area GIPHY keys, in the order the single key is taken from. */
    private function legacyGiphyKeys(): array
    {
        return ['media.gif_giphy_messenger_key', 'media.gif_giphy_post_comments_key', 'media.gif_giphy_reel_comments_key'];
    }

    // GIF picker: one GIPHY key serves every area. The first saved per-area key is kept; a saved single key wins on retry.
    private function upgradeGiphyKey(): void
    {
        if (!$this->migrator->exists('media.gif_giphy_key')) {
            $saved = array_filter(array_map(fn (string $key) => $this->savedSetting($key), $this->legacyGiphyKeys()), 'filled');
            $this->migrator->add('media.gif_giphy_key', array_values($saved)[0] ?? null);
        }
        foreach ($this->legacyGiphyKeys() as $key) {
            $this->migrator->deleteIfExists($key);
        }
    }

    // v13.0 reads a key per area; each gets the single key. Different per-area keys saved before the upgrade are not kept.
    private function downgradeGiphyKey(): void
    {
        $saved = $this->savedSetting('media.gif_giphy_key');
        foreach ($this->legacyGiphyKeys() as $key) {
            if (!$this->migrator->exists($key)) {
                $this->migrator->add($key, $saved);
            }
        }
        $this->migrator->deleteIfExists('media.gif_giphy_key');
    }

    // The settings migrator has no reader; an unchanged update hands back the saved value.
    private function savedSetting(string $key): mixed
    {
        $saved = null;
        if ($this->migrator->exists($key)) {
            $this->migrator->update($key, function ($value) use (&$saved) {
                return $saved = $value;
            });
        }

        return $saved;
    }

    // VizzionPay: one-time Pix payments, off by default. Its settings, and the transaction columns for the provider's
    // payment identity, Pix code and bounded recovery. A retry keeps saved settings and existing payment state.
    private function upgradeVizzionPay(): void
    {
        foreach ($this->vizzionPaySettings() as $setting => $default) {
            if (!$this->migrator->exists($setting)) {
                $this->migrator->add($setting, $default);
            }
        }
        if (!MigrationSchema::hasTable('transactions')) {
            return;
        }
        foreach (['vizzionpay_payment_id', 'vizzionpay_reference', 'vizzionpay_provider_status'] as $column) {
            if (!MigrationSchema::hasColumn('transactions', $column)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->string($column, 191)->nullable());
            }
        }
        foreach (['vizzionpay_webhook_token', 'vizzionpay_pix_code'] as $column) {
            if (!MigrationSchema::hasColumn('transactions', $column)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->text($column)->nullable());
            }
        }
        foreach (['vizzionpay_expires_at', 'vizzionpay_last_checked_at'] as $column) {
            if (!MigrationSchema::hasColumn('transactions', $column)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->timestamp($column)->nullable());
            }
        }
        if (!MigrationSchema::hasColumn('transactions', 'vizzionpay_review_required')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->boolean('vizzionpay_review_required')->default(false));
        }
        if (!MigrationSchema::hasColumn('transactions', 'vizzionpay_reconcile_attempts')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->unsignedTinyInteger('vizzionpay_reconcile_attempts')->default(0));
        }
        // Separate index checks recover when an earlier attempt added a column but not its constraint.
        foreach (['vizzionpay_payment_id', 'vizzionpay_reference'] as $column) {
            if (!$this->hasIndex('transactions', $column.'_unique', true)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->unique($column, $column.'_unique'));
            }
        }
    }

    // v13.0 has no VizzionPay. Transactions keep their status, amount and provider; provider IDs, Pix codes and
    // recovery state are removed, so pending Pix payments can no longer be confirmed.
    private function downgradeVizzionPay(): void
    {
        foreach (array_keys($this->vizzionPaySettings()) as $setting) {
            $this->migrator->deleteIfExists($setting);
        }
        MigrationSchema::dropColumns('transactions', [
            'vizzionpay_payment_id', 'vizzionpay_reference', 'vizzionpay_provider_status', 'vizzionpay_webhook_token',
            'vizzionpay_pix_code', 'vizzionpay_expires_at', 'vizzionpay_last_checked_at', 'vizzionpay_review_required',
            'vizzionpay_reconcile_attempts',
        ], ['vizzionpay_payment_id_unique', 'vizzionpay_reference_unique']);
    }

    /** @return array<string, bool|null> */
    private function vizzionPaySettings(): array
    {
        return [
            'payments.vizzionpay_enabled' => false,
            'payments.vizzionpay_public_key' => null,
            'payments.vizzionpay_secret_key' => null,
            'payments.vizzionpay_phone_required' => true,
            'payments.vizzionpay_document_required' => true,
            'payments.vizzionpay_checkout_disabled' => false,
        ];
    }

    private function clearCaches(): void
    {
        $this->clearSettingsCaches();
        // CLI upgrades do not run the browser updater's cache refresh; stale bundles would miss new frontend code.
        if (Artisan::call('minify:clear', ['--type' => 'all']) !== 0) {
            throw new RuntimeException('The v13.1.0 upgrade was applied, but clearing frontend assets failed. Resolve the cache error and rerun the upgrade.');
        }
    }

    private function clearSettingsCaches(): void
    {
        // The browser updater needs the cache factory; the settings command is console-only.
        foreach (app(SettingsCacheFactory::class)->all() as $cache) {
            $cache->clear();
        }
    }

    private function upgradeTransactions(): void
    {
        // New columns go before the timestamps, after the last column of the original table.
        if (!MigrationSchema::hasColumn('transactions', 'financial_completed_at')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->timestamp('financial_completed_at')->nullable()->after('taxes'));
        }
        if (!MigrationSchema::hasColumn('transactions', 'financial_completion_key')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->string('financial_completion_key', 191)->nullable()->after('financial_completed_at'));
        }
        if (!$this->hasIndex('transactions', 'tx_financial_completion_key_unique', true)) {
            Schema::table('transactions', fn (Blueprint $table) => $table->unique('financial_completion_key', 'tx_financial_completion_key_unique'));
        }
    }

    private function upgradeRewards(): void
    {
        // New columns go before the timestamps, after the last column of the original table.
        if (!MigrationSchema::hasColumn('rewards', 'generation_key')) {
            Schema::table('rewards', fn (Blueprint $table) => $table->string('generation_key', 191)->nullable()->after('reward_type'));
        }
        if (!$this->hasIndex('rewards', 'reward_generation_key_unique', true)) {
            Schema::table('rewards', fn (Blueprint $table) => $table->unique('generation_key', 'reward_generation_key_unique'));
        }
        if (!MigrationSchema::hasColumn('rewards', 'commission_percentage')) {
            Schema::table('rewards', fn (Blueprint $table) => $table->decimal('commission_percentage', 14, 4)->nullable()->after('generation_key'));
        }
        if (!MigrationSchema::hasColumn('rewards', 'commission_base_amount')) {
            Schema::table('rewards', fn (Blueprint $table) => $table->decimal('commission_base_amount', 14, 2)->nullable()->after('commission_percentage'));
        }
        if (!MigrationSchema::hasColumn('rewards', 'currency')) {
            Schema::table('rewards', fn (Blueprint $table) => $table->string('currency', 10)->nullable()->after('commission_base_amount'));
        }
        if (!MigrationSchema::hasColumn('rewards', 'reversed_amount')) {
            Schema::table('rewards', fn (Blueprint $table) => $table->decimal('reversed_amount', 14, 2)->default(0)->after('currency'));
        }
        if (!MigrationSchema::hasColumn('rewards', 'reversed_at')) {
            Schema::table('rewards', fn (Blueprint $table) => $table->timestamp('reversed_at')->nullable()->after('reversed_amount'));
        }
    }

    /** Rewards are financial evidence: deleting a user, payment or referral link clears the reference instead. */
    private function retainRewardsAfterDeletion(): void
    {
        $this->setRewardDeleteRule('set null');
    }

    /** The rollback restores the original cascading keys with the same replacement. */
    private function setRewardDeleteRule(string $rule): void
    {
        $prefix = DB::connection()->getTablePrefix();
        foreach (['from_user_id' => 'users', 'to_user_id' => 'users', 'transaction_id' => 'transactions', 'referral_code_usage_id' => 'referral_code_usages'] as $column => $target) {
            if (!MigrationSchema::hasColumn('rewards', $column)) {
                continue;
            }
            // Installations without an enforced key have no rule to replace; adding one could fail on orphans.
            $foreignKeys = $this->rewardForeignKeys($column, $target);
            if ($foreignKeys === [] || array_diff(array_column($foreignKeys, 'on_delete'), [$rule]) === []) {
                continue;
            }
            foreach ($foreignKeys as $foreignKey) {
                Schema::table('rewards', fn (Blueprint $table) => $table->dropForeign($foreignKey['name'] ?? [$column]));
            }
            Schema::table('rewards', fn (Blueprint $table) => $table->foreign($column, $prefix.'rewards_'.$column.'_foreign')
                ->references('id')->on($target)->onDelete($rule));
        }
    }

    /** @return list<array{name: ?string, on_delete: string}> */
    private function rewardForeignKeys(string $column, string $target): array
    {
        $connection = DB::connection();
        $prefix = $connection->getTablePrefix();
        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $rows = DB::select(
                'SELECT kcu.constraint_name AS fk_name, rc.delete_rule AS delete_rule FROM information_schema.key_column_usage kcu'
                .' JOIN information_schema.referential_constraints rc ON rc.constraint_schema = kcu.constraint_schema AND rc.constraint_name = kcu.constraint_name'
                .' WHERE kcu.table_schema = DATABASE() AND kcu.table_name = ? AND kcu.column_name = ? AND kcu.referenced_table_name = ?',
                [$prefix.'rewards', $column, $prefix.$target]
            );

            // Metadata labels can be upper case depending on the server and PDO settings.
            return array_map(function (object $row): array {
                $row = array_change_key_case((array) $row, CASE_LOWER);

                return ['name' => (string) $row['fk_name'], 'on_delete' => strtolower((string) $row['delete_rule'])];
            }, $rows);
        }

        $matches = [];
        foreach (Schema::getForeignKeys('rewards') as $foreignKey) {
            if ($foreignKey['columns'] === [$column] && $foreignKey['foreign_table'] === $prefix.$target) {
                $matches[] = ['name' => $foreignKey['name'] ?: null, 'on_delete' => strtolower((string) $foreignKey['on_delete'])];
            }
        }

        return $matches;
    }

    /** Settled payments are never completed again, so they never earn a commission under the new rules. */
    private function baselineSettledPayments(): void
    {
        // Missing-only, so a rerun resumes an interrupted upgrade.
        DB::table('transactions')->whereIn('status', ['approved', 'refunded'])->whereNull('financial_completed_at')
            ->update(['financial_completed_at' => now()->format('Y-m-d H:i:s')]);
    }

    private function hasIndex(string $table, string $index, bool $unique = false): bool
    {
        $connection = DB::connection();
        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return Schema::hasIndex($table, $index, $unique ? 'unique' : null);
        }

        return DB::selectOne(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?'.($unique ? ' AND non_unique = 0' : '').' LIMIT 1',
            [$connection->getTablePrefix().$table, $index]
        ) !== null;
    }
};
