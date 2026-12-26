<?php

namespace App\Models;

use App\Enums\Flow\RoomStatus;
use App\Enums\Flow\VisitStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** O incapere a clinicii (cabinet, radiologie, ATI...). Disponibilitatea ei e separata de locatia pacientului. */
class Room extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'disponibil', 'kind' => 'cabinet', 'is_active' => true, 'auto_cleaning' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['status' => RoomStatus::class, 'status_changed_at' => 'datetime', 'is_active' => 'boolean', 'auto_cleaning' => 'boolean'];
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    /** Pacientii aflati acum in incapere (vizite deschise medical). */
    public function currentVisits(): HasMany
    {
        return $this->visits()->whereNull('closed_at')->whereIn('status', [VisitStatus::Consultation->value, VisitStatus::Investigations->value, VisitStatus::Hospitalized->value, VisitStatus::Waiting->value]);
    }

    public function kindLabel(): string
    {
        return RoomStatus::kinds()[$this->kind] ?? $this->kind;
    }
}
