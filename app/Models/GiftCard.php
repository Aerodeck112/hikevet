<?php

namespace App\Models;

use App\Enums\GiftCardStatus;
use App\Support\CardSerial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiftCard extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => GiftCardStatus::class,
            'value' => 'decimal:2',
            'balance' => 'decimal:2',
            'activated_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(GiftCardMovement::class)->orderByDesc('id');
    }

    /** Cauta dupa serie asa cum o tasteaza cititorul de coduri (cu sau fara cratime, litere mici sau mari). */
    public function scopeSerialLike(Builder $query, string $search): Builder
    {
        return CardSerial::whereLike($query, $search);
    }
}
