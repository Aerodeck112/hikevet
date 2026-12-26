<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Istoricul vizitei (stare, locatie, financiar, derogari). Se adauga doar; nu se modifica din aplicatie. */
class VisitEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function label(): string
    {
        return ['arrived' => 'A sosit', 'location' => 'Locație', 'status' => 'Stare clinică', 'finance' => 'Financiar', 'override' => 'Derogare la încheierea medicală',
            'closed' => 'Vizită închisă', 'cancelled' => 'Anulată', 'created' => 'Creată'][$this->kind] ?? $this->kind;
    }
}
