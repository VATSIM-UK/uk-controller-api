<?php

namespace App\Acars\Station;

use App\Acars\Hoppie\HoppieMessage;
use App\Models\Acars\AcarsMessage;
use App\Models\Acars\AcarsStation;
use App\Services\Acars\PdcService;

class AcarsMessageRouter
{
    public function __construct(private readonly PdcService $pdcService) {}

    public function route(AcarsStation $station, HoppieMessage $message): void
    {
        $this->log($station, $message);
        $this->pdcService->handleMessage($station, $message);
    }

    public function log(AcarsStation $station, HoppieMessage $message): void
    {
        AcarsMessage::create(
            [
                'message' => http_build_query(
                    ['type' => $message->type, 'to' => $station->callsign, 'from' => $message->from, 'packet' => $message->packet]
                ),
                'successful' => true,
                'inbound' => true,
            ]
        );
    }
}
