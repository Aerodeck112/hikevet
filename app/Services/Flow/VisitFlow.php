<?php

namespace App\Services\Flow;

use App\Enums\AppointmentStatus;
use App\Enums\Flow\FinancialStatus;
use App\Enums\Flow\RoomStatus;
use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use App\Enums\Flow\VisitStatus;
use App\Enums\FlowStatus;
use App\Models\Appointment;
use App\Models\ClinicTask;
use App\Models\Pet;
use App\Models\Room;
use App\Models\TeamMember;
use App\Models\User;
use App\Models\Visit;
use App\Services\Flow\Alerts\AlertDispatcher;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Circuitul pacientului: sosire → consultatie → investigatii → incheiere medicala → incasare → inchidere.
 * Revenirea la consultatie, internarea si plecarea inainte de final sunt permise, fara pierderea istoricului.
 * Fiecare pas scrie in visit_events; programarea din „Flux recepție” este tinuta sincron.
 */
class VisitFlow
{
    public function __construct(private readonly AlertDispatcher $alerts) {}

    /** Sosire confirmata dintr-o programare (un singur click). Daca vizita exista deja, o intoarce neschimbata. */
    public function arrive(Appointment $appointment, ?User $actor = null): Visit
    {
        if ($existing = Visit::where('appointment_id', $appointment->id)->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($appointment, $actor) {
            $pet = $appointment->pet_id ? Pet::find($appointment->pet_id) : null;
            $visit = Visit::create([
                'code' => $this->code(), 'appointment_id' => $appointment->id, 'pet_id' => $pet?->id, 'client_id' => $appointment->user_id ?? $pet?->user_id,
                'team_member_id' => $appointment->team_member_id, 'pet_name' => $appointment->pet_name ?: $pet?->name,
                'pet_species' => $appointment->pet_species ?: $pet?->species, 'client_name' => $appointment->client_name, 'client_phone' => $appointment->client_phone,
                'reason' => Str::limit((string) ($appointment->service?->name ?? $appointment->notes ?? ''), 490, '') ?: null,
                'status' => VisitStatus::Waiting, 'arrived_at' => now(), 'created_by' => $actor?->id,
            ]);
            $this->event($visit, 'arrived', null, VisitStatus::Waiting->value, $actor, 'Sosire confirmată din programare');
            $this->syncAppointment($visit, FlowStatus::Waiting, $actor);

            return $visit;
        });
    }

    /** Pacient neprogramat. La prioritate URGENȚĂ se creeaza imediat sarcina urgenta pentru personalul medical. */
    public function walkIn(array $data, ?User $actor = null): Visit
    {
        $pet = ! empty($data['pet_id']) ? Pet::find($data['pet_id']) : null;
        $priority = TaskPriority::tryFrom((string) ($data['priority'] ?? '')) ?? TaskPriority::Normal;
        if (! $pet && trim((string) ($data['pet_name'] ?? '')) === '' && trim((string) ($data['client_name'] ?? '')) === '') {
            throw new FlowException('Alegeți pacientul sau scrieți numele animalului ori al proprietarului.');
        }

        return DB::transaction(function () use ($data, $pet, $priority, $actor) {
            $visit = Visit::create([
                'code' => $this->code(), 'pet_id' => $pet?->id, 'client_id' => $pet?->user_id, 'team_member_id' => $data['team_member_id'] ?? null,
                'pet_name' => $pet?->name ?? (trim((string) ($data['pet_name'] ?? '')) ?: null), 'pet_species' => $pet?->species ?? ($data['pet_species'] ?? null),
                'client_name' => $pet?->owner?->name ?? (trim((string) ($data['client_name'] ?? '')) ?: null), 'client_phone' => $pet?->owner?->phone ?? ($data['client_phone'] ?? null),
                'reason' => Str::limit(trim((string) ($data['reason'] ?? '')), 490, '') ?: null, 'priority' => $priority, 'walk_in' => true,
                'status' => VisitStatus::Waiting, 'arrived_at' => now(), 'created_by' => $actor?->id,
            ]);
            $this->event($visit, 'arrived', null, VisitStatus::Waiting->value, $actor, 'Pacient neprogramat'.($priority !== TaskPriority::Normal ? ' · '.$priority->label() : ''));
            if ($priority === TaskPriority::Urgent) {
                app(TaskBoard::class)->create(['visit_id' => $visit->id, 'title' => 'Urgență – asistență imediată', 'priority' => TaskPriority::Urgent->value,
                    'eligible_role' => 'medical', 'mandatory' => false, 'instructions' => $visit->reason], $actor);
            }

            return $visit;
        });
    }

