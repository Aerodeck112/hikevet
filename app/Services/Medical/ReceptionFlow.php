<?php

namespace App\Services\Medical;

use App\Enums\AppointmentStatus;
use App\Enums\Flow\VisitStatus;
use App\Enums\FlowStatus;
use App\Enums\Permission;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Flow\FlowException;
use App\Services\Flow\VisitFlow;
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
        if ($this->throughVisit($appointment, $from, $to, $actor, $note)) {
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

    /**
     * Din momentul sosirii, programarea are o vizita (episod) in Flux clinic; mutarile din acest panou trec prin vizita,
     * ca sa existe o singura sursa de adevar. Fara sarcini medicale, comportamentul ramane cel de pana acum.
     */
    private function throughVisit(Appointment $appointment, FlowStatus $from, FlowStatus $to, ?User $actor, ?string $note): bool
    {
        $flow = app(VisitFlow::class);
        $visit = $appointment->visit()->first();
        if (! $visit && ! in_array($to, [FlowStatus::Waiting, FlowStatus::InRoom], true)) {
            return false;
        }
        if ($visit && $visit->isClosed()) {
            throw new FlowException('Vizita este închisă în Flux clinic.');
        }
        if ($to === FlowStatus::Scheduled) {
            throw new FlowException('Pacientul a sosit deja; vizita continuă în Flux clinic.');
        }
        $visit ??= $flow->arrive($appointment, $actor);
        $hasMedicalTasks = $visit->tasks()->where('kind', 'medical')->exists();
        $needsDoctor = $hasMedicalTasks && ! $actor?->can(Permission::VISITS_CLINICAL);
        match ($to) {
            FlowStatus::Waiting => $visit->status === VisitStatus::Waiting ? null : $flow->setStatus($visit, VisitStatus::Waiting, $actor, $note),
            FlowStatus::InRoom => $flow->setStatus($visit, VisitStatus::Consultation, $actor, $note),
            FlowStatus::ToCollect, FlowStatus::Done => $needsDoctor
                ? throw new FlowException('Vizita are sarcini medicale: medicul o încheie din Flux clinic.')
                : null,
            FlowStatus::Cancelled => $flow->close($visit, $actor ?? throw new FlowException('Lipsește utilizatorul.'), 'neprezentat', $note ?: 'Anulată la recepție'),
            default => null,
        };
        if (in_array($to, [FlowStatus::ToCollect, FlowStatus::Done], true)) {
            if ($visit->status !== VisitStatus::ClinicallyClosed) {
                $flow->closeClinical($visit, $actor ?? throw new FlowException('Lipsește utilizatorul.'));
            }
            if ($to === FlowStatus::Done) {
                $flow->close($visit->refresh(), $actor, 'incasat', $note);
            }
        }

        return true;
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
