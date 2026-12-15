<?php

namespace App\Jobs\Acars;

use App\Models\Acars\AcarsStation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Queues polls due in the next minute at their exact times, spreading requests out.
 */
class DispatchAcarsStationPolls implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(): void
    {
        AcarsStation::where('active', true)
            ->where('next_poll_at', '<', now()->addMinute())
            ->get()
            ->each(fn (AcarsStation $station) => PollAcarsStation::dispatch($station->id)
                ->delay($station->next_poll_at->isFuture() ? $station->next_poll_at : null));
    }
}
