<?php

namespace App\Services\Medical;

use App\Enums\FlowStatus;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Pet;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Consultatiile din fisa pacientului. Orice modificare ramane in jurnal (inainte / dupa);
 * o consultatie inchisa se poate redeschide doar explicit, cu motiv.
 */
class MedicalRecords
{
    public function __construct(private ReceptionFlow $flow) {}

    public function open(Pet $pet, array $data, ?User $actor = null, ?Appointment $appointment = null): Consultation
    {
        return DB::transaction(function () use ($pet, $data, $actor, $appointment) {
            $consultation = $pet->consultations()->create(array_merge($this->only($data), [
                'user_id' => $pet->user_id,
                'appointment_id' => $appointment?->id,
                'occurred_at' => $data['occurred_at'] ?? now(),
                'status' => 'open',
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]));
            $this->syncPetWeight($pet, $consultation);
            if ($appointment) {
                if (! $appointment->pet_id) {
                    $appointment->forceFill(['pet_id' => $pet->id])->save();
                }
                $this->flow->move($appointment, FlowStatus::InRoom, $actor, 'Consultație deschisă');
            }
            Audit::log('consultation.created', $consultation, 'Consultație deschisă pentru '.$pet->name, null, null, $pet->user_id);

            return $consultation;
        });
    }

    public function update(Consultation $consultation, array $data, ?User $actor = null): Consultation
    {
        $data = $this->only($data);
        $before = array_intersect_key($consultation->getOriginal(), $data);
        $consultation->fill($data + ['updated_by' => $actor?->id]);
        $changed = array_intersect_key($consultation->getDirty(), $data);
        $consultation->save();
        if ($changed) {
            $this->syncPetWeight($consultation->pet, $consultation);
            Audit::log('consultation.updated', $consultation, 'Consultație modificată ('.implode(', ', array_keys($changed)).')',
                array_intersect_key($before, $changed), $changed, $consultation->user_id);
        }

        return $consultation;
    }

    /** Inchide consultatia; programarea legata trece la „De incasat”. */
    public function close(Consultation $consultation, ?User $actor = null): void
    {
        $consultation->forceFill(['status' => 'closed', 'closed_at' => now(), 'updated_by' => $actor?->id])->save();
        if ($consultation->appointment) {
            $this->flow->move($consultation->appointment, FlowStatus::ToCollect, $actor, 'Consultație încheiată');
        }
        Audit::log('consultation.closed', $consultation, 'Consultație încheiată', null, null, $consultation->user_id);
    }

    public function reopen(Consultation $consultation, string $reason, ?User $actor = null): void
    {
        $consultation->forceFill(['status' => 'open', 'closed_at' => null, 'updated_by' => $actor?->id])->save();
        Audit::log('consultation.reopened', $consultation, 'Consultație redeschisă: '.$reason, null, null, $consultation->user_id);
    }

    private function only(array $data): array
    {
        $fields = array_merge(array_keys(Consultation::SECTIONS), array_keys(Consultation::VITALS),
            ['team_member_id', 'doctor_name', 'occurred_at', 'services_text', 'internal_notes']);

        return array_intersect_key($data, array_flip($fields));
    }

    /** Greutatea din cea mai recenta consultatie devine greutatea curenta a animalului. */
    private function syncPetWeight(Pet $pet, Consultation $consultation): void
    {
        if ($consultation->weight_kg && (float) $consultation->weight_kg > 0
            && ! $pet->consultations()->where('occurred_at', '>', $consultation->occurred_at)->whereNotNull('weight_kg')->where('weight_kg', '>', 0)->exists()) {
            $pet->forceFill(['weight_kg' => $consultation->weight_kg])->save();
        }
    }
}
