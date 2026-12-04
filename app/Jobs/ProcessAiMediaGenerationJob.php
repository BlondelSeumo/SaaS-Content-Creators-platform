<?php

namespace App\Jobs;

use App\Services\Ai\AiMediaGenerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class ProcessAiMediaGenerationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public int $generationId)
    {
    }

    public function handle(AiMediaGenerationService $generations): void
    {
        $generations->process($this->generationId);
    }
}
