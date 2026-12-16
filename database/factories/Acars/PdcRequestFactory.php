<?php

namespace Database\Factories\Acars;

use App\Acars\Pdc\PdcStatus;
use App\Models\Acars\AcarsStation;
use App\Models\Acars\PdcRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

class PdcRequestFactory extends Factory
{
    protected $model = PdcRequest::class;

    public function definition(): array
    {
        return [
            'acars_station_id' => AcarsStation::factory()->active(),
            'callsign' => 'BAW123',
            'status' => PdcStatus::Requested,
            'request_text' => 'REQUEST PREDEP CLEARANCE BAW123 A320 TO EGPH AT EGLL STAND 512 ATIS A',
        ];
    }

    public function status(PdcStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
