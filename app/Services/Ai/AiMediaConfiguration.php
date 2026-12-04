<?php

namespace App\Services\Ai;

use App\Model\User;
use App\Services\CreatorAccessService;

class AiMediaConfiguration
{
    public const AREAS = ['post', 'message', 'story', 'reel'];
    public const FORMATS = ['1:1', '16:9', '9:16'];
    public const DURATIONS = [5, 10];
    public const REFERENCE_MAX_BYTES = 8388608;

    /** Generation follows the site's creator access policy, like any other publishing tool. */
    public function isEligible(?User $user): bool
    {
        return app(CreatorAccessService::class)->canPublish($user);
    }

    public function areas(): array
    {
        return array_values(array_filter(self::AREAS, function (string $area): bool {
            return in_array($area, (array) getSetting('ai.media_generation_areas', self::AREAS), true)
                && ($area !== 'story' || getSetting('stories.stories_enabled'))
                && ($area !== 'reel' || getSetting('reels.reels_enabled'));
        }));
    }

    public function enabledFor(string $area): bool
    {
        return (bool) getSetting('ai.media_generation_enabled', false)
            && in_array($area, $this->areas(), true)
            && ($this->typeEnabled('image') || ($this->typeEnabled('video') && $this->durations($area) !== []));
    }

    public function canCreate(?User $user, string $area): bool
    {
        return $this->enabledFor($area) && $this->isEligible($user);
    }

    /** A daily allowance of 0 turns a media type off. */
    public function typeEnabled(string $type): bool
    {
        return in_array($type, ['image', 'video'], true) && $this->dailyLimit($type) > 0;
    }

    public function dailyLimit(string $type): int
    {
        return max(0, min($type === 'image' ? 1000 : 100, (int) getSetting('ai.media_daily_'.$type.'_limit', $type === 'image' ? 10 : 1)));
    }

    public function maxActive(): int
    {
        return max(1, min(5, (int) getSetting('ai.media_max_active', 1)));
    }

    public function model(string $type): string
    {
        return (string) getSetting('ai.media_'.$type.'_model', $type === 'image' ? 'grok-imagine-image-2.0' : 'grok-imagine-video-1.5-lite');
    }

    public function modelSupported(string $type, string $model): bool
    {
        return array_key_exists($model, (array) config('ai.media_models.'.$type, []));
    }

    public function maxVideoSeconds(string $area): int
    {
        return match ($area) {
            'story' => max(0, (int) getSetting('stories.max_video_length_seconds', 60)),
            'reel' => max(0, (int) getSetting('reels.max_video_length_seconds', 90)),
            default => 0,
        };
    }

    public function durations(string $area): array
    {
        $maximum = $this->maxVideoSeconds($area);
        return array_values(array_filter(self::DURATIONS, fn ($duration) => $maximum === 0 || $duration <= $maximum));
    }

    public function clientConfig(?User $user, string $area): array
    {
        return [
            'enabled' => $this->enabledFor($area),
            'eligible' => $this->isEligible($user),
            'areas' => $this->areas(),
            'types' => array_values(array_filter(['image', 'video'], fn ($type) => $this->typeEnabled($type)
                && ($type !== 'video' || $this->durations($area) !== []))),
            'limits' => ['image' => $this->dailyLimit('image'), 'video' => $this->dailyLimit('video')],
            'formats' => self::FORMATS,
            'durations' => $this->durations($area),
            'reference_max_bytes' => self::REFERENCE_MAX_BYTES,
        ];
    }
}
