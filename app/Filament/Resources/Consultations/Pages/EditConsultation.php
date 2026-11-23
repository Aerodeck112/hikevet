<?php

namespace App\Filament\Resources\Consultations\Pages;

use App\Filament\Resources\Consultations\ConsultationResource;
use App\Filament\Resources\Patients\PatientResource;
use App\Services\Medical\MedicalRecords;
use Filament\Actions\Action;
use Illuminate\Contracts\Support\Htmlable;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditConsultation extends EditRecord
{
    protected static string $resource = ConsultationResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Consultație · '.$this->record->pet->name;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        unset($data['pet_id']);

        return app(MedicalRecords::class)->update($record, $data, auth()->user());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('close')->label('Încheie consultația')->icon('heroicon-o-check-circle')->color('success')
                ->requiresConfirmation()->modalDescription('Se salvează ce ai completat, consultația devine doar pentru citire, iar programarea trece la „De încasat”.')
                ->action(function () {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    app(MedicalRecords::class)->close($this->record->refresh(), auth()->user());
                    $this->redirect(PatientResource::getUrl('view', ['record' => $this->record->pet_id]));
                }),
            Action::make('print')->label('Tipărește')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('admin.medical.print', $this->record))->openUrlInNewTab(),
            Action::make('patient')->label('Fișa pacientului')->icon('heroicon-o-folder-open')->color('gray')
                ->url(fn () => PatientResource::getUrl('view', ['record' => $this->record->pet_id])),
        ];
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
