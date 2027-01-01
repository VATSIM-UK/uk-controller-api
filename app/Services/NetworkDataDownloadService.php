<?php

namespace App\Services;

use App\Helpers\Http\MakesHttpRequests;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class NetworkDataDownloadService
{
    use MakesHttpRequests;

    private NetworkMetadataService $metadataService;

    private Collection $networkData;

    public function __construct(NetworkMetadataService $metadataService)
    {
        $this->metadataService = $metadataService;
        $this->networkData = new Collection;
    }

    public function getNetworkData(): Collection
    {
        if ($this->networkData->isEmpty()) {
            $this->networkData = $this->downloadNetworkData();
        }

        return $this->networkData;
    }

    private function downloadNetworkData(): Collection
    {
        try {
            $networkDataUrls = $this->metadataService->getNetworkDataUrls();
        } catch (Exception $exception) {
            Log::warning('Failed to download network data, metadata exception was '.$exception->getMessage());

            return new Collection;
        }

        foreach ($networkDataUrls as $version => $url) {
            $networkData = $this->attemptDownload($version, $url);
            if ($networkData !== null) {
                Cache::put('vatsim_raw_data', $networkData, 120);

                return collect($networkData);
            }
        }

        return new Collection;
    }

    private function attemptDownload(int $version, string $url): ?array
    {
        try {
            $networkResponse = $this->httpRequest()->get($url);
        } catch (Exception $exception) {
            Log::warning(
                sprintf('Failed to download v%d network data, exception was %s', $version, $exception->getMessage())
            );

            return null;
        }

        if (! $networkResponse->successful()) {
            Log::warning(
                sprintf('Failed to download v%d network data, response was %d', $version, $networkResponse->status())
            );

            return null;
        }

        $networkData = $networkResponse->json();
        if (! $this->validNetworkData($networkData, $version)) {
            Log::warning(sprintf('Failed to download network data, v%d response was invalid', $version));

            return null;
        }

        return $this->normaliseNetworkData($networkData, $version);
    }

    private function validNetworkData(mixed $networkData, int $version): bool
    {
        if (
            ! is_array($networkData)
            || ! isset($networkData['general'])
            || ! is_array($networkData['general'])
            || (int) ($networkData['general']['version'] ?? 0) !== $version
            || ! array_key_exists('pilots', $networkData)
            || ! is_array($networkData['pilots'])
            || ! array_key_exists('controllers', $networkData)
            || ! is_array($networkData['controllers'])
        ) {
            return false;
        }

        foreach ($networkData['pilots'] as $pilot) {
            if (! is_array($pilot)) {
                return false;
            }
        }

        foreach ($networkData['controllers'] as $controller) {
            if (! is_array($controller)) {
                return false;
            }
        }

        return true;
    }

    private function normaliseNetworkData(array $networkData, int $version): array
    {
        foreach ($networkData['pilots'] as &$pilot) {
            if ($version === 4 && array_key_exists('ground_speed', $pilot)) {
                $pilot['groundspeed'] = $pilot['ground_speed'];
                unset($pilot['ground_speed']);
            }

            if (! array_key_exists('on_ground', $pilot)) {
                $pilot['on_ground'] = null;
            }

            if (
                $version === 4
                && isset($pilot['flight_plan'])
                && is_array($pilot['flight_plan'])
                && array_key_exists('dep_time', $pilot['flight_plan'])
            ) {
                $pilot['flight_plan']['deptime'] = $pilot['flight_plan']['dep_time'];
                unset($pilot['flight_plan']['dep_time']);
            }
        }
        unset($pilot);

        return $networkData;
    }
}
