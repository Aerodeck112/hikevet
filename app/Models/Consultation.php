<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** O consultatie din fisa pacientului: anamneza, examen clinic, diagnostic, tratament, recomandari. */
class Consultation extends Model
{
    protected $guarded = ['id'];

    /** Campurile medicale, in ordinea din fisa; folosite la formular, tiparire si jurnal. */
    public const SECTIONS = [
        'reason' => 'Motivul vizitei',
        'history' => 'Anamneză / istoric',
        'exam' => 'Examen clinic',
        'assessment' => 'Consultație',
        'diagnosis' => 'Diagnostic prezumtiv',
        'diagnosis_confirmed' => 'Diagnostic de certitudine',
        'anesthesia' => 'Anestezie',
        'treatment' => 'Tratament',
        'plan' => 'Plan',
        'recommendations' => 'Recomandări',
    ];

    public const VITALS = [
        'temperature' => ['Temperatură', '°C'],
        'weight_kg' => ['Greutate', 'kg'],
        'body_condition' => ['Scor condiție corporală', '/9'],
        'pulse' => ['Puls', ''],
        'respiration' => ['Respirație', ''],
        'mucous' => ['Mucoase', ''],
        'lymph_nodes' => ['Limfonoduli', ''],
        'skin' => ['Piele și blană', ''],
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'closed_at' => 'datetime', 'temperature' => 'decimal:1',
            'weight_kg' => 'decimal:2', 'body_condition' => 'decimal:1'];
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(TeamMember::class, 'team_member_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ConsultationAttachment::class);
    }

    public function doctorLabel(): string
    {
        return $this->doctor?->name ?? $this->doctor_name ?? '–';
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    /** Rezumat scurt pentru liste: diagnosticul, altfel motivul sau serviciile. */
    public function summary(int $limit = 90): string
    {
        foreach (['diagnosis_confirmed', 'diagnosis', 'reason', 'services_text', 'assessment', 'exam', 'treatment', 'history', 'plan', 'recommendations'] as $field) {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $this->{$field})), " |\t");
            if ($text !== '') {
                return \Illuminate\Support\Str::limit($text, $limit);
            }
        }

        return '–';
    }
}
