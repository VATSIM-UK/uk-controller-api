<?php

namespace App\Jobs\Acars;

use App\BaseUnitTestCase;
use App\Services\Acars\AcarsStationService;
use Mockery;

class UpdateActiveAcarsStationsTest extends BaseUnitTestCase
{
    public function testItUpdatesActiveStations()
    {
        $service = Mockery::mock(AcarsStationService::class);
        $service->expects('updateActiveStations')->withNoArgs()->once();

        (new UpdateActiveAcarsStations)->handle($service);
    }
}
