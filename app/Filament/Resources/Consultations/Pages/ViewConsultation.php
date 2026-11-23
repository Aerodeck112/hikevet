<?php

namespace App\Filament\Resources\Consultations\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Consultations\ConsultationResource;
use App\Filament\Resources\Patients\PatientResource;
use App\Services\Medical\MedicalRecords;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewConsultation extends ViewRecord
{
    protected static string $resource = ConsultationResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Consultație · '.$this->record->pet->name.' · '.$this->record->occurred_at->format('d.m.Y');
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Continuă consultația'),
            Action::make('reopen')->label('Redeschide')->icon('heroicon-o-lock-open')->color('warning')
                ->visible(fn () => $this->record->isClosed() && auth()->user()?->can(Permission::MEDICAL_NOTES))
                ->modalDescription('Consultația încheiată devine din nou editabilă. Motivul rămâne în jurnal, iar fiecare modificare se înregistrează cu valoarea de dinainte.')
                ->schema([TextInput::make('reason')->label('Motivul redeschiderii')->required()->maxLength(190)])
                ->action(function (array $data) {
                    app(MedicalRecords::class)->reopen($this->record, $data['reason'], auth()->user());
                    $this->redirect(ConsultationResource::getUrl('edit', ['record' => $this->record]));
                }),
            Action::make('print')->label('Tipărește')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('admin.medical.print', $this->record))->openUrlInNewTab(),
            Action::make('patient')->label('Fișa pacientului')->icon('heroicon-o-folder-open')->color('gray')
                ->url(fn () => PatientResource::getUrl('view', ['record' => $this->record->pet_id])),
        ];
    }
}
