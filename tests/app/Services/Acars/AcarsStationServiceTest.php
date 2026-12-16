<?php

namespace App\Services\Acars;

use App\BaseFunctionalTestCase;
use App\Events\Acars\AcarsStationDeactivatedEvent;
use App\Models\Acars\AcarsStation;
use App\Models\Airfield\Airfield;
use App\Models\Controller\ControllerPosition;
use App\Models\User\User;
use App\Models\Version\PluginReleaseChannel;
use App\Models\Version\Version;
use App\Models\Vatsim\NetworkControllerPosition;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

class AcarsStationServiceTest extends BaseFunctionalTestCase
{
    private const BETA_VERSION = '3.0.0-beta.1';

    private const STABLE_VERSION = '2.0.1';

    private AcarsStationService $service;

    public function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        Event::fake([AcarsStationDeactivatedEvent::class]);
        $this->service = $this->app->make(AcarsStationService::class);
        Version::create([
            'version' => self::BETA_VERSION,
            'plugin_release_channel_id' => PluginReleaseChannel::where('name', 'beta')->firstOrFail()->id,
        ]);
    }

    public function testItCreatesAndActivatesStationWhenAirfieldControllerOnline()
    {
        $this->onlineController(1);

        $this->service->updateActiveStations();

        $station = AcarsStation::where('airfield_id', 1)->sole();
        $this->assertSame('EGLL', $station->callsign);
        $this->assertTrue($station->active);
        $this->assertEquals(Carbon::now(), $station->next_poll_at);
    }

    public function testItActivatesExistingStationWhenAirfieldControllerOnline()
    {
        $station = AcarsStation::factory()->create(['airfield_id' => 1]);
        $this->onlineController(1);

        $this->service->updateActiveStations();

        $station->refresh();
        $this->assertTrue($station->active);
        $this->assertEquals(Carbon::now(), $station->next_poll_at);
        $this->assertSame(1, AcarsStation::count());
    }

    public function testItActivatesStationWhenTopDownControllerOnline()
    {
        $this->onlineController(3);

        $this->service->updateActiveStations();

        $this->assertTrue(AcarsStation::where('airfield_id', 1)->sole()->active);
    }

    public function testItActivatesStationWhenDeliveryOnline()
    {
        $delivery = ControllerPosition::factory()->create(['callsign' => 'EGKR_DEL']);
        Airfield::findOrFail(3)->controllers()->attach($delivery->id, ['order' => 1]);
        $this->onlineController($delivery);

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
        $this->onlineController(1);

        $this->service->updateActiveStations();

        $station->refresh();
        $this->assertTrue($station->active);
        $this->assertEquals($nextPoll, $station->next_poll_at);
        Event::assertNotDispatched(AcarsStationDeactivatedEvent::class);
    }

    public function testItDeactivatesStationWhenNoCoveringControllerOnline()
    {
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);
        $this->onlineController(4);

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
        $this->onlineController(2);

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

    public function testItDoesntActivateStationWhenDeliveryProviderOnStablePlugin()
    {
        $this->onlineController(1, self::STABLE_VERSION);

        $this->service->updateActiveStations();

        $this->assertFalse(AcarsStation::where('airfield_id', 1)->exists());
    }

    public function testItDoesntActivateStationWhenDeliveryProviderPluginVersionIsStale()
    {
        $this->onlineController(1, self::BETA_VERSION, Carbon::now()->subMinutes(6));

        $this->service->updateActiveStations();

        $this->assertFalse(AcarsStation::where('airfield_id', 1)->exists());
    }

    public function testItDoesntActivateStationWhenDeliveryProviderHasNoUser()
    {
        NetworkControllerPosition::factory()->withControllerPosition(1)->create();

        $this->service->updateActiveStations();

        $this->assertFalse(AcarsStation::where('airfield_id', 1)->exists());
    }

    public function testItOnlyChecksTheLowestOnlineControllerInTheTopDown()
    {
        $this->onlineController(1, self::STABLE_VERSION);
        $this->onlineController(3);

        $this->service->updateActiveStations();

        $this->assertFalse(AcarsStation::where('airfield_id', 1)->exists());
    }

    public function testItActivatesWhenLowestControllerOnBetaAndHigherOnStable()
    {
        $this->onlineController(1);
        $this->onlineController(3, self::STABLE_VERSION);

        $this->service->updateActiveStations();

        $this->assertTrue(AcarsStation::where('airfield_id', 1)->sole()->active);
    }

    public function testItDeactivatesStationWhenDeliveryProviderNotOnBetaPlugin()
    {
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);
        $this->onlineController(1, self::STABLE_VERSION);

        $this->service->updateActiveStations();

        $this->assertFalse($station->refresh()->active);
        Event::assertDispatched(AcarsStationDeactivatedEvent::class);
    }

    public function testItDeactivatesStationWhenStableDeliveryLogsOnBelowBetaTower()
    {
        $delivery = ControllerPosition::factory()->create(['callsign' => 'EGLL_DEL']);
        Airfield::findOrFail(1)->controllers()->attach($delivery->id, ['order' => 0]);
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);
        $this->onlineController(1);

        $this->service->updateActiveStations();
        $this->assertTrue($station->refresh()->active);

        $this->onlineController($delivery, self::STABLE_VERSION);
        $this->service->updateActiveStations();

        $this->assertFalse($station->refresh()->active);
        Event::assertDispatched(
            AcarsStationDeactivatedEvent::class,
            fn (AcarsStationDeactivatedEvent $event) => $event->station->is($station)
        );
    }

    public function testItLogsActivationWithTheDeliveryProvider()
    {
        Log::spy();
        $user = User::factory()->create([
            'plugin_version' => self::BETA_VERSION,
            'plugin_version_updated_at' => Carbon::now(),
        ]);
        NetworkControllerPosition::factory()->withControllerPosition(1)->asUser($user)->create();

        $this->service->updateActiveStations();

        Log::shouldHaveReceived('info')->with(sprintf(
            'ACARS station EGLL activated, delivery provided by %d on plugin %s',
            $user->id,
            self::BETA_VERSION
        ));
    }

    public function testItLogsDeactivation()
    {
        Log::spy();
        AcarsStation::factory()->active()->create(['airfield_id' => 1, 'callsign' => 'EGLL']);

        $this->service->updateActiveStations();

        Log::shouldHaveReceived('info')->with('ACARS station EGLL deactivated');
    }

    private function onlineController(
        int|ControllerPosition $position,
        string $version = self::BETA_VERSION,
        ?Carbon $versionUpdatedAt = null
    ): void {
        $user = User::factory()->create([
            'plugin_version' => $version,
            'plugin_version_updated_at' => $versionUpdatedAt ?? Carbon::now(),
        ]);
        NetworkControllerPosition::factory()->withControllerPosition($position)->asUser($user)->create();
    }
}
