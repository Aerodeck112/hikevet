<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Slide din pauza tabletei: certificare a clinicii, reclama (de exemplu TBI Bank) sau anunt. */
class TabletSlide extends Model
{
    public const KINDS = ['certificare' => 'Certificare', 'reclama' => 'Reclamă', 'anunt' => 'Anunț'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function scopeShowing(Builder $query): Builder
    {
        return $query->where('active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
            ->orderBy('sort')->orderBy('id');
    }

    public function mediaUrl(): ?string
    {
        return $this->media_path ? Storage::disk('public')->url($this->media_path) : null;
    }
}
