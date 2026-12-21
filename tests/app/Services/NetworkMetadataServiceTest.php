<?php

namespace App\Services;

use App\BaseFunctionalTestCase;
use App\Exceptions\Network\NetworkMetadataInvalidException;
use Exception;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class NetworkMetadataServiceTest extends BaseFunctionalTestCase
{
    const METADATA_URL = 'https://status.vatsim.net/status.json';

    private NetworkMetadataService $service;

    public function setUp(): void
    {
        parent::setUp();
        $this->service = $this->app->make(NetworkMetadataService::class);
        Cache::forget('NETWORK_DATA_URL');
    }

    public function tearDown(): void
    {
        Cache::forget('NETWORK_DATA_URL');
        parent::tearDown();
    }

    public function testItDownloadsNetworkMetadata()
    {
        $this->fakeMetadataRequest(
            [
                'data' => [
                    'v3' => [
                        'https://vatsim.net'
                    ]
                ]
            ]
        );

        $this->assertEquals('https://vatsim.net', $this->service->getNetworkDataUrl());
        $this->assertMetadataRequest();
    }

    public function testItDownloadsV4AndV3NetworkDataUrls()
    {
        $this->fakeMetadataRequest(
            [
                'data' => [
                    'v4' => [
                        'https://vatsim-v4.net'
                    ],
                    'v3' => [
                        'https://vatsim-v3.net'
                    ],
                ],
            ]
        );

        $this->assertEquals(
            [
                4 => 'https://vatsim-v4.net',
                3 => 'https://vatsim-v3.net',
            ],
            $this->service->getNetworkDataUrls()
        );
        $this->assertMetadataRequest();
    }

    public function testItDefaultsToTheV4DatafeedWhenMetadataDoesNotProvideOne()
    {
        $this->fakeMetadataRequest(
            [
                'data' => [
                    'v3' => [
                        'https://vatsim-v3.net'
                    ],
                ],
            ]
        );

        $this->assertEquals(
            [
                4 => 'https://data-dev.vatsim.net/v4/vatsim-data',
                3 => 'https://vatsim-v3.net',
            ],
            $this->service->getNetworkDataUrls()
        );
    }

    public function testItCachesNetworkMetadata()
    {
        $this->fakeMetadataRequest(
            [
                'data' => [
                    'v3' => [
                        'https://vatsim.net'
                    ]
                ]
            ]
        );

        $this->service->getNetworkDataUrl();
        $this->assertMetadataRequest();

        $this->fakeMetadataRequest(
            [
                'data' => [
                    'v3' => [
                        'https://vatsim2.net'
                    ]
                ]
            ]
        );

        $this->assertEquals('https://vatsim.net', $this->service->getNetworkDataUrl());
        Http::assertSentCount(0);
    }

    public function testItHandlesInvalidHttpResponse()
    {
        $this->fakeMetadataRequest(
            [
                'data' => [
                    'v3' => [
                        'https://vatsim.net'
                    ]
                ]
            ],
            400
        );

        $this->expectException(NetworkMetadataInvalidException::class);
        $this->service->getNetworkDataUrl();
    }

    public function testItHandlesGuzzleException()
    {
        Http::shouldReceive('timeout')->andThrow(new Exception());
        $this->expectException(NetworkMetadataInvalidException::class);
        $this->service->getNetworkDataUrl();
    }

    #[DataProvider('badMetadataProvider')]
    public function testItHandlesBadMetadataResponse($metadata)
    {
        $this->fakeMetadataRequest(
            $metadata
        );

        $this->expectException(NetworkMetadataInvalidException::class);
        $this->service->getNetworkDataUrl();
    }

    public static function badMetadataProvider(): array
    {
        return [
            'Data URL is not URL' => [
                [
                    'data' => [
                        'v3' => [
                            'abc',
                        ],
                    ],
                ],
            ],
            'Data URL is not string' => [
                [
                    'data' => [
                        'v3' => [
                            1,
                        ],
                    ],
                ],
            ],
            'Data v3 is empty array' => [
                [
                    'data' => [
                        'v3' => []
                    ],
                ],
            ],
            'Data v4 is not array' => [
                [
                    'data' => [
                        'v3' => [
                            'https://vatsim.net',
                        ],
                        'v4' => '',
                    ],
                ],
            ],
            'Data v4 URL is not URL' => [
                [
                    'data' => [
                        'v3' => [
                            'https://vatsim.net',
                        ],
                        'v4' => [
                            'not-a-url',
                        ],
                    ],
                ],
            ],
            'Data v3 is not array' => [
                [
                    'data' => [
                        'v3' => ''
                    ],
                ],
            ],
            'Data v3 is not present' => [
                [
                    'data' => [
                        'v4' => ''
                    ],
                ],
            ],
            'Data is not object' => [
                [
                    'data' => ''
                ],
            ],
            'Data is not present' => [
                [
                ],
            ],
            'JSON is not object' => [
                [
                    123,
                    456,
                ],
            ],
            'JSON is invalid' => [
                null,
            ],
        ];
    }

    private function fakeMetadataRequest($data, int $responseCode = 200)
    {
        Http::fake(
            [
                self::METADATA_URL => Http::response(json_encode($data), $responseCode)
            ]
        );
    }

    private function assertMetadataRequest()
    {
        Http::assertSent(function (Request $request)
        {
            return $request->header('User-Agent')[0] === 'UKCP API' &&
                $request->url() === self::METADATA_URL;
        });
    }
}
