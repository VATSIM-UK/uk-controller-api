<?php

namespace App\Listeners\Acars;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Hoppie\HoppieClient;
use App\Acars\Hoppie\HoppieMessage;
use App\Acars\Station\AcarsMessageRouter;
use App\BaseFunctionalTestCase;
use App\Events\Acars\AcarsStationDeactivatedEvent;
use App\Models\Acars\AcarsStation;
use App\Services\Acars\PdcService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Mockery;

class SendAcarsStationClosureNoticesTest extends BaseFunctionalTestCase
{
    private HoppieClient $client;

    private AcarsMessageRouter $router;

    private PdcService $pdcService;

    private SendAcarsStationClosureNotices $listener;

    private AcarsStation $station;

    public function setUp(): void
    {
        parent::setUp();
        $this->client = Mockery::mock(HoppieClient::class);
        $this->router = Mockery::mock(AcarsMessageRouter::class);
        $this->pdcService = Mockery::mock(PdcService::class);
        $this->listener = new SendAcarsStationClosureNotices($this->client, $this->router, $this->pdcService);
        $this->station = AcarsStation::factory()->create(['airfield_id' => 1]);
    }

    public function testItIsQueued()
    {
        $this->assertInstanceOf(ShouldQueue::class, $this->listener);
    }

    public function testItLogsFinalMessagesAndClosesStation()
    {
        $messages = collect([new HoppieMessage('BAW123', 'telex', 'PDC'), new HoppieMessage('RYR1', 'telex', 'HELLO')]);
        $this->client->expects('poll')->with('EGLL')->andReturn($messages);
        $this->router->expects('log')->with($this->station, $messages[0]);
        $this->router->expects('log')->with($this->station, $messages[1]);
        $this->router->shouldNotReceive('route');
        $this->pdcService->expects('closeStation')->with($this->station, $messages);

        $this->listener->handle(new AcarsStationDeactivatedEvent($this->station));
    }

    public function testItClosesStationWhenFinalPollFails()
    {
        $this->client->expects('poll')->andThrow(new AcarsRequestException('timed out'));
        $this->pdcService->expects('closeStation')
            ->with($this->station, Mockery::on(fn (Collection $messages) => $messages->isEmpty()));

        $this->listener->handle(new AcarsStationDeactivatedEvent($this->station));
    }
}
