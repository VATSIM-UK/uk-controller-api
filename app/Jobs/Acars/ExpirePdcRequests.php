<?php

namespace App\Jobs\Acars;

use App\Services\Acars\PdcService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class ExpirePdcRequests implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(PdcService $service): void
    {
        $service->expireStaleRequests();
    }
}
