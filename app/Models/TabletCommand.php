<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Comanda trimisa din admin spre tableta: deschide un consimtamant, deschide abonamentul, revino la pauza, reincarca. */
class TabletCommand extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'claimed_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
