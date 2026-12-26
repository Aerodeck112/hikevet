<?php

namespace App\Models;

use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** O sarcina din circuitul pacientului (sau administrativa, fara pacient). Istoricul complet sta in clinic_task_events. */
class ClinicTask extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'medical', 'priority' => 'normala', 'status' => 'deschisa', 'requires_validation' => false, 'mandatory' => true, 'alert_count' => 0, 'version' => 1];

    protected function casts(): array
    {
        return [
            'priority' => TaskPriority::class, 'status' => TaskStatus::class, 'requires_validation' => 'boolean', 'mandatory' => 'boolean',
            'checklist' => 'array', 'results' => 'array', 'scheduled_at' => 'datetime', 'due_claim_at' => 'datetime', 'due_start_at' => 'datetime',
            'due_done_at' => 'datetime', 'repeat_until' => 'datetime', 'claimed_at' => 'datetime', 'started_at' => 'datetime', 'done_at' => 'datetime',
            'validated_at' => 'datetime', 'last_alert_at' => 'datetime', 'escalated_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(TaskTemplate::class, 'template_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function doctorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'clinic_task_participants')->withPivot('created_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ClinicTaskEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** Sarcina programata care inca nu a ajuns la termen nu suna. */
    public function isDue(): bool
    {
        return $this->scheduled_at === null || $this->scheduled_at->lte(now());
    }

    /** „Întârziată”: termenul etapei curente a trecut. Intoarce etapa depasita sau null. */
    public function overdueStage(): ?string
    {
        $now = now();

        return match (true) {
            $this->status === TaskStatus::Open && $this->due_claim_at && $this->due_claim_at->lt($now) => 'preluare',
            $this->status === TaskStatus::Claimed && $this->due_start_at && $this->due_start_at->lt($now) => 'incepere',
            in_array($this->status, [TaskStatus::InProgress, TaskStatus::Returned], true) && $this->due_done_at && $this->due_done_at->lt($now) => 'finalizare',
            default => null,
        };
    }

    /** Timpii din specificatie (secunde): pana la preluare, asteptare dupa preluare, executie, total, pana la validare. */
    public function timings(): array
    {
        $from = $this->scheduled_at && $this->scheduled_at->gt($this->created_at) ? $this->scheduled_at : $this->created_at;
        $diff = fn ($a, $b) => $a && $b ? max(0, (int) $a->diffInSeconds($b)) : null;

        return [
            'claim' => $diff($from, $this->claimed_at),
            'wait' => $diff($this->claimed_at, $this->started_at),
            'work' => $diff($this->started_at, $this->done_at),
            'total' => $diff($from, $this->done_at),
            'validation' => $diff($this->done_at, $this->validated_at),
        ];
    }

    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '–';
        }

        return $seconds >= 3600 ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60) : sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    public function subjectLabel(): string
    {
        return $this->visit ? $this->visit->petLabel() : 'Administrativ';
    }
}
