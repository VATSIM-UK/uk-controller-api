<?php

namespace App\Acars\Provider;

use App\Acars\Hoppie\HoppieClient;
use App\Acars\Message\Telex\TelexMessageInterface;
use App\Jobs\Acars\SendTelex;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class HoppieAcarsProvider implements AcarsProviderInterface
{
    private const ONLINE_CALLSIGNS_CACHE_KEY = 'HOPPIE_ACARS_ONLINE_CALLSIGNS';

    private const VATUK_STATION_IDENTIFIER = 'VATSIMUK';

    public function __construct(private readonly HoppieClient $client) {}

    /**
     * Dispatches a job to send a telex message. We dispatch a job because we need to avoid
     * Hoppie rate limiting.
     */
    public function sendTelex(TelexMessageInterface $message): void
    {
        if (! $this->getOnlineCallsigns()->contains($message->getTarget())) {
            return;
        }

        SendTelex::dispatch($message);
    }

    /**
     * Used by the SendTelex job to send a telex message. This method is intended for internal use and
     * is not exposed on the interface.
     */
    public function sendTelexMessage(TelexMessageInterface $message): void
    {
        $this->client->send(self::VATUK_STATION_IDENTIFIER, $message->getTarget(), 'telex', $message->getBody());
    }

    private function getOnlineCallsigns(): Collection
    {
        return Cache::get(
            self::ONLINE_CALLSIGNS_CACHE_KEY,
            collect()
        );
    }

    public function setOnlineCallsigns(): void
    {
        Cache::forever(
            self::ONLINE_CALLSIGNS_CACHE_KEY,
            $this->client->ping(self::VATUK_STATION_IDENTIFIER, 'ALL-CALLSIGNS')
        );
    }
}
