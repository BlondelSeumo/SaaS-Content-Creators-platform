<?php

namespace App\Services\Ai\Data;

class AiTextRequest
{
    // Thinking counts against the output limit; this floor keeps a model that thinks from returning an empty answer.
    public const THINKING_MIN_TOKENS = 1024;

    // No temperature: current reasoning models reject or ignore it, so every provider uses its own default.
    public function __construct(
        public string $prompt,
        public ?string $model = null,
        public ?int $maxTokens = null,
        public array $meta = [],
    ) {
    }

    public function maxTokensFor(bool $modelThinks): ?int
    {
        return $modelThinks ? max(self::THINKING_MIN_TOKENS, (int) $this->maxTokens) : $this->maxTokens;
    }
}
