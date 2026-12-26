<?php

namespace App\Models;

use App\Enums\Flow\TaskPriority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O alerta catre o persoana (user_id) sau catre un grup (audience: rolul, ori „all” pentru toata echipa).
 * Vazuta nu inseamna preluata: repetarile se opresc doar cand sarcina e preluata, anulata sau incheiata.
 */
class StaffAlert extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['priority' => TaskPriority::class, 'seen_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Alertele livrate se pastreaza 60 de zile; istoricul sarcinilor ramane in clinic_task_events. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(60));
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ClinicTask::class, 'clinic_task_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
