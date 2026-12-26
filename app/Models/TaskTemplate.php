<?php

namespace App\Models;

use App\Enums\Flow\TaskPriority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sablon reutilizabil de sarcina: instructiuni, checklist, termene, recurenta (de exemplu monitorizare ATI). */
class TaskTemplate extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'medical', 'priority' => 'normala', 'requires_validation' => false, 'mandatory' => true, 'is_active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['priority' => TaskPriority::class, 'requires_validation' => 'boolean', 'mandatory' => 'boolean', 'is_active' => 'boolean', 'checklist' => 'array'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
