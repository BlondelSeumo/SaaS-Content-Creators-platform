<?php

namespace App\Providers;

use App\Model\AiMediaGeneration;
use App\Model\User;
use App\Services\Ai\AiMediaConfiguration;
use App\Services\Queue\QueueRuntimeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AiMediaHelperServiceProvider extends ServiceProvider
{
    public static function canCreate(string $area): bool
    {
        return self::remember('create.'.$area, fn () => app(AiMediaConfiguration::class)->canCreate(self::user(), $area));
    }

    public static function canOpen(string $area): bool
    {
        return self::remember('open.'.$area, function () use ($area): bool {
            $user = self::user();
            if (!$user || $user->isBanned()) return false;
            if (self::canCreate($area)) return true;

            return self::remember('history', function () use ($user): bool {
                try {
                    return Schema::hasTable('ai_media_generations')
                        && AiMediaGeneration::query()->where('user_id', $user->id)->exists();
                } catch (Throwable) {
                    return false;
                }
            });
        });
    }

    // Only a queue worker keeps generating after the dialog closes; otherwise the dialog's own requests do the work.
    public static function keepsGoingWhenClosed(): bool
    {
        return app(QueueRuntimeService::class)->usesWorker();
    }

    public static function dialogConfig(string $area): array
    {
        return [
            'area' => $area,
            'index_url' => route('ai.media.index'),
            'create_url' => route('ai.media.store'),
            'references_url' => route('ai.media.references'),
            'reference_upload_url' => route('attachment.upload', ['type' => 'post']),
            'can_create' => self::canCreate($area),
            'max_reference_size' => 8388608,
            'keeps_going_when_closed' => self::keepsGoingWhenClosed(),
        ];
    }

    private static function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    private static function remember(string $key, callable $resolve): bool
    {
        $request = request();
        $key = 'ai_media.'.(Auth::id() ?: 'guest').'.'.$key;
        if (!$request->attributes->has($key)) $request->attributes->set($key, (bool) $resolve());

        return (bool) $request->attributes->get($key);
    }
}
