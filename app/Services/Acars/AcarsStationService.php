<?php

namespace App\Services\Acars;

use App\Events\Acars\AcarsStationDeactivatedEvent;
use App\Models\Acars\AcarsStation;
use App\Models\Airfield\Airfield;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AcarsStationService
{
    /**
     * A station is active whilst any online controller has its airfield in their top-down.
     * Stations are created the first time their airfield is covered.
     */
    public function updateActiveStations(): void
    {
        $coveredAirfields = $this->coveredAirfields();

        $this->createMissingStations($coveredAirfields);

        AcarsStation::where('active', false)
            ->whereIn('airfield_id', $coveredAirfields)
            ->update(['active' => true, 'next_poll_at' => now()]);

        $this->deactivateStations(
            AcarsStation::where('active', true)->whereNotIn('airfield_id', $coveredAirfields)->get()
        );
    }

    private function coveredAirfields(): Collection
    {
        return DB::table('top_downs')
            ->join(
                'network_controller_positions',
                'network_controller_positions.controller_position_id',
                '=',
                'top_downs.controller_position_id'
            )
            ->distinct()
            ->pluck('top_downs.airfield_id');
    }

    private function deactivateStations(Collection $stations): void
    {
        $stations->each(function (AcarsStation $station) {
            $station->update(['active' => false, 'next_poll_at' => null]);
            event(new AcarsStationDeactivatedEvent($station));
        });
    }

    private function createMissingStations(Collection $airfieldIds): void
    {
        Airfield::whereIn('id', $airfieldIds)
            ->whereNotIn('id', AcarsStation::select('airfield_id'))
            ->get()
            ->each(fn (Airfield $airfield) => AcarsStation::create(
                ['airfield_id' => $airfield->id, 'callsign' => $airfield->code]
            ));
    }
}
