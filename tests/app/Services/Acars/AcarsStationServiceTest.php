<?php

namespace App\Services\Acars;

use App\BaseFunctionalTestCase;
use App\Events\Acars\AcarsStationDeactivatedEvent;
use App\Models\Acars\AcarsStation;
use App\Models\Airfield\Airfield;
use App\Models\Controller\ControllerPosition;
use App\Models\Vatsim\NetworkControllerPosition;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;

class AcarsStationServiceTest extends BaseFunctionalTestCase
{
    private AcarsStationService $service;

    public function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        Event::fake([AcarsStationDeactivatedEvent::class]);
        $this->service = $this->app->make(AcarsStationService::class);
    }

    public function testItCreatesAndActivatesStationWhenAirfieldControllerOnline()
    {
        NetworkControllerPosition::factory()->withControllerPosition(1)->create();

        $this->service->updateActiveStations();

        $station = AcarsStation::where('airfield_id', 1)->sole();
        $this->assertSame('EGLL', $station->callsign);
        $this->assertTrue($station->active);
        $this->assertEquals(Carbon::now(), $station->next_poll_at);
    }

    public function testItActivatesExistingStationWhenAirfieldControllerOnline()
    {
        $station = AcarsStation::factory()->create(['airfield_id' => 1]);
        NetworkControllerPosition::factory()->withControllerPosition(1)->create();

        $this->service->updateActiveStations();

        $station->refresh();
        $this->assertTrue($station->active);
        $this->assertEquals(Carbon::now(), $station->next_poll_at);
        $this->assertSame(1, AcarsStation::count());
    }

    public function testItActivatesStationWhenTopDownControllerOnline()
    {
        NetworkControllerPosition::factory()->withControllerPosition(3)->create();

        $this->service->updateActiveStations();

        $this->assertTrue(AcarsStation::where('airfield_id', 1)->sole()->active);
    }

    public function testItActivatesStationWhenDeliveryOnline()
    {
        $delivery = ControllerPosition::factory()->create(['callsign' => 'EGKR_DEL']);
        Airfield::findOrFail(3)->controllers()->attach($delivery->id, ['order' => 1]);
        NetworkControllerPosition::factory()->withControllerPosition($delivery)->create();

        $this->service->updateActiveStations();

        $this->assertTrue(AcarsStation::where('airfield_id', 3)->sole()->active);
    }

    public function testItDoesntCreateStationsWhenNoCoveringControllerOnline()
    {
        NetworkControllerPosition::factory()->create();

        $this->service->updateActiveStations();

        $this->assertSame(0, AcarsStation::count());
        Event::assertNotDispatched(AcarsStationDeactivatedEvent::class);
    }

    public function testItDoesntResetPollTimeOfAlreadyActiveStation()
    {
        $nextPoll = Carbon::now()->addSeconds(30);
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1, 'next_poll_at' => $nextPoll]);
        NetworkControllerPosition::factory()->withControllerPosition(1)->create();

        $this->service->updateActiveStations();

        $station->refresh();
        $this->assertTrue($station->active);
        $this->assertEquals($nextPoll, $station->next_poll_at);
        Event::assertNotDispatched(AcarsStationDeactivatedEvent::class);
    }

    public function testItDeactivatesStationWhenNoCoveringControllerOnline()
    {
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);
        NetworkControllerPosition::factory()->withControllerPosition(4)->create();

        $this->service->updateActiveStations();

        $station->refresh();
        $this->assertFalse($station->active);
        $this->assertNull($station->next_poll_at);
        Event::assertDispatched(
            AcarsStationDeactivatedEvent::class,
            fn (AcarsStationDeactivatedEvent $event) => $event->station->is($station)
        );
    }

    public function testItDeactivatesAllStationsWhenNoControllersOnline()
    {
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);

        $this->service->updateActiveStations();

        $this->assertFalse($station->refresh()->active);
    }

    public function testItHandlesMultipleStations()
    {
        $birmingham = AcarsStation::factory()->active()->create(['airfield_id' => 2]);
        $kingsRoad = AcarsStation::factory()->create(['airfield_id' => 3]);
        NetworkControllerPosition::factory()->withControllerPosition(2)->create();

        $this->service->updateActiveStations();

        $this->assertTrue(AcarsStation::where('airfield_id', 1)->sole()->active);
        $this->assertFalse($birmingham->refresh()->active);
        $this->assertFalse($kingsRoad->refresh()->active);
        Event::assertDispatchedTimes(AcarsStationDeactivatedEvent::class, 1);
        Event::assertDispatched(
            AcarsStationDeactivatedEvent::class,
            fn (AcarsStationDeactivatedEvent $event) => $event->station->is($birmingham)
        );
    }
}
