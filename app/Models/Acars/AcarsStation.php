<?php

namespace App\Models\Acars;

use App\Models\Airfield\Airfield;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcarsStation extends Model
{
    use HasFactory;

    protected $fillable = [
        'airfield_id',
        'callsign',
        'active',
        'next_poll_at',
    ];

    protected $casts = [
        'active' => 'boolean',
        'next_poll_at' => 'datetime',
    ];

    public function airfield(): BelongsTo
    {
        return $this->belongsTo(Airfield::class);
    }
}
