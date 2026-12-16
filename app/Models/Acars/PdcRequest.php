<?php

namespace App\Models\Acars;

use App\Acars\Pdc\PdcStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PdcRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'acars_station_id',
        'callsign',
        'status',
        'request_text',
        'clearance',
        'clearance_message_id',
        'user_id',
    ];

    protected $casts = [
        'status' => PdcStatus::class,
        'clearance_message_id' => 'integer',
        'user_id' => 'integer',
    ];

    public function station(): BelongsTo
    {
        return $this->belongsTo(AcarsStation::class, 'acars_station_id');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', '<>', PdcStatus::Expired);
    }

    public function isPending(): bool
    {
        return in_array($this->status, PdcStatus::pending(), true);
    }

    public function toPluginArray(): array
    {
        return [
            'id' => $this->id,
            'airfield' => $this->station->callsign,
            'callsign' => $this->callsign,
            'status' => $this->status->value,
            'request_text' => $this->request_text,
            'clearance' => $this->clearance,
            'requested_at' => $this->created_at->toDateTimeString(),
            'updated_at' => $this->updated_at->toDateTimeString(),
        ];
    }
}
