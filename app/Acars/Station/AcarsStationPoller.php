<?php

namespace App\Acars\Station;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Exception\CallsignInUseException;
use App\Acars\Hoppie\HoppieClient;
use App\Models\Acars\AcarsStation;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

class AcarsStationPoller
{
    // Intervals as requested by Hoppie
    private const MIN_POLL_INTERVAL_SECONDS = 45;

    private const MAX_POLL_INTERVAL_SECONDS = 75;

    private const CALLSIGN_IN_USE_BACKOFF_MINUTES = 5;

    public function __construct(
        private readonly HoppieClient $client,
        private readonly AcarsMessageRouter $router
    ) {}

    public function poll(AcarsStation $station): void
    {
        try {
            $messages = $this->client->poll($station->callsign);
        } catch (CallsignInUseException) {
            Log::warning(sprintf('Hoppie callsign %s is in use by another logon code', $station->callsign));
            $station->update(
                ['lock_error_at' => now(), 'next_poll_at' => now()->addMinutes(self::CALLSIGN_IN_USE_BACKOFF_MINUTES)]
            );

            return;
        } catch (AcarsRequestException) {
            $station->update(['next_poll_at' => $this->nextPollAt()]);

            return;
        }

        $station->update(['lock_error_at' => null, 'next_poll_at' => $this->nextPollAt()]);
        $messages->each(fn ($message) => $this->router->route($station, $message));
    }

    private function nextPollAt(): CarbonInterface
    {
        return now()->addSeconds(random_int(self::MIN_POLL_INTERVAL_SECONDS, self::MAX_POLL_INTERVAL_SECONDS));
    }
}
