<?php

namespace App\Services\Acars;

use App\Events\Acars\AcarsStationDeactivatedEvent;
use App\Models\Acars\AcarsStation;
use App\Models\Airfield\Airfield;
use App\Models\Version\Version;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AcarsStationService
{
    private const PDC_RELEASE_CHANNEL = 'beta';

    private const PLUGIN_VERSION_MAX_AGE_MINUTES = 5;

    /**
     * A station is active whilst the controller providing delivery (lowest online in the top-down)
     * runs a beta plugin. Stations are created the first time their airfield is covered.
     */
    public function updateActiveStations(): void
    {
        $providers = $this->pdcDeliveryProviders();
        $coveredAirfields = $providers->keys();

        $this->createMissingStations($coveredAirfields);

        AcarsStation::where('active', false)
            ->whereIn('airfield_id', $coveredAirfields)
            ->get()
            ->each(function (AcarsStation $station) use ($providers) {
                $station->update(['active' => true, 'next_poll_at' => now()]);
                $provider = $providers->get($station->airfield_id);
                Log::info(sprintf(
                    'ACARS station %s activated, delivery provided by %d on plugin %s',
                    $station->callsign,
                    $provider->cid,
                    $provider->plugin_version
                ));
            });

        $this->deactivateStations(
            AcarsStation::where('active', true)->whereNotIn('airfield_id', $coveredAirfields)->get()
        );
    }

    /**
     * The controller providing delivery at each airfield, where they run a PDC-capable plugin, keyed by airfield.
     */
    private function pdcDeliveryProviders(): Collection
    {
        $pdcVersions = Version::whereRelation('pluginReleaseChannel', 'name', self::PDC_RELEASE_CHANNEL)
            ->pluck('version');
        $freshSince = Carbon::now()->subMinutes(self::PLUGIN_VERSION_MAX_AGE_MINUTES);

        return DB::table('top_downs')
            ->join(
                'network_controller_positions',
                'network_controller_positions.controller_position_id',
                '=',
                'top_downs.controller_position_id'
            )
            ->leftJoin('user', 'user.id', '=', 'network_controller_positions.cid')
            ->orderBy('top_downs.order')
            ->get([
                'top_downs.airfield_id',
                'network_controller_positions.cid',
                'user.plugin_version',
                'user.plugin_version_updated_at',
            ])
            ->unique('airfield_id')
            ->filter(fn (object $provider) => $pdcVersions->contains($provider->plugin_version) &&
                Carbon::parse($provider->plugin_version_updated_at)->gte($freshSince))
            ->keyBy('airfield_id');
    }

    private function deactivateStations(Collection $stations): void
    {
        $stations->each(function (AcarsStation $station) {
            $station->update(['active' => false, 'next_poll_at' => null]);
            Log::info(sprintf('ACARS station %s deactivated', $station->callsign));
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
