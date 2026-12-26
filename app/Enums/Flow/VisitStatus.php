<?php

namespace App\Enums\Flow;

/** Starea clinica a vizitei (episodului). Separata de locatie, de sarcini si de starea financiara. */
enum VisitStatus: string
{
    case Waiting = 'asteptare';
    case Consultation = 'consultatie';
    case Investigations = 'investigatii';
    case Hospitalized = 'internat';
    case ClinicallyClosed = 'incheiata_medical';
    case Cancelled = 'anulata';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'În așteptare',
            self::Consultation => 'Consultație',
            self::Investigations => 'Investigații',
            self::Hospitalized => 'Internat',
            self::ClinicallyClosed => 'Încheiată medical',
            self::Cancelled => 'Anulată',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Waiting => 'warning',
            self::Consultation => 'info',
            self::Investigations => 'purple',
            self::Hospitalized => 'gray',
            self::ClinicallyClosed => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** Vizita e inca in lucru din punct de vedere medical. */
    public function isClinicallyOpen(): bool
    {
        return in_array($this, [self::Waiting, self::Consultation, self::Investigations, self::Hospitalized], true);
    }
}