    /** Medicul preia cazul si indica incaperea. */
    public function call(Visit $visit, ?Room $room, ?TeamMember $doctor, ?User $actor = null): Visit
    {
        $this->assertOpen($visit);
        DB::transaction(function () use ($visit, $room, $doctor, $actor) {
            if ($doctor && $doctor->id !== $visit->team_member_id) {
                $this->event($visit, 'doctor', $visit->doctor?->name, $doctor->name, $actor);
                $visit->team_member_id = $doctor->id;
            }
            $visit->called_at ??= now();
            $visit->save();
            if ($room) {
                $this->moveTo($visit, $room, $actor);
            }
            $this->setStatus($visit, VisitStatus::Consultation, $actor);
        });

        return $visit->refresh();
    }

    /** Schimba locatia pacientului (transfer inregistrat explicit). Incaperea parasita trece in curatare sau devine libera. */
    public function moveTo(Visit $visit, ?Room $room, ?User $actor = null, ?string $note = null): void
    {
        $from = $visit->room;
        if ($from?->id === $room?->id) {
            return;
        }
        DB::transaction(function () use ($visit, $from, $room, $actor, $note) {
            $visit->forceFill(['room_id' => $room?->id])->save();
            $this->event($visit, 'location', $from?->name, $room?->name ?? 'fără încăpere', $actor, $note);
            if ($room) {
                $this->setRoomStatus($room, RoomStatus::Occupied, $actor);
            }
            if ($from) {
                $this->releaseRoom($from, $actor);
            }
        });
    }

    /** Consultatie, investigatii, internare sau revenire la consultatie. */
    public function setStatus(Visit $visit, VisitStatus $to, ?User $actor = null, ?string $note = null): void
    {
        $this->assertOpen($visit);
        if (in_array($to, [VisitStatus::ClinicallyClosed, VisitStatus::Cancelled], true)) {
            throw new FlowException('Folosiți „Încheie medical” sau „Anulează”.');
        }
        $from = $visit->status;
        if ($from === $to) {
            return;
        }
        DB::transaction(function () use ($visit, $from, $to, $actor, $note) {
            $changes = ['status' => $to];
            if ($from === VisitStatus::ClinicallyClosed) {
                // Reintrare la consult dupa incheiere: plata redevine „nu e inca de incasat”.
                $changes += ['clinical_closed_at' => null, 'clinical_closed_by' => null, 'financial_status' => FinancialStatus::Open];
            }
            $visit->forceFill($changes)->save();
            $this->event($visit, 'status', $from->value, $to->value, $actor, $note);
            $this->syncAppointment($visit, FlowStatus::InRoom, $actor);
        });
    }

    /** Ce impiedica incheierea medicala: sarcini medicale obligatorii nefinalizate sau nevalidate. */
    public function blockers(Visit $visit): Collection
    {
        return $visit->tasks()->where('kind', 'medical')->where('mandatory', true)->get()
            ->filter(fn (ClinicTask $t) => $t->status->isActive() || ($t->status === TaskStatus::Done && $t->requires_validation))
            ->values();
    }

