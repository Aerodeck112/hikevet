<?php

namespace App\Enums\Flow;

use App\Support\Settings;

/** Prioritatea sarcinii. Intervalele de repetare si escaladare sunt valori initiale, modificabile din Setări flux. */
enum TaskPriority: string
{
    case Urgent = 'urgenta';
    case High = 'prioritara';
    case Normal = 'normala';
    case Scheduled = 'programata';

    public function label(): string
    {
        return match ($this) {
            self::Urgent => 'URGENȚĂ',
            self::High => 'Prioritară',
            self::Normal => 'Normală',
            self::Scheduled => 'Programată',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Urgent => 'danger',
            self::High => 'warning',
            self::Normal => 'gray',
            self::Scheduled => 'info',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Urgent => 0,
            self::High => 1,
            self::Normal => 2,
            self::Scheduled => 3,
        };
    }

    /** Valorile propuse in specificatie (secunde): repetare cat timp nu e preluata, escaladare catre medic. */
    public function defaults(): array
    {
        return match ($this) {
            self::Urgent => ['repeat' => 30, 'escalate' => 60],
            self::High => ['repeat' => 120, 'escalate' => 300],
            self::Normal => ['repeat' => 300, 'escalate' => 900],
            self::Scheduled => ['repeat' => 300, 'escalate' => 600],
        };
    }

    public function repeatSeconds(): int
    {
        return max(15, (int) Settings::get('flow.repeat.'.$this->value, $this->defaults()['repeat']));
    }

    public function escalateSeconds(): int
    {
        return max(30, (int) Settings::get('flow.escalate.'.$this->value, $this->defaults()['escalate']));
    }
}
