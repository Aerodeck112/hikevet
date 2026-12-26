<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Istoricul sarcinii: creare, preluare, executie, validari, retrimiteri (cu versiunea rezultatelor), transferuri, alerte. */
class ClinicTaskEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ClinicTask::class, 'clinic_task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return [
            'created' => 'Creată', 'claimed' => 'Preluată', 'claim_rejected' => 'Preluare respinsă (altcineva a preluat-o)', 'started' => 'Începută',
            'done' => 'Executată', 'validated' => 'Validată', 'returned' => 'Retrimisă pentru corectare', 'blocked' => 'Blocată', 'unblocked' => 'Deblocată',
            'transferred' => 'Transferată', 'cancelled' => 'Anulată', 'alert' => 'Alertă trimisă', 'escalated' => 'Escaladată la medic',
            'overdue' => 'Termen depășit', 'participant' => 'Participant adăugat', 'help' => 'Cerere de ajutor', 'released' => 'Eliberată',
        ][$this->kind] ?? $this->kind;
    }
}
