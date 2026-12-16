<?php

namespace App\Events\Acars;

class PdcRequestedEvent extends PdcRequestEvent
{
    public function broadcastAs(): string
    {
        return 'pdc.requested';
    }
}
