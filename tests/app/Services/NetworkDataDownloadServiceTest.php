<?php

namespace App\Services;

use App\BaseFunctionalTestCase;
use Exception;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;

class NetworkDataDownloadServiceTest extends BaseFunctionalTestCase
{
    const V4_URL = 'https://data-dev.vatsim.net/v4/vatsim-data';
    const V3_URL = 'https://data.vatsim.net/v3/vatsim-data.json';
    const METADATA_URL = 'https://status.vatsim.net/status.json';

    private NetworkDataDownloadService $service;
    private NetworkMetadataService $mockMetadataService;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockMetadataService = Mockery::mock(NetworkMetadataService::class);
        $this->service = new NetworkDataDownloadService($this->mockMetadataService);
        Cache::forget('vatsim_raw_data');
    }

    public function testItDownloadsV4NetworkData()
    {
        $this->fakeDataAndMetadataRequest(
            $this->validV4Data([
                [
                    'callsign' => 'BAW123',
                    'ground_speed' => 300,
                    'on_ground' => false,
                    'flight_plan' => [
                        'dep_time' => '1200',
                    ],
                ],
            ])
        );

        $expected = $this->validV4Data([
            [
                'callsign' => 'BAW123',
                'groundspeed' => 300,
                'on_ground' => false,
                'flight_plan' => [
                    'deptime' => '1200',
                ],
            ],
        ]);

        $this->assertEquals(collect($expected), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V4_URL);
        Http::assertNotSent(fn (Request $request) => $request->url() === self::V3_URL);
        $this->assertEquals($expected, Cache::get('vatsim_raw_data'));
    }

    public function testItDownloadsV3NetworkDataWhenOnlyV3UrlIsAvailable()
    {
        $this->mockMetadataService->shouldReceive('getNetworkDataUrls')
            ->once()
            ->andReturn([
                3 => self::V3_URL,
            ]);

        Http::fake([
            self::V3_URL => Http::response(json_encode($this->validV3Data()), 200),
        ]);

        $expected = $this->validV3Data();
        $expected['pilots'][0]['on_ground'] = null;

        $this->assertEquals(collect($expected), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V3_URL);
    }

    public function testItCachesNetworkData()
    {
        $this->fakeDataAndMetadataRequest($this->validV4Data());

        $expected = $this->validV4Data();
        $expected['pilots'][0]['groundspeed'] = $expected['pilots'][0]['ground_speed'];
        unset($expected['pilots'][0]['ground_speed']);

        $this->assertEquals(collect($expected), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V4_URL);

        Http::fake([
            self::V4_URL => Http::response(
                json_encode($this->validV4Data([['callsign' => 'BAW456']])),
                200
            ),
        ]);

        $this->assertEquals(collect($expected), $this->service->getNetworkData());
        Http::assertSentCount(0);
    }

    public function testItFallsBackToV3WhenV4ResponseIsUnsuccessful()
    {
        $this->fakeDataAndMetadataRequest(
            $this->validV4Data(),
            503,
            $this->validV3Data()
        );

        $expected = $this->validV3Data();
        $expected['pilots'][0]['on_ground'] = null;

        $this->assertEquals(collect($expected), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V4_URL);
        $this->assertDataRequestSent(self::V3_URL);
        Http::assertSentCount(2);
    }

    public function testItFallsBackToV3WhenV4RequestThrows()
    {
        $this->mockMetadataService->shouldReceive('getNetworkDataUrls')
            ->once()
            ->andReturn([
                4 => self::V4_URL,
                3 => self::V3_URL,
            ]);

        Http::fake([
            self::V4_URL => fn () => throw new \Illuminate\Http\Client\ConnectionException('V4 unavailable'),
            self::V3_URL => Http::response(json_encode($this->validV3Data()), 200),
        ]);

        $expected = $this->validV3Data();
        $expected['pilots'][0]['on_ground'] = null;

        $this->assertEquals(collect($expected), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V3_URL);
    }

    public function testItFallsBackToV3WhenV4ResponseIsInvalid()
    {
        $this->fakeDataAndMetadataRequest(
            [
                'general' => [
                    'version' => 3,
                ],
                'pilots' => [],
                'controllers' => [],
            ],
            null,
            $this->validV3Data()
        );

        $expected = $this->validV3Data();
        $expected['pilots'][0]['on_ground'] = null;

        $this->assertEquals(collect($expected), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V4_URL);
        $this->assertDataRequestSent(self::V3_URL);
    }

    public function testItFallsBackToV3WhenV4ResponseIsMalformed()
    {
        $this->fakeDataAndMetadataRequest(
            [
                'general' => [
                    'version' => 4,
                ],
                'pilots' => 'not-an-array',
                'controllers' => [],
            ],
            null,
            $this->validV3Data()
        );

        $expected = $this->validV3Data();
        $expected['pilots'][0]['on_ground'] = null;

        $this->assertEquals(collect($expected), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V4_URL);
        $this->assertDataRequestSent(self::V3_URL);
    }

    public function testItReturnsEmptyIfBothV4AndV3Fail()
    {
        $this->fakeDataAndMetadataRequest($this->validV4Data(), 503, $this->validV3Data(), 500);

        $this->assertEquals(collect(), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V4_URL);
        $this->assertDataRequestSent(self::V3_URL);
        Http::assertSentCount(2);
    }

    public function testItReturnsEmptyIfV3FallbackResponseIsInvalid()
    {
        $this->fakeDataAndMetadataRequest(
            $this->validV4Data(),
            503,
            [
                'general' => [
                    'version' => 3,
                ],
                'controllers' => [],
            ]
        );

        $this->assertEquals(collect(), $this->service->getNetworkData());
        $this->assertDataRequestSent(self::V4_URL);
        $this->assertDataRequestSent(self::V3_URL);
    }

    public function testItHandlesExceptionFromMetadata()
    {
        $this->mockMetadataService->shouldReceive('getNetworkDataUrls')
            ->once()
            ->andThrow(new Exception());

        $this->assertEquals(collect(), $this->service->getNetworkData());
        Http::assertNothingSent();
    }

    private function validV4Data(array $pilots = [], array $controllers = []): array
    {
        if (empty($pilots)) {
            $pilots = [
                [
                    'callsign' => 'BAW123',
                    'ground_speed' => 0,
                    'on_ground' => true,
                    'flight_plan' => null,
                ],
            ];
        }

        return [
            'general' => [
                'version' => 4,
                'update_timestamp' => '2026-12-21T00:00:00.000Z',
            ],
            'pilots' => $pilots,
            'controllers' => $controllers,
        ];
    }

    private function validV3Data(array $pilots = [], array $controllers = []): array
    {
        if (empty($pilots)) {
            $pilots = [
                [
                    'callsign' => 'BAW123',
                    'groundspeed' => 0,
                    'flight_plan' => null,
                ],
            ];
        }

        return [
            'general' => [
                'version' => 3,
                'update_timestamp' => '2026-12-21T00:00:00.000Z',
            ],
            'pilots' => $pilots,
            'controllers' => $controllers,
        ];
    }

    private function fakeDataAndMetadataRequest(
        array $v4Data,
        ?int $v4ResponseCode = 200,
        ?array $v3Data = null,
        int $v3ResponseCode = 200
    ) {
        $this->mockMetadataService->shouldReceive('getNetworkDataUrls')
            ->once()
            ->andReturn([
                4 => self::V4_URL,
                3 => self::V3_URL,
            ]);

        Http::fake([
            self::V4_URL => Http::response(json_encode($v4Data), $v4ResponseCode ?? 200),
            self::V3_URL => Http::response(json_encode($v3Data ?? $this->validV3Data()), $v3ResponseCode),
        ]);
    }

    private function assertDataRequestSent(string $url)
    {
        Http::assertSent(function (Request $request) use ($url) {
            return $request->header('User-Agent')[0] === 'UKCP API' &&
                $request->url() === $url;
        });
    }
}
