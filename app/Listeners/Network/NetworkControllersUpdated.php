<?php

namespace App\Listeners\Network;

use App\Jobs\Acars\UpdateActiveAcarsStations;
use App\Jobs\Network\IdentifyActiveControllerPositions;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Bus;

class NetworkControllersUpdated implements ShouldBeUnique, ShouldQueue
{
    // This listener should be unique for 30 seconds
    public $uniqueFor = 30;

    public function handle()
    {
        Bus::chain(
            [
                new IdentifyActiveControllerPositions,
                new UpdateActiveAcarsStations,
            ]
        )->dispatch();

        return true;
    }
}
