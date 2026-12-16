<?php

namespace App\Jobs\Acars;

use App\Acars\Station\AcarsStationPoller;
use App\Models\Acars\AcarsStation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Middleware\RateLimited;

class PollAcarsStation implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public $tries = 3;

    // Prevents the same station being queued twice whilst a delayed poll is pending
    public $uniqueFor = 120;

    public function __construct(public readonly int $stationId) {}

    public function uniqueId(): string
    {
        return (string) $this->stationId;
    }

    public function handle(AcarsStationPoller $poller): void
    {
        $station = AcarsStation::find($this->stationId);
        if (! $station?->active) {
            return;
        }

        $poller->poll($station);
    }

    public function middleware(): array
    {
        return [new RateLimited('hoppie-stations')];
    }
}
