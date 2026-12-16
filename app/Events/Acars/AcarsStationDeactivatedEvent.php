<?php

namespace App\Events\Acars;

use App\Models\Acars\AcarsStation;

class AcarsStationDeactivatedEvent
{
    public function __construct(public readonly AcarsStation $station) {}
}
