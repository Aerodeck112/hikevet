<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Filament\Resources\Patients\PatientResource;
use App\Support\Audit;
use Filament\Resources\Pages\CreateRecord;

class CreatePatient extends CreateRecord
{
    protected static string $resource = PatientResource::class;

    protected function afterCreate(): void
    {
        Audit::log('pet.created', $this->record, 'Pacient nou: '.$this->record->name, null, null, $this->record->user_id);
    }

    protected function getRedirectUrl(): string
    {
        return PatientResource::getUrl('view', ['record' => $this->record]);
    }
}
