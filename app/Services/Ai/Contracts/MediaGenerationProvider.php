<?php

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Data\AiMediaProviderResult;

interface MediaGenerationProvider
{
    public function submitMedia(string $type, string $model, string $prompt, array $options, ?string $referenceImage = null): string;

    public function pollMedia(string $type, string $requestId): AiMediaProviderResult;
}
