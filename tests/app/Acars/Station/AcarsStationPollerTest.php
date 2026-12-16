<?php

namespace App\Acars\Station;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Exception\CallsignInUseException;
use App\Acars\Hoppie\HoppieClient;
use App\Acars\Hoppie\HoppieMessage;
use App\BaseFunctionalTestCase;
use App\Models\Acars\AcarsStation;
use Carbon\Carbon;
use Mockery;

class AcarsStationPollerTest extends BaseFunctionalTestCase
{
    private HoppieClient $client;

    private AcarsMessageRouter $router;

    private AcarsStationPoller $poller;

    private AcarsStation $station;

    public function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        $this->client = Mockery::mock(HoppieClient::class);
        $this->router = Mockery::mock(AcarsMessageRouter::class);
        $this->poller = new AcarsStationPoller($this->client, $this->router);
        $this->station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);
    }

    public function testItRoutesPolledMessages()
    {
        $first = new HoppieMessage('BAW123', 'telex', 'HELLO');
        $second = new HoppieMessage('EZY45', 'cpdlc', '/data2/1//Y/REQUEST LOGON');
        $this->client->expects('poll')->with('EGLL')->andReturn(collect([$first, $second]));
        $this->router->expects('route')->with($this->station, $first);
        $this->router->expects('route')->with($this->station, $second);

        $this->poller->poll($this->station);
    }

    public function testItSchedulesNextPollWithinNormalInterval()
    {
        $this->client->expects('poll')->andReturn(collect());

        $this->poller->poll($this->station);

        $nextPoll = $this->station->refresh()->next_poll_at;
        $this->assertTrue($nextPoll->between(Carbon::now()->addSeconds(45), Carbon::now()->addSeconds(75)));
    }

    public function testItBacksOffWhenCallsignInUse()
    {
        $this->client->expects('poll')->andThrow(new CallsignInUseException('in use'));
        $this->router->shouldNotReceive('route');

        $this->poller->poll($this->station);

        $this->station->refresh();
        $this->assertEquals(Carbon::now(), $this->station->lock_error_at);
        $this->assertEquals(Carbon::now()->addMinutes(5), $this->station->next_poll_at);
    }

    public function testItClearsLockErrorOnSuccessfulPoll()
    {
        $this->station->update(['lock_error_at' => Carbon::now()->subMinutes(5)]);
        $this->client->expects('poll')->andReturn(collect());

        $this->poller->poll($this->station);

        $this->assertNull($this->station->refresh()->lock_error_at);
    }

    public function testItWaitsNormalIntervalOnOtherErrors()
    {
        $this->client->expects('poll')->andThrow(new AcarsRequestException('timed out'));
        $this->router->shouldNotReceive('route');

        $this->poller->poll($this->station);

        $this->station->refresh();
        $this->assertNull($this->station->lock_error_at);
        $this->assertTrue($this->station->next_poll_at->between(Carbon::now()->addSeconds(45), Carbon::now()->addSeconds(75)));
    }
}
