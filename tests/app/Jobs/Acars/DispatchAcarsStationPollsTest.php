<?php

namespace App\Jobs\Acars;

use App\BaseFunctionalTestCase;
use App\Models\Acars\AcarsStation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;

class DispatchAcarsStationPollsTest extends BaseFunctionalTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        Queue::fake();
    }

    public function testItDispatchesPollsDueWithinTheNextMinuteAtTheirTime()
    {
        $nextPoll = Carbon::now()->addSeconds(30);
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1, 'next_poll_at' => $nextPoll]);

        (new DispatchAcarsStationPolls)->handle();

        Queue::assertPushed(
            PollAcarsStation::class,
            fn (PollAcarsStation $job) => $job->stationId === $station->id && $nextPoll->equalTo($job->delay)
        );
    }

    public function testItDispatchesOverduePollsImmediately()
    {
        $station = AcarsStation::factory()->active()->create(
            ['airfield_id' => 1, 'next_poll_at' => Carbon::now()->subMinute()]
        );

        (new DispatchAcarsStationPolls)->handle();

        Queue::assertPushed(
            PollAcarsStation::class,
            fn (PollAcarsStation $job) => $job->stationId === $station->id && $job->delay === null
        );
    }

    public function testItDoesntDispatchPollsDueLater()
    {
        AcarsStation::factory()->active()->create(['airfield_id' => 1, 'next_poll_at' => Carbon::now()->addMinutes(2)]);

        (new DispatchAcarsStationPolls)->handle();

        Queue::assertNothingPushed();
    }

    public function testItDoesntDispatchPollsForInactiveStations()
    {
        AcarsStation::factory()->create(['airfield_id' => 1, 'next_poll_at' => Carbon::now()]);

        (new DispatchAcarsStationPolls)->handle();

        Queue::assertNothingPushed();
    }
}
