<?php

namespace App\Acars\Hoppie;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Exception\CallsignInUseException;
use App\BaseFunctionalTestCase;
use App\Models\Acars\AcarsMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class HoppieClientTest extends BaseFunctionalTestCase
{
    private HoppieClient $client;

    public function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->client = $this->app->make(HoppieClient::class);
    }

    public function testItSendsAMessage()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('ok')]);

        $this->assertSame('ok', $this->client->send('EGLL', 'BAW123', 'cpdlc', '/data2/1//NE/STANDBY'));

        Http::assertSent(function (Request $request) {
            return $request->isForm() &&
                $request->method() === 'POST' &&
                $request->data() === [
                    'logon' => config('acars.hoppie.login_code'),
                    'type' => 'cpdlc',
                    'to' => 'BAW123',
                    'from' => 'EGLL',
                    'packet' => '/data2/1//NE/STANDBY',
                ];
        });
    }

    public function testItLogsRequestsWithoutTheLogonCode()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('ok')]);

        $this->client->send('EGLL', 'BAW123', 'telex', 'HELLO');

        $this->assertDatabaseHas(
            'acars_messages',
            [
                'message' => 'type=telex&to=BAW123&from=EGLL&packet=HELLO',
                'successful' => true,
            ]
        );
    }

    public function testItThrowsAndLogsOnErrorResponse()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('error {callsign already in use}')]);

        try {
            $this->client->poll('EGLL');
        } catch (AcarsRequestException $exception) {
            $this->assertStringContainsString('callsign already in use', $exception->getMessage());
            $this->assertDatabaseHas(
                'acars_messages',
                [
                    'message' => 'type=poll&to=SERVER&from=EGLL&packet=',
                    'successful' => false,
                ]
            );

            return;
        }

        self::fail('Expected an AcarsRequestException but did not get one');
    }

    public function testItThrowsOnHttpError()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('ok', 500)]);

        $this->expectException(AcarsRequestException::class);
        $this->client->send('EGLL', 'BAW123', 'telex', 'HELLO');
    }

    public function testItThrowsAndLogsOnConnectionFailure()
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        try {
            $this->client->send('EGLL', 'BAW123', 'telex', 'HELLO');
        } catch (AcarsRequestException $exception) {
            $this->assertStringContainsString('timed out', $exception->getMessage());
            $this->assertDatabaseHas(
                'acars_messages',
                [
                    'message' => 'type=telex&to=BAW123&from=EGLL&packet=HELLO',
                    'successful' => false,
                ]
            );

            return;
        }

        self::fail('Expected an AcarsRequestException but did not get one');
    }

    public function testItPollsForMessages()
    {
        Http::fake(
            [config('acars.hoppie.url') => Http::response('ok {BAW123 telex {HELLO}} {EZY45 cpdlc {/data2/3/12/N/WILCO}}')]
        );

        $this->assertEquals(
            [
                new HoppieMessage('BAW123', 'telex', 'HELLO'),
                new HoppieMessage('EZY45', 'cpdlc', '/data2/3/12/N/WILCO'),
            ],
            $this->client->poll('EGLL')->all()
        );

        Http::assertSent(fn (Request $request) => $request['type'] === 'poll' &&
            $request['from'] === 'EGLL' &&
            $request['to'] === 'SERVER' &&
            $request['packet'] === '');
    }

    public function testItReturnsNoMessagesOnEmptyPoll()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('ok')]);

        $this->assertEmpty($this->client->poll('EGLL'));
    }

    public function testItPingsForOnlineCallsigns()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('ok {BAW123 EZY45}')]);

        $this->assertEquals(collect(['BAW123', 'EZY45']), $this->client->ping('VATSIMUK', 'BAW123 EZY45 RYR1'));

        Http::assertSent(fn (Request $request) => $request['type'] === 'ping' &&
            $request['from'] === 'VATSIMUK' &&
            $request['to'] === 'SERVER' &&
            $request['packet'] === 'BAW123 EZY45 RYR1');
    }

    public function testItReturnsNoCallsignsOnEmptyPing()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('ok {}')]);

        $this->assertEquals(collect(), $this->client->ping('VATSIMUK', 'ALL-CALLSIGNS'));
    }

    public function testItThrowsCallsignInUseException()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('error {callsign already in use}')]);

        $this->expectException(CallsignInUseException::class);
        $this->client->poll('EGLL');
    }

    public function testItThrowsGenericExceptionForOtherErrors()
    {
        Http::fake([config('acars.hoppie.url') => Http::response('error {illegal logon code}')]);

        try {
            $this->client->poll('EGLL');
        } catch (AcarsRequestException $exception) {
            $this->assertNotInstanceOf(CallsignInUseException::class, $exception);

            return;
        }

        self::fail('Expected an AcarsRequestException but did not get one');
    }
}
