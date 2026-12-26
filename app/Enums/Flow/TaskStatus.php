<?php

namespace App\Enums\Flow;

/** Starea unei sarcini. „Întârziată” nu e o stare salvata: se calculeaza din termene. */
enum TaskStatus: string
{
    case Open = 'deschisa';
    case Claimed = 'preluata';
    case InProgress = 'in_curs';
    case Done = 'executata';
    case Validated = 'validata';
    case Returned = 'retrimisa';
    case Blocked = 'blocata';
    case Cancelled = 'anulata';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'De preluat',
            self::Claimed => 'Preluată',
            self::InProgress => 'În curs',
            self::Done => 'Executată',
            self::Validated => 'Validată',
            self::Returned => 'Retrimisă pentru corectare',
            self::Blocked => 'Blocată',
            self::Cancelled => 'Anulată',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Claimed => 'info',
            self::InProgress => 'info',
            self::Done => 'success',
            self::Validated => 'success',
            self::Returned => 'danger',
            self::Blocked => 'danger',
            self::Cancelled => 'gray',
        };
    }

    /** Sarcina mai cere ceva de la executant. */
    public function isActive(): bool
    {
        return in_array($this, [self::Open, self::Claimed, self::InProgress, self::Returned, self::Blocked], true);
    }

    /** Sarcina are un responsabil care lucreaza la ea. */
    public function isOwned(): bool
    {
        return in_array($this, [self::Claimed, self::InProgress, self::Returned, self::Blocked], true);
    }
}
