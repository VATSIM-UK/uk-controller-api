<?php

namespace App\Services;

use App\Exceptions\Network\NetworkMetadataInvalidException;
use App\Helpers\Http\MakesHttpRequests;
use Exception;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class NetworkMetadataService
{
    use MakesHttpRequests;

    private const DATA_URL_CACHE_DURATION = 600;

    private const DATA_URL_CACHE_KEY = 'NETWORK_DATA_URL';

    private const NETWORK_METADATA_URL = 'https://status.vatsim.net/status.json';

    private const DEFAULT_V4_DATA_URL = 'https://data-dev.vatsim.net/v4/vatsim-data';

    /**
     * Returns the v3 network data URL for backwards compatibility.
     */
    public function getNetworkDataUrl(): string
    {
        return $this->getNetworkDataUrls()[3];
    }

    /**
     * Returns the available network data URLs keyed by datafeed version, in preferred order.
     *
     * @return array<int, string>
     */
    public function getNetworkDataUrls(): array
    {
        return Cache::remember(
            self::DATA_URL_CACHE_KEY,
            self::DATA_URL_CACHE_DURATION,
            function () {
                try {
                    $networkResponse = $this->httpRequest()->get(self::NETWORK_METADATA_URL);
                } catch (Exception $exception) {
                    throw new NetworkMetadataInvalidException(
                        'Network metadata download failed: '.$exception->getMessage()
                    );
                }

                if (! $networkResponse->successful()) {
                    throw new NetworkMetadataInvalidException(
                        'Network metadata response unsuccessful: '.$networkResponse->status()
                    );
                }

                $metadataValidator = $this->networkDataResponseValidator($networkResponse);
                if ($metadataValidator->fails()) {
                    throw new NetworkMetadataInvalidException(
                        'Network metadata invalid, messages: '.json_encode(
                            $metadataValidator->errors()->toArray()
                        )
                    );
                }

                $metadata = $metadataValidator->validated();

                $v3Url = config('services.vatsim_net.datafeed.v3_url') ?: $metadata['data']['v3'][0];
                $v4Url = config('services.vatsim_net.datafeed.v4_url')
                    ?: ($metadata['data']['v4'][0] ?? self::DEFAULT_V4_DATA_URL);

                return array_filter(
                    [
                        4 => $v4Url,
                        3 => $v3Url,
                    ],
                    fn (?string $url) => ! empty($url)
                );
            }
        );
    }

    private function networkDataResponseValidator(Response $response): ValidatorContract
    {
        return Validator::make(
            $response->json() ?? [],
            [
                'data' => 'required|array',
                'data.v3' => 'required|array',
                'data.v3.*' => 'url',
                'data.v4' => 'sometimes|required|array',
                'data.v4.*' => 'url',
            ]
        );
    }
}
