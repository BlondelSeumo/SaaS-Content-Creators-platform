<?php

namespace App\Console\Commands;

use App\Services\Ai\AiMediaGenerationService;
use Illuminate\Console\Command;

class CronProcessAiMediaGenerations extends Command
{
    protected $signature = 'ai:process-media {--limit=5 : Maximum requests to advance}';

    protected $description = 'Advance pending AI media requests in bounded steps.';

    public function handle(AiMediaGenerationService $generations): int
    {
        if (!$generations->shouldRun()) return self::SUCCESS;
        $generations->processDue((int) $this->option('limit'));

        return self::SUCCESS;
    }
}
