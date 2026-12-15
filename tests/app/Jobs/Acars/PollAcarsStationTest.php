<?php

namespace App\Jobs\Acars;

use App\Acars\Station\AcarsStationPoller;
use App\BaseFunctionalTestCase;
use App\Models\Acars\AcarsStation;
use Illuminate\Queue\Middleware\RateLimited;
use Mockery;

class PollAcarsStationTest extends BaseFunctionalTestCase
{
    public function testItPollsActiveStation()
    {
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);
        $poller = Mockery::mock(AcarsStationPoller::class);
        $poller->expects('poll')->with(Mockery::on(fn (AcarsStation $polled) => $polled->is($station)));

        (new PollAcarsStation($station->id))->handle($poller);
    }

    public function testItDoesntPollInactiveStation()
    {
        $station = AcarsStation::factory()->create(['airfield_id' => 1]);
        $poller = Mockery::mock(AcarsStationPoller::class);
        $poller->shouldNotReceive('poll');

        (new PollAcarsStation($station->id))->handle($poller);
    }

    public function testItDoesntPollMissingStation()
    {
        $poller = Mockery::mock(AcarsStationPoller::class);
        $poller->shouldNotReceive('poll');

        (new PollAcarsStation(999))->handle($poller);
    }

    public function testItIsUniquePerStation()
    {
        $this->assertSame('5', (new PollAcarsStation(5))->uniqueId());
    }

    public function testItIsRateLimited()
    {
        $this->assertEquals([new RateLimited('hoppie-stations')], (new PollAcarsStation(1))->middleware());
    }
}
