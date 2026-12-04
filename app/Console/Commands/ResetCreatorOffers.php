<?php

namespace App\Console\Commands;

use App\Services\CreatorOfferService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ResetCreatorOffers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cron:resetOffers';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'CJ to clear expired user offers automatically';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Restores the regular prices of offers whose end time has passed (all four prices).
     *
     * @return mixed
     */
    public function handle(CreatorOfferService $offers)
    {
        echo '[*]['.date('H:i:s')."] Processing expired user offers.\r\n";
        Log::channel('cronjobs')->info('[*]['.date('H:i:s')."] Processing expired user offers.\r\n");

        $restored = $offers->expireDue();

        echo '[*]['.date('H:i:s')."] Expired offers cleared: {$restored}.\r\n";
        Log::channel('cronjobs')->info('[*]['.date('H:i:s')."] Expired offers cleared: {$restored}.\r\n");
        return 0;
    }
}
