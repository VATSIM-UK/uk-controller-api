<?php

namespace App\Jobs\Acars;

use App\Services\Acars\AcarsStationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class UpdateActiveAcarsStations implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(AcarsStationService $stationService): void
    {
        $stationService->updateActiveStations();
    }
}
