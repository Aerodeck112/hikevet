<?php

namespace App\Enums;

/** Unde se afla pacientul azi, in clinica: coloanele din „Flux recepție”. */
enum FlowStatus: string
{
    case Scheduled = 'programat';
    case Waiting = 'asteptare';
    case InRoom = 'cabinet';
    case ToCollect = 'de_incasat';
    case Done = 'finalizat';
    case Cancelled = 'anulat';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Programări',
            self::Waiting => 'Așteptare',
            self::InRoom => 'Cabinet',
            self::ToCollect => 'De încasat',
            self::Done => 'Finalizate',
            self::Cancelled => 'Anulate',
        };
    }

    /** Ce inseamna coloana, pe scurt, pentru receptie. */
    public function hint(): string
    {
        return match ($this) {
            self::Scheduled => 'Încă nu au ajuns.',
            self::Waiting => 'Au ajuns și așteaptă să intre.',
            self::InRoom => 'Sunt în consultație.',
            self::ToCollect => 'Consultația s-a încheiat, plata nu.',
            self::Done => 'Încasate și închise.',
            self::Cancelled => 'Anulate sau neprezentate.',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'gray',
            self::Waiting => 'warning',
            self::InRoom => 'info',
            self::ToCollect => 'primary',
            self::Done => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** Butoanele de mutare manuala afisate pe card, ca in fluxul folosit pana acum. */
    public function nextSteps(): array
    {
        return match ($this) {
            self::Scheduled => [self::Waiting, self::InRoom, self::Cancelled],
            self::Waiting => [self::InRoom, self::Cancelled],
            self::InRoom => [self::ToCollect, self::Done],
            self::ToCollect => [self::Done],
            self::Done, self::Cancelled => [],
        };
    }
}
