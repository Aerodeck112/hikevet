<?php

namespace App\Enums\Flow;

/** Disponibilitatea incaperii, pastrata separat de locatia pacientului. */
enum RoomStatus: string
{
    case Free = 'disponibil';
    case Occupied = 'ocupat';
    case Reserved = 'rezervat';
    case Cleaning = 'curatare';
    case Unavailable = 'indisponibil';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Disponibil',
            self::Occupied => 'Ocupat',
            self::Reserved => 'Rezervat',
            self::Cleaning => 'În curățare',
            self::Unavailable => 'Indisponibil',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Free => 'success',
            self::Occupied => 'info',
            self::Reserved => 'warning',
            self::Cleaning => 'warning',
            self::Unavailable => 'gray',
        };
    }

    public static function kinds(): array
    {
        return [
            'cabinet' => 'Cabinet',
            'asteptare' => 'Sală de așteptare',
            'laborator' => 'Laborator',
            'radiologie' => 'Radiologie / imagistică',
            'chirurgie' => 'Chirurgie',
            'ati' => 'ATI / internare',
            'receptie' => 'Recepție',
            'alta' => 'Altă încăpere',
        ];
    }
}
