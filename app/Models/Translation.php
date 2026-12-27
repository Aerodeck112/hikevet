<?php

namespace App\Models;

use App\Services\Translations\ContentTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** O traducere a unui camp de continut (ex. Service #3, body, en). */
class Translation extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (Translation $t) {
            $t->value = ContentTranslations::safe((string) $t->field, (string) $t->value);
        });
        static::saved(fn () => ContentTranslations::flush());
        static::deleted(fn () => ContentTranslations::flush());
    }

    public function translatable(): MorphTo
    {
        return $this->morphTo();
    }
}
