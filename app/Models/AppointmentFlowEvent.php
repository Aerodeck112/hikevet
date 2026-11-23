<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Istoricul mutarilor din „Flux recepție”: cine, cand, din ce stare in ce stare. */
class AppointmentFlowEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
