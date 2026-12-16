<?php

namespace App\Events\Acars;

use App\Events\HighPriorityBroadcastEvent;
use App\Models\Acars\PdcRequest;
use Illuminate\Broadcasting\PrivateChannel;

abstract class PdcRequestEvent extends HighPriorityBroadcastEvent
{
    public function __construct(public readonly PdcRequest $request) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('pdc-requests')];
    }

    public function broadcastWith(): array
    {
        return $this->request->toPluginArray();
    }
}
