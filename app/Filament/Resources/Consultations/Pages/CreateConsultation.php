<?php

namespace App\Filament\Resources\Consultations\Pages;

use App\Filament\Resources\Consultations\ConsultationResource;
use App\Models\Appointment;
use App\Models\Pet;
use App\Services\Medical\MedicalRecords;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** Consultatie noua: din fisa pacientului (?pet=) sau din fluxul de receptie (?appointment=). */
class CreateConsultation extends CreateRecord
{
    protected static string $resource = ConsultationResource::class;

    public ?int $appointmentId = null;

    public function mount(): void
    {
        $this->appointmentId = request()->integer('appointment') ?: null;
        parent::mount();
        if ($appointment = $this->appointment()) {
            $this->form->fill(array_filter([
                'pet_id' => $appointment->pet_id ?? request()->integer('pet') ?: null,
                'team_member_id' => $appointment->team_member_id,
                'occurred_at' => now(),
                'reason' => $appointment->notes,
            ]));
        }
    }

    private function appointment(): ?Appointment
    {
        return $this->appointmentId ? Appointment::find($this->appointmentId) : null;
    }

    public function getSubheading(): ?string
    {
        $a = $this->appointment();

        return $a ? 'Din programarea de la '.$a->starts_at->format('H:i').', '.$a->client_name.($a->pet_name ? ' · '.$a->pet_name : '') : null;
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(MedicalRecords::class)->open(Pet::findOrFail($data['pet_id']), $data, auth()->user(), $this->appointment());
    }

    protected function getRedirectUrl(): string
    {
        return ConsultationResource::getUrl('edit', ['record' => $this->record]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Consultația a fost deschisă. Poți continua să o completezi.';
    }
}
