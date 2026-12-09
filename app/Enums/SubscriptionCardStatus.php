<?php

namespace App\Enums;

/** Starea unui card de abonament fizic: legat de cel mult un contract. */
enum SubscriptionCardStatus: string
{
    case Available = 'disponibil';
    case Assigned = 'alocat';
    case Cancelled = 'anulat';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponibil (nealocat)',
            self::Assigned => 'Alocat unui abonament',
            self::Cancelled => 'Anulat',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Available => 'gray',
            self::Assigned => 'success',
            self::Cancelled => 'danger',
        };
    }
}
