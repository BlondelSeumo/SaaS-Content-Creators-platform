<?php

return [
    'log_prompts' => env('AI_LOG_PROMPTS', false),
    'log_prompts_mode' => env('AI_LOG_PROMPTS_MODE', 'hash'),

    // Explicitly supported asynchronous social-media models, independent of profile generation.
    // Keys are model IDs, which every admin model picker shows; values are reference names only.
    'media_models' => [
        'image' => [
            'grok-imagine-image-2.0' => 'Grok Imagine Image 2.0',
        ],
        'video' => [
            'grok-imagine-video-1.5-lite' => 'Grok Imagine Video 1.5 Lite',
            'grok-imagine-video-1.5' => 'Grok Imagine Video 1.5',
        ],
    ],

    // Fallback lists for when a provider's live model list cannot be fetched; the first entry is the
    // default pick. Checked against provider docs on 10 November 2026: fast, low-cost models first,
    // since suggestions and profile images are short tasks. As above, the admin shows the keys (model
    // IDs); the values are reference names only.
    'providers' => [
        'openai' => [
            'label' => 'OpenAI',
            'supports_text' => true,
            'supports_images' => true,
            'fallback_text_models' => [
                'gpt-6.1-terra' => 'GPT-6.1 Terra',
                'gpt-6-luna' => 'GPT-6 Luna',
                'gpt-6.1-sol' => 'GPT-6.1 Sol',
                'gpt-6-astra' => 'GPT-6 Astra',
            ],
            'fallback_image_models' => [
                'gpt-image-2.6-flare' => 'GPT Image 2.6 Flare',
                'gpt-image-2.6-sunburst' => 'GPT Image 2.6 Sunburst',
            ],
        ],

        'ollama' => [
            'label' => 'Ollama',
            'supports_text' => true,
            'supports_images' => false,
            'fallback_text_models' => [
                'llama3.1' => 'Llama 3.1',
                'mistral' => 'Mistral',
            ],
            'fallback_image_models' => [],
        ],

        'anthropic' => [
            'label' => 'Anthropic',
            'supports_text' => true,
            'supports_images' => false,
            'fallback_text_models' => [
                'claude-haiku-5-5' => 'Claude Haiku 5.5',
                'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
                'claude-opus-5-5' => 'Claude Opus 5.5',
            ],
            'fallback_image_models' => [],
        ],

        'deepseek' => [
            'label' => 'DeepSeek',
            'supports_text' => true,
            'supports_images' => false,
            'fallback_text_models' => [
                'deepseek-flash' => 'DeepSeek Flash',
                'deepseek-v4-pro' => 'DeepSeek V4 Pro',
            ],
            'fallback_image_models' => [],
        ],

        'google' => [
            'label' => 'Google',
            'supports_text' => true,
            'supports_images' => true,
            'fallback_text_models' => [
                'gemini-3.6-flash' => 'Gemini 3.6 Flash',
                'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite',
                'gemini-3.8-flash' => 'Gemini 3.8 Flash',
                'gemini-4-argon' => 'Gemini 4 Argon',
            ],
            'fallback_image_models' => [
                'gemini-3.1-flash-image' => 'Nano Banana 2',
                'gemini-3-pro-image' => 'Nano Banana Pro',
                'gemini-nano-banana-2.1' => 'Nano Banana 2.1',
            ],
        ],

        'xai' => [
            'label' => 'xAI',
            'supports_text' => true,
            'supports_images' => true,
            'fallback_text_models' => [
                'grok-4.7' => 'Grok 4.7',
                'grok-4.6' => 'Grok 4.6',
            ],
            'fallback_image_models' => [
                'grok-imagine-image-2.0' => 'Grok Imagine Image 2.0',
            ],
        ],
    ],
];
