<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;

class AiMediaProviderException extends RuntimeException
{
    public function __construct(
        public string $errorCode,
        public bool $submissionRejected = false,
    ) {
        // Neither provider responses nor transport exception messages are safe public errors.
        parent::__construct(__('AI generation could not be completed. Please try again later or contact support.'));
    }
}
