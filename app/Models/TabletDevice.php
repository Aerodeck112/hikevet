<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** O tableta de receptie asociata cu platforma. Tokenul sta doar in cookie-ul tabletei; aici se pastreaza amprenta lui. */
class TabletDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subSeconds(20));
    }

    public function screenLabel(): string
    {
        return match ($this->screen) {
            'idle' => 'Pauză (slide-uri)',
            'home' => 'Ecranul de start',
            'code' => 'Introduce codul',
            'document' => 'Semnează un consimțământ',
            'contract' => 'Completează un abonament',
            'done' => 'Mulțumire după semnare',
            default => '–',
        };
    }
}
