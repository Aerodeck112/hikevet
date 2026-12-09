<?php

namespace App\Enums;

/** Starea unui card cadou fizic. Cardul se tipareste gol; valoarea se incarca la recepție, la vanzare. */
enum GiftCardStatus: string
{
    case Available = 'disponibil';
    case Active = 'activ';
    case Spent = 'epuizat';
    case Cancelled = 'anulat';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponibil (nevândut)',
            self::Active => 'Activ',
            self::Spent => 'Folosit integral',
            self::Cancelled => 'Anulat',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Available => 'gray',
            self::Active => 'success',
            self::Spent => 'info',
            self::Cancelled => 'danger',
        };
    }
}
