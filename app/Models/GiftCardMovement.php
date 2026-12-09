<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Miscare pe un card cadou: activare, plata cu cardul, anulare. Nu se modifica si nu se sterge. */
class GiftCardMovement extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance_after' => 'decimal:2'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class, 'gift_card_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'activare' => 'Activare',
            'folosire' => 'Plată cu cardul',
            'anulare' => 'Anulare',
            default => $this->type,
        };
    }
}
