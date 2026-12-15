<?php

namespace Database\Factories\Acars;

use App\Models\Acars\AcarsStation;
use App\Models\Airfield\Airfield;
use Illuminate\Database\Eloquent\Factories\Factory;

class AcarsStationFactory extends Factory
{
    protected $model = AcarsStation::class;

    public function definition(): array
    {
        return [
            'airfield_id' => Airfield::factory(),
            'callsign' => fn (array $attributes) => Airfield::findOrFail($attributes['airfield_id'])->code,
            'active' => false,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => ['active' => true, 'next_poll_at' => now()]);
    }
}
