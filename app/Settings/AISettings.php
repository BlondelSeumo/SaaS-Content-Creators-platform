<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class AISettings extends Settings
{
    // Generic feature toggles
    public bool $text_enabled = false;

    public bool $images_enabled = false;

    // Social media generation is separate from avatar and cover generation.
    public bool $media_generation_enabled = false;

    public array $media_generation_areas = ['post', 'message', 'story', 'reel'];

    public string $media_image_model = 'grok-imagine-image-2.0';

    public string $media_video_model = 'grok-imagine-video-1.5-lite';

    public int $media_daily_image_limit = 10;

    public int $media_daily_video_limit = 1;

    public int $media_max_active = 1;

    // Generic runtime routing
    public ?string $text_provider = 'openai';

    public ?string $image_provider = 'openai';

    public ?string $text_model = null;

    public ?string $image_model = null;

    public ?int $text_max_tokens = 200;

    // OpenAI
    public ?string $openai_api_key = null;

    public ?string $openai_base_url = 'https://api.openai.com/v1';

    // Ollama
    public ?string $ollama_base_url = 'http://127.0.0.1:11434';

    // Anthropic
    public ?string $anthropic_api_key = null;

    public ?string $anthropic_base_url = 'https://api.anthropic.com';

    // DeepSeek
    public ?string $deepseek_api_key = null;

    public ?string $deepseek_base_url = 'https://api.deepseek.com';

    // Google Gemini
    public ?string $google_api_key = null;

    public ?string $google_base_url = 'https://generativelanguage.googleapis.com';

    // xAI / Grok
    public ?string $xai_api_key = null;

    public ?string $xai_base_url = 'https://api.x.ai/v1';

    public static function group(): string
    {
        return 'ai';
    }
}
