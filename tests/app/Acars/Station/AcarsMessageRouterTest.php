<?php

namespace App\Acars\Station;

use App\Acars\Hoppie\HoppieMessage;
use App\BaseFunctionalTestCase;
use App\Models\Acars\AcarsStation;
use App\Services\Acars\PdcService;
use Mockery;

class AcarsMessageRouterTest extends BaseFunctionalTestCase
{
    private PdcService $pdcService;

    private AcarsMessageRouter $router;

    private AcarsStation $station;

    private HoppieMessage $message;

    public function setUp(): void
    {
        parent::setUp();
        $this->pdcService = Mockery::mock(PdcService::class);
        $this->router = new AcarsMessageRouter($this->pdcService);
        $this->station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);
        $this->message = new HoppieMessage('BAW123', 'telex', 'REQUEST PREDEP CLEARANCE');
    }

    public function testItLogsAndHandlesMessages()
    {
        $this->pdcService->expects('handleMessage')->with($this->station, $this->message);

        $this->router->route($this->station, $this->message);

        $this->assertMessageLogged();
    }

    public function testItLogsWithoutHandling()
    {
        $this->pdcService->shouldNotReceive('handleMessage');

        $this->router->log($this->station, $this->message);

        $this->assertMessageLogged();
    }

    private function assertMessageLogged(): void
    {
        $this->assertDatabaseHas(
            'acars_messages',
            [
                'message' => 'type=telex&to=EGLL&from=BAW123&packet=REQUEST+PREDEP+CLEARANCE',
                'successful' => true,
                'inbound' => true,
            ]
        );
    }
}
