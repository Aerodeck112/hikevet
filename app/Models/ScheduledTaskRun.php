<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/** O rulare a unei sarcini programate. Rularile reusite se pastreaza 3 zile, erorile 30 de zile. */
class ScheduledTaskRun extends Model
{
    use Prunable;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'ok' => 'boolean'];
    }

    public function prunable(): Builder
    {
        return static::query()->where(fn ($q) => $q->where('started_at', '<', now()->subDays(3))->where('ok', true))
            ->orWhere('started_at', '<', now()->subDays(30));
    }
}
