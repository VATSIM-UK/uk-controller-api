<?php

namespace App\Listeners\Acars;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Hoppie\CpdlcPacket;
use App\Acars\Hoppie\CpdlcResponseType;
use App\Acars\Hoppie\HoppieClient;
use App\Acars\Hoppie\HoppieMessage;
use App\Acars\Station\AcarsMessageRouter;
use App\Events\Acars\AcarsStationDeactivatedEvent;
use App\Models\Acars\AcarsStation;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Whilst we still hold the callsign, reads any last messages and tells pilots requesting
 * a clearance that the station has closed.
 */
class SendAcarsStationClosureNotices implements ShouldQueue
{
    public function __construct(
        private readonly HoppieClient $client,
        private readonly AcarsMessageRouter $router
    ) {}

    public function handle(AcarsStationDeactivatedEvent $event): void
    {
        $station = $event->station;

        try {
            $messages = $this->client->poll($station->callsign);
        } catch (AcarsRequestException) {
            return;
        }

        $messages->each(fn (HoppieMessage $message) => $this->router->route($station, $message));
        $messages->filter(fn (HoppieMessage $message) => $message->isClearanceRequest())
            ->unique(fn (HoppieMessage $message) => $message->from)
            ->each(fn (HoppieMessage $message) => $this->sendClosureNotice($station, $message->from));
    }

    private function sendClosureNotice(AcarsStation $station, string $callsign): void
    {
        $packet = new CpdlcPacket(
            $station->nextMessageId(),
            null,
            CpdlcResponseType::NotRequired,
            sprintf('%s ATC OFFLINE - PDC REQUEST CANCELLED - CONTACT ATC BY VOICE', $station->callsign)
        );

        try {
            $this->client->send($station->callsign, $callsign, 'cpdlc', $packet->toString());
        } catch (AcarsRequestException) {
            // Already logged by the client, carry on with the other pilots
        }
    }
}
