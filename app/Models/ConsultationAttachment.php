<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Analize, imagini si documente din fisa pacientului. Fisierele stau pe discul privat, nu in public. */
class ConsultationAttachment extends Model
{
    protected $guarded = ['id'];

    public const KINDS = ['analiza' => 'Analize', 'imagine' => 'Imagistică / foto', 'document' => 'Document'];

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
