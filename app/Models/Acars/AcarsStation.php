<?php

namespace App\Models\Acars;

use App\Models\Airfield\Airfield;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class AcarsStation extends Model
{
    use HasFactory;

    protected $fillable = [
        'airfield_id',
        'callsign',
        'active',
        'next_poll_at',
        'lock_error_at',
    ];

    protected $casts = [
        'active' => 'boolean',
        'next_poll_at' => 'datetime',
        'lock_error_at' => 'datetime',
        'last_message_id' => 'integer',
    ];

    public function airfield(): BelongsTo
    {
        return $this->belongsTo(Airfield::class);
    }

    public function nextMessageId(): int
    {
        return DB::transaction(function () {
            $station = static::lockForUpdate()->findOrFail($this->id);
            $station->increment('last_message_id');

            return $this->last_message_id = $station->last_message_id;
        });
    }
}
