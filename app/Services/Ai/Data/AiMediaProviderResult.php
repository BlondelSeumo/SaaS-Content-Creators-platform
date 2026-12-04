<?php

namespace App\Services\Ai\Data;

class AiMediaProviderResult
{
    public function __construct(
        public string $status,
        public ?string $url = null,
        public ?string $errorCode = null,
    ) {
    }
}
