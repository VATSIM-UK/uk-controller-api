<?php

namespace App\Services\Acars;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Hoppie\HoppieClient;
use App\Acars\Hoppie\HoppieMessage;
use App\Acars\Pdc\PdcStatus;
use App\BaseFunctionalTestCase;
use App\Events\Acars\PdcClosedEvent;
use App\Events\Acars\PdcRequestedEvent;
use App\Events\Acars\PdcUpdatedEvent;
use App\Exceptions\Acars\PdcActionNotAllowedException;
use App\Exceptions\Acars\PdcInvalidStatusException;
use App\Models\Acars\AcarsStation;
use App\Models\Acars\PdcRequest;
use App\Models\Vatsim\NetworkControllerPosition;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use util\Traits\WithNetworkController;

class PdcServiceTest extends BaseFunctionalTestCase
{
    use WithNetworkController;

    private const CLEARANCE = [
        'destination' => 'EGPH',
        'runway' => '27R',
        'sid' => 'CPT3J',
        'initial_altitude' => '6000ft',
        'squawk' => '4721',
        'frequency' => '121.975',
        'remarks' => 'expect runway 27r',
    ];

    private HoppieClient|MockInterface $client;

    private PdcService $service;

    private AcarsStation $station;

    public function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 14:32:10'));
        Event::fake([PdcRequestedEvent::class, PdcUpdatedEvent::class, PdcClosedEvent::class]);
        $this->client = Mockery::mock(HoppieClient::class);
        $this->service = new PdcService($this->client);
        $this->station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);
    }

    public function testItRefusesLogons()
    {
        $this->expectSend('BAW123', '/data2/1//NE/UNABLE');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'cpdlc', '/data2/5//Y/REQUEST LOGON'));

        $this->assertSame(0, PdcRequest::count());
    }

    public function testItCreatesRequestFromTelex()
    {
        $this->expectSend('BAW123', '/data2/1//NE/DEPART MESSAGE REQUEST RECEIVED 1432Z 151226 REQUEST BEING PROCESSED');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'telex', 'REQUEST PREDEP CLEARANCE'));

        $request = PdcRequest::sole();
        $this->assertSame($this->station->id, $request->acars_station_id);
        $this->assertSame('BAW123', $request->callsign);
        $this->assertSame(PdcStatus::Requested, $request->status);
        $this->assertSame('REQUEST PREDEP CLEARANCE', $request->request_text);
        Event::assertDispatched(PdcRequestedEvent::class, fn (PdcRequestedEvent $event) => $event->request->is($request));
    }

    public function testItCreatesRequestFromCpdlc()
    {
        $this->expectSend('BAW123', '/data2/1//NE/DEPART MESSAGE REQUEST RECEIVED 1432Z 151226 REQUEST BEING PROCESSED');

        $this->service->handleMessage(
            $this->station,
            new HoppieMessage('BAW123', 'cpdlc', '/data2/7//Y/REQUEST DEPARTURE CLEARANCE')
        );

        $request = PdcRequest::sole();
        $this->assertSame('REQUEST DEPARTURE CLEARANCE', $request->request_text);
    }

    public function testItRefreshesAnOpenRequest()
    {
        $existing = PdcRequest::factory()->status(PdcStatus::ClearanceSent)->create(
            ['acars_station_id' => $this->station->id, 'clearance' => 'OLD', 'clearance_message_id' => 3]
        );
        $this->client->allows('send');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'telex', 'PDC AGAIN'));

        $existing->refresh();
        $this->assertSame(1, PdcRequest::count());
        $this->assertSame(PdcStatus::Requested, $existing->status);
        $this->assertSame('PDC AGAIN', $existing->request_text);
        $this->assertNull($existing->clearance);
        $this->assertNull($existing->clearance_message_id);
        Event::assertDispatched(PdcRequestedEvent::class);
    }

    public function testItCreatesNewRequestWhenPreviousExpired()
    {
        PdcRequest::factory()->status(PdcStatus::Expired)->create(['acars_station_id' => $this->station->id]);
        $this->client->allows('send');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'telex', 'PDC'));

        $this->assertSame(2, PdcRequest::count());
        $this->assertSame(1, PdcRequest::open()->count());
    }

    public function testItKeepsRequestWhenReplyFails()
    {
        $this->client->expects('send')->andThrow(new AcarsRequestException('failed'));

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'telex', 'PDC'));

        $this->assertSame(1, PdcRequest::count());
    }

    public function testItAcknowledgesClearanceByMessageId()
    {
        $request = $this->clearanceSent();
        $this->expectSend('BAW123', '/data2/1//NE/DEPART MESSAGE ACK RECEIVED 1432Z 151226 CLEARANCE CONFIRMED');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'cpdlc', '/data2/9/4/N/WILCO'));

        $this->assertSame(PdcStatus::Acknowledged, $request->refresh()->status);
        Event::assertDispatched(PdcUpdatedEvent::class);
    }

    public function testItAcknowledgesClearanceByText()
    {
        $request = $this->clearanceSent();
        $this->expectSend('BAW123', '/data2/1//NE/DEPART MESSAGE ACK RECEIVED 1432Z 151226 CLEARANCE CONFIRMED');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'telex', 'WILCO'));

        $this->assertSame(PdcStatus::Acknowledged, $request->refresh()->status);
    }

    public function testItIgnoresAcknowledgementOfAnotherMessage()
    {
        $request = $this->clearanceSent();
        $this->client->shouldNotReceive('send');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'cpdlc', '/data2/9/2/N/WILCO'));

        $this->assertSame(PdcStatus::ClearanceSent, $request->refresh()->status);
    }

    public function testItIgnoresAcknowledgementWithoutClearance()
    {
        $request = PdcRequest::factory()->create(['acars_station_id' => $this->station->id]);
        $this->client->shouldNotReceive('send');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'telex', 'WILCO'));

        $this->assertSame(PdcStatus::Requested, $request->refresh()->status);
        Event::assertNotDispatched(PdcUpdatedEvent::class);
    }

    public function testItIgnoresOtherMessages()
    {
        $this->client->shouldNotReceive('send');

        $this->service->handleMessage($this->station, new HoppieMessage('BAW123', 'telex', 'HELLO'));

        $this->assertSame(0, PdcRequest::count());
    }

    public function testItSendsClearance()
    {
        $request = $this->request();
        $this->setNetworkController(self::ACTIVE_USER_CID, 1);
        $text = '@BAW123@ CLRD TO @EGPH@ OFF @27R@ VIA @CPT3J@ INIT CLB @6000FT@ SQUAWK @4721@ NEXT FREQ @121.975@ EXPECT RUNWAY 27R';
        $this->expectSend('BAW123', '/data2/1//R/'.$text);

        $this->service->sendClearance($request, self::ACTIVE_USER_CID, self::CLEARANCE);

        $request->refresh();
        $this->assertSame(PdcStatus::ClearanceSent, $request->status);
        $this->assertSame($text, $request->clearance);
        $this->assertSame(1, $request->clearance_message_id);
        $this->assertSame(self::ACTIVE_USER_CID, $request->user_id);
        Event::assertDispatched(PdcUpdatedEvent::class);
    }

    public function testItSendsClearanceWithoutSidOrRemarks()
    {
        $request = $this->request();
        $this->setNetworkController(self::ACTIVE_USER_CID, 1);
        $this->expectSend('BAW123', '/data2/1//R/@BAW123@ CLRD TO @EGPH@ OFF @27R@ INIT CLB @6000FT@ SQUAWK @4721@ NEXT FREQ @121.975@');

        $this->service->sendClearance(
            $request,
            self::ACTIVE_USER_CID,
            [...self::CLEARANCE, 'sid' => null, 'remarks' => null]
        );
    }

    public function testTopDownControllerCanActWhenNobodyBelowIsOnline()
    {
        $this->setNetworkController(self::ACTIVE_USER_CID, 3);

        $this->assertTrue($this->service->canAct($this->request(), self::ACTIVE_USER_CID));
    }

    public function testTopDownControllerCannotActWhenSomeoneBelowIsOnline()
    {
        NetworkControllerPosition::factory()->withControllerPosition(1)->create();
        $this->setNetworkController(self::ACTIVE_USER_CID, 3);

        $this->assertFalse($this->service->canAct($this->request(), self::ACTIVE_USER_CID));
    }

    public function testControllerNotInTopDownCannotAct()
    {
        $this->setNetworkController(self::ACTIVE_USER_CID, 4);

        $this->assertFalse($this->service->canAct($this->request(), self::ACTIVE_USER_CID));
    }

    public function testOfflineUserCannotAct()
    {
        $this->assertFalse($this->service->canAct($this->request(), self::ACTIVE_USER_CID));
    }

    public function testItRejectsClearanceFromNonDeliveryController()
    {
        $request = $this->request();
        $this->setNetworkController(self::ACTIVE_USER_CID, 4);
        $this->client->shouldNotReceive('send');

        $this->expectException(PdcActionNotAllowedException::class);
        $this->service->sendClearance($request, self::ACTIVE_USER_CID, self::CLEARANCE);
    }

    public function testItLogsWhenNonDeliveryControllerTriesToAct()
    {
        Log::spy();
        $request = $this->request(['callsign' => 'BAW123']);
        $this->setNetworkController(self::ACTIVE_USER_CID, 4);

        try {
            $this->service->standby($request, self::ACTIVE_USER_CID);
        } catch (PdcActionNotAllowedException) {
        }

        Log::shouldHaveReceived('warning')->with(sprintf(
            'User %d tried to act on PDC for BAW123 at %s but is not providing delivery',
            self::ACTIVE_USER_CID,
            $this->station->callsign
        ));
    }

    public function testItRejectsClearanceForAcknowledgedRequest()
    {
        $request = $this->request(['status' => PdcStatus::Acknowledged]);
        $this->setNetworkController(self::ACTIVE_USER_CID, 1);
        $this->client->shouldNotReceive('send');

        $this->expectException(PdcInvalidStatusException::class);
        $this->service->sendClearance($request, self::ACTIVE_USER_CID, self::CLEARANCE);
    }

    public function testItLeavesRequestUnchangedWhenClearanceFailsToSend()
    {
        $request = $this->request();
        $this->setNetworkController(self::ACTIVE_USER_CID, 1);
        $this->client->expects('send')->andThrow(new AcarsRequestException('failed'));

        try {
            $this->service->sendClearance($request, self::ACTIVE_USER_CID, self::CLEARANCE);
            $this->fail('Expected exception');
        } catch (AcarsRequestException) {
            $this->assertSame(PdcStatus::Requested, $request->refresh()->status);
            Event::assertNotDispatched(PdcUpdatedEvent::class);
        }
    }

    public function testItSendsStandby()
    {
        $request = $this->request();
        $this->setNetworkController(self::ACTIVE_USER_CID, 1);
        $this->expectSend('BAW123', '/data2/1//NE/STANDBY');

        $this->service->standby($request, self::ACTIVE_USER_CID);

        $this->assertSame(PdcStatus::Standby, $request->refresh()->status);
        $this->assertSame(self::ACTIVE_USER_CID, $request->user_id);
        Event::assertDispatched(PdcUpdatedEvent::class);
    }

    public function testItOnlySendsStandbyForNewRequests()
    {
        $request = $this->request(['status' => PdcStatus::Standby]);
        $this->setNetworkController(self::ACTIVE_USER_CID, 1);

        $this->expectException(PdcInvalidStatusException::class);
        $this->service->standby($request, self::ACTIVE_USER_CID);
    }

    public function testItRevertsToVoice()
    {
        $request = $this->request(['status' => PdcStatus::Standby]);
        $this->setNetworkController(self::ACTIVE_USER_CID, 1);
        $this->expectSend('BAW123', '/data2/1//R/UNABLE - CALL ON FREQ');

        $this->service->revertToVoice($request, self::ACTIVE_USER_CID);

        $this->assertSame(PdcStatus::Voice, $request->refresh()->status);
        Event::assertDispatched(PdcUpdatedEvent::class);
    }

    public function testItClosesStation()
    {
        $notice = 'EGLL ATC OFFLINE - PDC REQUEST CANCELLED - CONTACT ATC BY VOICE';
        $waiting = $this->request();
        $acknowledged = $this->request(['callsign' => 'EZY45', 'status' => PdcStatus::Acknowledged]);
        $otherStation = PdcRequest::factory()->create(
            ['acars_station_id' => AcarsStation::factory()->active()->create(['airfield_id' => 2])]
        );
        $this->expectSend('BAW123', '/data2/1//NE/'.$notice);
        $this->client->expects('send')
            ->with('EGLL', 'RYR1', 'cpdlc', '/data2/2//NE/'.$notice)
            ->andThrow(new AcarsRequestException('failed'));

        $this->service->closeStation($this->station, collect([
            new HoppieMessage('BAW123', 'telex', 'PDC'),
            new HoppieMessage('RYR1', 'telex', 'PDC'),
            new HoppieMessage('VIR1', 'telex', 'HELLO'),
        ]));

        $this->assertSame(PdcStatus::Expired, $waiting->refresh()->status);
        $this->assertSame(PdcStatus::Expired, $acknowledged->refresh()->status);
        $this->assertSame(PdcStatus::Requested, $otherStation->refresh()->status);
        Event::assertDispatchedTimes(PdcClosedEvent::class, 2);
    }

    public function testItExpiresStaleRequests()
    {
        $stale = $this->request(['status' => PdcStatus::Acknowledged]);
        $stale->updated_at = Carbon::now()->subMinutes(31);
        $stale->save();
        $fresh = $this->request(['callsign' => 'EZY45']);
        $fresh->updated_at = Carbon::now()->subMinutes(29);
        $fresh->save();

        $this->service->expireStaleRequests();

        $this->assertSame(PdcStatus::Expired, $stale->refresh()->status);
        $this->assertSame(PdcStatus::Requested, $fresh->refresh()->status);
        Event::assertDispatchedTimes(PdcClosedEvent::class, 1);
    }

    public function testItReturnsOpenRequests()
    {
        $open = $this->request();
        $this->request(['callsign' => 'EZY45', 'status' => PdcStatus::Expired]);

        $this->assertEquals([$open->id], $this->service->openRequests()->pluck('id')->all());
    }

    private function request(array $attributes = []): PdcRequest
    {
        return PdcRequest::factory()->create([...$attributes, 'acars_station_id' => $this->station->id]);
    }

    private function clearanceSent(): PdcRequest
    {
        return $this->request(['status' => PdcStatus::ClearanceSent, 'clearance_message_id' => 4]);
    }

    private function expectSend(string $to, string $packet): void
    {
        $this->client->expects('send')->with('EGLL', $to, 'cpdlc', $packet);
    }
}
