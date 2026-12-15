<?php

namespace App\Acars\Station;

use App\Acars\Hoppie\HoppieMessage;
use App\Models\Acars\AcarsMessage;
use App\Models\Acars\AcarsStation;

class AcarsMessageRouter
{
    public function route(AcarsStation $station, HoppieMessage $message): void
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