    /**
     * Medicul incheie clinic vizita. Sarcinile medicale obligatorii nefinalizate blocheaza incheierea, cu exceptia unei
     * derogari explicite, motivate si inregistrate. Receptia primeste alerta „De încasat”.
     */
    public function closeClinical(Visit $visit, User $actor, ?string $override = null): Visit
    {
        $this->assertOpen($visit);
        $blockers = $this->blockers($visit);
        $override = trim((string) $override);
        if ($blockers->isNotEmpty() && $override === '') {
            throw new FlowException('Mai sunt sarcini medicale obligatorii nefinalizate sau nevalidate.',
                $blockers->map(fn (ClinicTask $t) => $t->title.' – '.$t->status->label())->all());
        }
        DB::transaction(function () use ($visit, $actor, $blockers, $override) {
            $from = $visit->status;
            $visit->forceFill(['status' => VisitStatus::ClinicallyClosed, 'clinical_closed_at' => now(), 'clinical_closed_by' => $actor->id,
                'clinical_override' => $blockers->isNotEmpty() ? $override : null, 'financial_status' => FinancialStatus::ToCollect])->save();
            $this->event($visit, 'status', $from->value, VisitStatus::ClinicallyClosed->value, $actor, $blockers->isNotEmpty() ? 'Derogare: '.$override : null);
            if ($blockers->isNotEmpty()) {
                $this->event($visit, 'override', null, (string) $blockers->count(), $actor, $override);
            }
            $this->event($visit, 'finance', FinancialStatus::Open->value, FinancialStatus::ToCollect->value, $actor);
            if ($visit->room) {
                $this->moveTo($visit, null, $actor, 'Pacientul a ieșit din încăpere');
            }
            $this->syncAppointment($visit, FlowStatus::ToCollect, $actor);
            $this->alerts->toAudience('reception', 'to_collect', TaskPriority::Normal, 'De încasat: '.$visit->petLabel(),
                'Validare medicală făcută'.($visit->doctor ? ' · '.$visit->doctor->name : ''), visit: $visit);
        });

        return $visit->refresh();
    }

    /**
     * Receptia inchide vizita: dupa incasare („incasat”) sau cu o exceptie motivata. Pacient neprezentat sau plecat
     * inainte de final se poate inchide oricand, cu motiv; sarcinile medicale ramase se anuleaza cu acelasi motiv.
     */
    public function close(Visit $visit, User $actor, string $mode, ?string $note = null): Visit
    {
        if ($visit->isClosed()) {
            throw new FlowException('Vizita este deja închisă.');
        }
        $note = trim((string) $note);
        $exceptions = FinancialStatus::exceptions();
        if ($mode !== 'incasat' && ! isset($exceptions[$mode])) {
            throw new FlowException('Alegeți „Încasat” sau o excepție.');
        }
        if ($mode !== 'incasat' && $note === '') {
            throw new FlowException('Scrieți motivul excepției. Vizita nu se marchează ca încasată dacă nu a fost.');
        }
        $early = in_array($mode, ['neprezentat', 'plecat'], true);
        if (! $early && $visit->status !== VisitStatus::ClinicallyClosed) {
            throw new FlowException('Vizita nu este încă încheiată medical. Medicul o încheie, apoi recepția o închide.');
        }

        return DB::transaction(function () use ($visit, $actor, $mode, $note, $early, $exceptions) {
            if ($early) {
                foreach ($visit->tasks()->whereIn('status', array_map(fn ($s) => $s->value, array_filter(TaskStatus::cases(), fn ($s) => $s->isActive())))->get() as $task) {
                    app(TaskBoard::class)->cancel($task, $actor, $exceptions[$mode].($note ? ': '.$note : ''));
                }
                if ($visit->room) {
                    $this->moveTo($visit, null, $actor, $exceptions[$mode]);
                }
            }
            $fin = $mode === 'incasat' ? FinancialStatus::Paid : FinancialStatus::Exception;
            $from = $visit->financial_status;
            $visit->forceFill(['financial_status' => $fin, 'finance_exception' => $mode === 'incasat' ? null : $mode, 'finance_note' => $note ?: null,
                'closed_at' => now(), 'closed_by' => $actor->id])->save();
            $this->event($visit, 'finance', $from->value, $fin->value, $actor, $mode === 'incasat' ? ($note ?: null) : $exceptions[$mode].': '.$note);
            $this->event($visit, 'closed', null, null, $actor);
            if ($visit->appointment && $mode === 'neprezentat') {
                $this->syncAppointment($visit, FlowStatus::Cancelled, $actor, 'Neprezentat');
            } else {
                $this->syncAppointment($visit, FlowStatus::Done, $actor);
            }

            return $visit->refresh();
        });
    }

