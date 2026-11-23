<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pet extends Model
{
    use HasFactory;

    protected $guarded = ["id"];

    protected function casts(): array
    {
        return ["date_of_birth" => "date", "weight_kg" => "decimal:2", "archived_at" => "datetime", "sterilized_at" => "date",
            "deceased_at" => "date", "annual_vaccination" => "boolean", "rabies_vaccinated" => "boolean", "special_diet" => "boolean",
            "aggressive" => "boolean", "is_deceased" => "boolean", "euthanized" => "boolean"];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, "user_id");
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function speciesLabel(): string
    {
        return self::SPECIES[$this->species] ?? (string) $this->species;
    }

    public const SPECIES = ["dog" => "Câine", "cat" => "Pisică", "rodent" => "Rozătoare", "bird" => "Pasăre", "other" => "Altă specie"];

    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class)->orderByDesc("occurred_at");
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ConsultationAttachment::class)->latest();
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** Numarul fisei: cel din SoftVet pentru pacientii mutati, altfel ID-ul nostru. */
    public function fileNumber(): string
    {
        return "#".($this->record_number ?? $this->id);
    }

    /** Varsta in ani si luni, din data nasterii. */
    public function ageLabel(): ?string
    {
        if (! $this->date_of_birth || $this->date_of_birth->isFuture()) {
            return null;
        }
        $diff = $this->date_of_birth->diff(now());
        $parts = array_filter([$diff->y ? $diff->y." ".($diff->y === 1 ? "an" : "ani") : null, $diff->m ? $diff->m." ".($diff->m === 1 ? "lună" : "luni") : null]);

        return $parts ? implode(" ", $parts) : "sub o lună";
    }

    /** Greutatile din consultatii, in ordine cronologica, pentru graficul din fisa. */
    public function weightHistory(): array
    {
        return $this->consultations()->reorder("occurred_at")->whereNotNull("weight_kg")->where("weight_kg", ">", 0)
            ->get(["occurred_at", "weight_kg"])->map(fn ($c) => ["date" => $c->occurred_at->format("d.m.Y"), "kg" => (float) $c->weight_kg])->all();
    }
}
