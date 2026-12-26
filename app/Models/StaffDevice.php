<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Telefon (sau tableta) al echipei, activat de clinica. Tokenul sta doar pe dispozitiv; aici se pastreaza amprenta lui. */
class StaffDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'push_token'];

    protected function casts(): array
    {
        return ['user_since' => 'datetime', 'last_activity_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime',
            'push_token_at' => 'datetime', 'last_push_at' => 'datetime'];
    }

    public function currentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_user_id');
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subSeconds(45));
    }
}
