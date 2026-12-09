<?php

namespace App\Models;

use App\Enums\SubscriptionCardStatus;
use App\Support\CardSerial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionCard extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => SubscriptionCardStatus::class, 'assigned_at' => 'datetime'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function scopeSerialLike(Builder $query, string $search): Builder
    {
        return CardSerial::whereLike($query, $search);
    }
}
