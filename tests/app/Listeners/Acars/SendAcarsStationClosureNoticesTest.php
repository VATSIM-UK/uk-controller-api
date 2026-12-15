<?php

namespace App\Listeners\Acars;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Hoppie\HoppieClient;
use App\Acars\Hoppie\HoppieMessage;
use App\Acars\Station\AcarsMessageRouter;
use App\BaseFunctionalTestCase;
use App\Events\Acars\AcarsStationDeactivatedEvent;
use App\Models\Acars\AcarsStation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Mockery;

class SendAcarsStationClosureNoticesTest extends BaseFunctionalTestCase
{
    private HoppieClient $client;

    private AcarsMessageRouter $router;

    private SendAcarsStationClosureNotices $listener;

    private AcarsStation $station;

    public function setUp(): void
    {
        parent::setUp();
        $this->client = Mockery::mock(HoppieClient::class);
        $this->router = Mockery::mock(AcarsMessageRouter::class);
        $this->listener = new SendAcarsStationClosureNotices($this->client, $this->router);
        $this->station = AcarsStation::factory()->create(['airfield_id' => 1]);
    }

    public function testItIsQueued()
    {
        $this->assertInstanceOf(ShouldQueue::class, $this->listener);
    }

    public function testItSendsClosureNoticeToEachRequestingPilotOnce()
    {
        $this->router->allows('route');
        $this->client->expects('poll')->with('EGLL')->andReturn(collect([
            new HoppieMessage('BAW123', 'telex', 'REQUEST PREDEP CLEARANCE BAW123 A320 TO KJFK AT EGLL STAND 512 ATIS A'),
            new HoppieMessage('BAW123', 'telex', 'PDC PLEASE'),
            new HoppieMessage('EZY45', 'cpdlc', '/data2/7//Y/REQUEST DEPARTURE CLEARANCE'),
            new HoppieMessage('RYR1', 'telex', 'HELLO'),
        ]));
        $this->client->expects('send')
            ->with('EGLL', 'BAW123', 'cpdlc', '/data2/1//NE/EGLL ATC OFFLINE - PDC REQUEST CANCELLED - CONTACT ATC BY VOICE');
        $this->client->expects('send')
            ->with('EGLL', 'EZY45', 'cpdlc', '/data2/2//NE/EGLL ATC OFFLINE - PDC REQUEST CANCELLED - CONTACT ATC BY VOICE');

        $this->listener->handle(new AcarsStationDeactivatedEvent($this->station));

        $this->assertSame(2, $this->station->refresh()->last_message_id);
    }

    public function testItRoutesAllFinalMessages()
    {
        $message = new HoppieMessage('RYR1', 'telex', 'HELLO');
        $this->client->expects('poll')->andReturn(collect([$message]));
        $this->client->shouldNotReceive('send');
        $this->router->expects('route')->with($this->station, $message);

        $this->listener->handle(new AcarsStationDeactivatedEvent($this->station));
    }

    public function testItContinuesWhenANoticeFails()
    {
        $this->router->allows('route');
        $this->client->expects('poll')->andReturn(collect([
            new HoppieMessage('BAW123', 'telex', 'PDC'),
            new HoppieMessage('EZY45', 'telex', 'PDC'),
        ]));
        $this->client->expects('send')->with('EGLL', 'BAW123', Mockery::any(), Mockery::any())
            ->andThrow(new AcarsRequestException('failed'));
        $this->client->expects('send')->with('EGLL', 'EZY45', Mockery::any(), Mockery::any());

        $this->listener->handle(new AcarsStationDeactivatedEvent($this->station));
    }

    public function testItSendsNothingWhenFinalPollFails()
    {
        $this->client->expects('poll')->andThrow(new AcarsRequestException('timed out'));
        $this->client->shouldNotReceive('send');

        $this->listener->handle(new AcarsStationDeactivatedEvent($this->station));
    }
}
