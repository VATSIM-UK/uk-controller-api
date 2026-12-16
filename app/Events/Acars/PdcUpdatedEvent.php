<?php

namespace App\Events\Acars;

class PdcUpdatedEvent extends PdcRequestEvent
{
    public function broadcastAs(): string
    {
        return 'pdc.updated';
    }
}
