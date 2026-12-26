<?php

namespace App\Models;

use App\Enums\Flow\FinancialStatus;
use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use App\Enums\Flow\VisitStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Episodul medical al unei vizite: un singur rand pentru pacient, programare, sarcini, servicii si incasare.
 * Starea clinica (status), locatia (room_id), sarcinile si starea financiara se tin separat.
 */
class Visit extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'asteptare', 'financial_status' => 'deschis', 'priority' => 'normala', 'walk_in' => false];

    protected function casts(): array
    {
        return [
            'status' => VisitStatus::class, 'financial_status' => FinancialStatus::class, 'priority' => TaskPriority::class,
            'walk_in' => 'boolean', 'arrived_at' => 'datetime', 'called_at' => 'datetime', 'clinical_closed_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(TeamMember::class, 'team_member_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ClinicTask::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(VisitEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /** Numele afisat: animalul, apoi proprietarul. */
    public function title(): string
    {
        return trim(($this->pet?->name ?? $this->pet_name ?? '').(($this->client?->name ?? $this->client_name) ? ' · '.($this->client?->name ?? $this->client_name) : ''), ' ·') ?: 'Vizita '.$this->code;
    }

    public function petLabel(): string
    {
        return $this->pet?->name ?? $this->pet_name ?? ($this->client?->name ?? $this->client_name ?? 'Pacient');
    }

    /**
     * Etapa afisata pe panouri, din cele patru dimensiuni: Finalizat > De încasat > Validare > starea clinica.
     * „Validare” = exista sarcini executate care asteapta medicul.
     */
    public function stage(): string
    {
        if ($this->closed_at) {
            return 'finalizat';
        }
        if ($this->status === VisitStatus::Cancelled) {
            return 'anulata';
        }
        if ($this->status === VisitStatus::ClinicallyClosed) {
            return 'de_incasat';
        }
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();
        if ($this->status !== VisitStatus::Hospitalized && $tasks->contains(fn (ClinicTask $t) => $t->status === TaskStatus::Done && $t->requires_validation)
            && ! $tasks->contains(fn (ClinicTask $t) => $t->status->isActive() && $t->kind === 'medical')) {
            return 'validare';
        }

        return $this->status->value;
    }

    public static function stageLabel(string $stage): string
    {
        return [
            'asteptare' => 'În așteptare', 'consultatie' => 'Consultație', 'investigatii' => 'Investigații', 'validare' => 'Validare medicală',
            'internat' => 'Internat', 'de_incasat' => 'De încasat', 'finalizat' => 'Finalizat', 'anulata' => 'Anulată',
        ][$stage] ?? $stage;
    }

    /** Minute de la ultima schimbare de etapa (pentru „Timp” pe panou). */
    public function minutesInStage(): int
    {
        $since = $this->clinical_closed_at && ! $this->closed_at ? $this->clinical_closed_at
            : ($this->events()->whereIn('kind', ['status', 'arrived'])->latest('id')->value('created_at') ?? $this->arrived_at ?? $this->created_at);

        return (int) max(0, Carbon::parse($since)->diffInMinutes(now()));
    }
}
