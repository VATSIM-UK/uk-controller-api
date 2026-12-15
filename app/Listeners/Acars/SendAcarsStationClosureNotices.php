<?php

namespace App\Listeners\Acars;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Hoppie\HoppieClient;
use App\Acars\Hoppie\HoppieMessage;
use App\Acars\Station\AcarsMessageRouter;
use App\Events\Acars\AcarsStationDeactivatedEvent;
use App\Services\Acars\PdcService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Whilst we still hold the callsign, reads any last messages and tells pilots waiting
 * on a clearance that the station has closed.
 */
class SendAcarsStationClosureNotices implements ShouldQueue
{
    public function __construct(
        private readonly HoppieClient $client,
        private readonly AcarsMessageRouter $router,
        private readonly PdcService $pdcService
    ) {}

    public function handle(AcarsStationDeactivatedEvent $event): void
    {
        $station = $event->station;

        try {
            $messages = $this->client->poll($station->callsign);
        } catch (AcarsRequestException) {
            $messages = collect();
        }

        $messages->each(fn (HoppieMessage $message) => $this->router->log($station, $message));
        $this->pdcService->closeStation($station, $messages);
    }
}
