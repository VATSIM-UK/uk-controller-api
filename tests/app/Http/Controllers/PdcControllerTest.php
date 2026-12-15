<?php

namespace App\Http\Controllers;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Hoppie\HoppieClient;
use App\Acars\Pdc\PdcStatus;
use App\BaseApiTestCase;
use App\Models\Acars\AcarsStation;
use App\Models\Acars\PdcRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use util\Traits\WithNetworkController;

class PdcControllerTest extends BaseApiTestCase
{
    use WithNetworkController;

    private const CLEARANCE = [
        'destination' => 'EGPH',
        'runway' => '27R',
        'sid' => 'CPT3J',
        'initial_altitude' => '6000FT',
        'squawk' => '4721',
        'frequency' => '121.975',
    ];

    private MockInterface $client;

    private PdcRequest $request;

    public function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::now()->startOfSecond());
        Event::fake();
        $this->client = $this->mock(HoppieClient::class);
        $this->request = PdcRequest::factory()->create(
            ['acars_station_id' => AcarsStation::factory()->active()->create(['airfield_id' => 1])]
        );
        $this->setNetworkController(self::ACTIVE_USER_CID, 1);
    }

    public function testItReturnsOpenRequests()
    {
        PdcRequest::factory()->status(PdcStatus::Expired)->create(['acars_station_id' => $this->request->acars_station_id]);

        $this->makeAuthenticatedApiRequest(self::METHOD_GET, 'pdc')
            ->assertOk()
            ->assertExactJson([
                [
                    'id' => $this->request->id,
                    'airfield' => 'EGLL',
                    'callsign' => 'BAW123',
                    'status' => 'requested',
                    'request_text' => $this->request->request_text,
                    'clearance' => null,
                    'requested_at' => Carbon::now()->toDateTimeString(),
                    'updated_at' => Carbon::now()->toDateTimeString(),
                ],
            ]);
    }

    public function testItSendsClearance()
    {
        $this->client->expects('send');

        $this->makeAuthenticatedApiRequest(self::METHOD_POST, $this->uri('clearance'), self::CLEARANCE)
            ->assertOk();

        $this->assertSame(PdcStatus::ClearanceSent, $this->request->refresh()->status);
    }

    public function testItSendsStandby()
    {
        $this->client->expects('send');

        $this->makeAuthenticatedApiRequest(self::METHOD_POST, $this->uri('standby'))->assertOk();

        $this->assertSame(PdcStatus::Standby, $this->request->refresh()->status);
    }

    public function testItRevertsToVoice()
    {
        $this->client->expects('send');

        $this->makeAuthenticatedApiRequest(self::METHOD_POST, $this->uri('voice'))->assertOk();

        $this->assertSame(PdcStatus::Voice, $this->request->refresh()->status);
    }

    public function testItForbidsControllersNotProvidingDelivery()
    {
        $this->setNetworkController(self::ACTIVE_USER_CID, 4);

        $this->makeAuthenticatedApiRequest(self::METHOD_POST, $this->uri('standby'))->assertForbidden();
    }

    public function testItForbidsUsersNotControlling()
    {
        $this->logoutNetworkController(self::ACTIVE_USER_CID);

        $this->makeAuthenticatedApiRequest(self::METHOD_POST, $this->uri('standby'))->assertForbidden();
    }

    public function testItReturnsConflictForInvalidStatus()
    {
        $this->request->update(['status' => PdcStatus::Acknowledged]);

        $this->makeAuthenticatedApiRequest(self::METHOD_POST, $this->uri('standby'))->assertConflict();
    }

    public function testItReturnsBadGatewayWhenHoppieFails()
    {
        $this->client->expects('send')->andThrow(new AcarsRequestException('failed'));

        $this->makeAuthenticatedApiRequest(self::METHOD_POST, $this->uri('voice'))->assertStatus(502);
    }

    public function testItReturnsNotFoundForUnknownRequest()
    {
        $this->makeAuthenticatedApiRequest(self::METHOD_POST, 'pdc/999999/standby')->assertNotFound();
    }

    public function testItRejectsUnauthenticatedRequests()
    {
        $this->makeUnauthenticatedApiRequest(self::METHOD_GET, 'pdc')->assertUnauthorized();
    }

    #[DataProvider('badClearanceProvider')]
    public function testItRejectsBadClearanceData(array $data)
    {
        $this->makeAuthenticatedApiRequest(self::METHOD_POST, $this->uri('clearance'), $data)->assertStatus(422);
    }

    public static function badClearanceProvider(): array
    {
        return [
            'missing destination' => [array_diff_key(self::CLEARANCE, ['destination' => null])],
            'bad destination' => [[...self::CLEARANCE, 'destination' => 'EGP']],
            'missing runway' => [array_diff_key(self::CLEARANCE, ['runway' => null])],
            'missing altitude' => [array_diff_key(self::CLEARANCE, ['initial_altitude' => null])],
            'bad squawk' => [[...self::CLEARANCE, 'squawk' => '4728']],
            'bad frequency' => [[...self::CLEARANCE, 'frequency' => '121']],
            'remarks too long' => [[...self::CLEARANCE, 'remarks' => str_repeat('A', 101)]],
        ];
    }

    private function uri(string $action): string
    {
        return sprintf('pdc/%d/%s', $this->request->id, $action);
    }
}
