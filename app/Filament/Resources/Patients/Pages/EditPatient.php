<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Filament\Resources\Patients\PatientResource;
use App\Support\Audit;
use Filament\Resources\Pages\EditRecord;

class EditPatient extends EditRecord
{
    protected static string $resource = PatientResource::class;

    private array $before = [];

    protected function beforeSave(): void
    {
        $this->before = $this->record->getOriginal();
    }

    protected function afterSave(): void
    {
        $changed = $this->record->getChanges();
        unset($changed['updated_at']);
        if ($changed) {
            Audit::log('pet.updated', $this->record, 'Date pacient modificate', array_intersect_key($this->before, $changed), $changed, $this->record->user_id);
        }
    }

    protected function getRedirectUrl(): string
    {
        return PatientResource::getUrl('view', ['record' => $this->record]);
    }
}
