<?php

namespace App\Events\Acars;

class PdcClosedEvent extends PdcRequestEvent
{
    public function broadcastAs(): string
    {
        return 'pdc.closed';
    }
}
