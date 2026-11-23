<?php

namespace App\Services\Medical;

use App\Enums\AppointmentStatus;
use App\Enums\FlowStatus;
use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Fluxul de receptie pe ziua curenta: cine a venit, cine e in cabinet, ce e de incasat. */
class ReceptionFlow
{
    /** Programarile unei zile, grupate pe coloanele fluxului. */
    public function board(?CarbonInterface $day = null): array
    {
        $day ??= now();
        $items = Appointment::query()->with(['doctor', 'pet', 'consultation'])
            ->whereBetween('starts_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->orderBy('starts_at')->get();

        $board = [];
        foreach (FlowStatus::cases() as $status) {
            $board[$status->value] = $items->filter(fn (Appointment $a) => $this->statusOf($a) === $status)->values();
        }

        return $board;
    }

    /** Cererile anulate apar la „Anulate” chiar daca nu au trecut prin flux. */
    public function statusOf(Appointment $appointment): FlowStatus
    {
        if (in_array($appointment->status, [AppointmentStatus::Cancelled, AppointmentStatus::NoShow], true)) {
            return FlowStatus::Cancelled;
        }

        return $appointment->flow_status ?? FlowStatus::Scheduled;
    }

    /** Muta programarea in alta coloana si noteaza cine a facut-o. */
    public function move(Appointment $appointment, FlowStatus $to, ?User $actor = null, ?string $note = null): void
    {
        $from = $this->statusOf($appointment);
        if ($from === $to) {
            return;
        }

        DB::transaction(function () use ($appointment, $from, $to, $actor, $note) {
            $changes = ['flow_status' => $to, 'flow_changed_at' => now()];
            if ($to === FlowStatus::Cancelled && ! in_array($appointment->status, [AppointmentStatus::Cancelled, AppointmentStatus::NoShow], true)) {
                $changes += ['status' => AppointmentStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $note ?: 'Anulată la recepție'];
            }
            if ($from === FlowStatus::Cancelled && $to === FlowStatus::Scheduled) {
                $changes += ['status' => AppointmentStatus::Confirmed, 'cancelled_at' => null, 'cancel_reason' => null];
            }
            if ($to === FlowStatus::Done && $appointment->status !== AppointmentStatus::Completed) {
                $changes['status'] = AppointmentStatus::Completed;
            }
            $appointment->forceFill($changes)->save();
            $appointment->flowEvents()->create([
                'from_status' => $from->value, 'to_status' => $to->value,
                'user_id' => $actor?->id, 'user_name' => $actor?->name, 'note' => $note, 'created_at' => now(),
            ]);
        });
    }

    /** „(x) Reset”: inapoi la starea initiala. */
    public function reset(Appointment $appointment, ?User $actor = null): void
    {
        $this->move($appointment, FlowStatus::Scheduled, $actor, 'Resetare');
    }

    public function history(Appointment $appointment): Collection
    {
        return $appointment->flowEvents()->get();
    }
}