    public function cancel(Visit $visit, User $actor, string $reason): Visit
    {
        return $this->close($visit, $actor, 'plecat', $reason);
    }

    /** Incaperea eliberata: curatare automata (cu sarcina) daca e activata, altfel disponibila. */
    public function releaseRoom(Room $room, ?User $actor = null): void
    {
        if ($room->currentVisits()->exists()) {
            return;
        }
        if ($room->auto_cleaning && (bool) Settings::get('flow.auto_cleaning', true) && $room->kind !== 'asteptare') {
            $this->setRoomStatus($room, RoomStatus::Cleaning, $actor);
            $open = ClinicTask::where('room_id', $room->id)->where('kind', 'curatare')->whereIn('status', ['deschisa', 'preluata', 'in_curs'])->exists();
            if (! $open) {
                app(TaskBoard::class)->create(['kind' => 'curatare', 'title' => 'Curățenie: '.$room->name, 'room_id' => $room->id,
                    'priority' => TaskPriority::Normal->value, 'mandatory' => false], $actor);
            }
        } else {
            $this->setRoomStatus($room, RoomStatus::Free, $actor);
        }
    }

    public function setRoomStatus(Room $room, RoomStatus $status, ?User $actor = null): void
    {
        if ($room->status === $status) {
            return;
        }
        $room->forceFill(['status' => $status, 'status_changed_at' => now()])->save();
    }

    /** Programarea din „Flux recepție” urmeaza vizita (fara bucla inapoi spre VisitFlow). */
    public function syncAppointment(Visit $visit, FlowStatus $to, ?User $actor = null, ?string $note = null): void
    {
        $appointment = $visit->appointment;
        if (! $appointment || $appointment->flow_status === $to) {
            return;
        }
        $from = $appointment->flow_status ?? FlowStatus::Scheduled;
        $changes = ['flow_status' => $to, 'flow_changed_at' => now()];
        if ($to === FlowStatus::Done && $appointment->status !== AppointmentStatus::Completed) {
            $changes['status'] = AppointmentStatus::Completed;
        }
        if ($to === FlowStatus::Cancelled) {
            $changes += ['status' => AppointmentStatus::NoShow, 'cancelled_at' => now(), 'cancel_reason' => $note ?: 'Neprezentat'];
        }
        $appointment->forceFill($changes)->save();
        $appointment->flowEvents()->create(['from_status' => $from->value, 'to_status' => $to->value, 'user_id' => $actor?->id,
            'user_name' => $actor?->name, 'note' => $note ?? 'Flux clinic', 'created_at' => now()]);
    }

    public function event(Visit $visit, string $kind, ?string $from, ?string $to, ?User $actor, ?string $note = null): void
    {
        $visit->events()->create(['kind' => $kind, 'from_value' => $from ? Str::limit($from, 60, '') : null, 'to_value' => $to ? Str::limit($to, 60, '') : null,
            'user_id' => $actor?->id, 'user_name' => $actor?->name, 'note' => $note ? Str::limit($note, 490) : null, 'created_at' => now()]);
    }

    private function assertOpen(Visit $visit): void
    {
        if ($visit->isClosed() || $visit->status === VisitStatus::Cancelled) {
            throw new FlowException('Vizita este închisă. Istoricul rămâne disponibil.');
        }
    }

    private function code(): string
    {
        do {
            $code = 'V'.now()->format('ymd').'-'.strtoupper(Str::random(4));
        } while (Visit::where('code', $code)->exists());

        return $code;
    }
}
