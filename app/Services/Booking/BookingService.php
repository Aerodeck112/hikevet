<?php

namespace App\Services\Booking;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\ScheduleBlock;
use App\Models\Service;
use App\Models\TeamMember;
use App\Services\Notifications\Notifier;
use App\Support\Audit;
use App\Support\Settings;
use App\Support\ClinicHours;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Programarile generale ale clinicii. Sunt complet separate de programarile istorice ale
 * campaniei de sterilizare (tabele, stari si notificari diferite).
 */
class BookingService
{
    public const GRID_MINUTES = 15;

    public const MIN_LEAD_MINUTES = 120;

    public const MAX_DAYS_AHEAD = 60;

    /** Intervalele din care clientul alege cand ii convine; clinica stabileste apoi ora exacta. */
    public const PERIODS = [
        'dimineata' => ['Dimineața', '09:00', '12:00'],
        'pranz' => ['La prânz', '12:00', '15:00'],
        'dupa-amiaza' => ['După-amiaza', '15:00', '18:00'],
        'seara' => ['Seara', '18:00', '20:00'],
    ];

    /** „La prânz (12:00–14:00)”: cu orele cererii (taiate dupa programul zilei), daca le avem. */
    public static function periodLabel(?string $key, ?CarbonInterface $start = null, ?CarbonInterface $end = null): ?string
    {
        if (! $key || ! isset(self::PERIODS[$key])) {
            return null;
        }
        [$label, $from, $to] = self::PERIODS[$key];
        if ($start && $end) {
            [$from, $to] = [$start->format('H:i'), $end->format('H:i')];
        }

        return __($label).' ('.$from.'–'.$to.')';
    }

    public function __construct(private readonly Notifier $notifier) {}

    /** @return list<string> orele de inceput libere (HH:MM) pentru medic, in ziua data */
    public function freeSlots(TeamMember $doctor, CarbonImmutable $date, int $durationMinutes): array
    {
        $durationMinutes = $this->normalizeDuration($durationMinutes);
        $windows = $doctor->schedules()->where('weekday', $date->dayOfWeekIso)->orderBy('starts_at')->get();
        if ($windows->isEmpty()) {
            return [];
        }

        $dayStart = $date->startOfDay();
        $dayEnd = $date->endOfDay();
        $taken = AppointmentSlot::query()->where('team_member_id', $doctor->id)->whereBetween('slot_at', [$dayStart, $dayEnd])
            ->pluck('slot_at')->map(fn ($t) => $t->format('H:i'))->flip();
        $blocks = ScheduleBlock::query()->where(fn ($q) => $q->whereNull('team_member_id')->orWhere('team_member_id', $doctor->id))
            ->where('starts_at', '<', $dayEnd)->where('ends_at', '>', $dayStart)->get();
        $earliest = CarbonImmutable::now()->addMinutes(self::MIN_LEAD_MINUTES);

        $free = [];
        foreach ($windows as $window) {
            $cursor = $date->setTimeFromTimeString($window->starts_at);
            $end = $date->setTimeFromTimeString($window->ends_at);

            while ($cursor->addMinutes($durationMinutes)->lte($end)) {
                $slotEnd = $cursor->addMinutes($durationMinutes);
                $ok = $cursor->gte($earliest);

                for ($t = $cursor; $ok && $t->lt($slotEnd); $t = $t->addMinutes(self::GRID_MINUTES)) {
                    $ok = ! $taken->has($t->format('H:i'));
                }
                foreach ($blocks as $block) {
                    if ($ok && $cursor->lt($block->ends_at) && $slotEnd->gt($block->starts_at)) {
                        $ok = false;
                    }
                }
                if ($ok) {
                    $free[] = $cursor->format('H:i');
                }
                $cursor = $cursor->addMinutes(self::GRID_MINUTES);
            }
        }

        return array_values(array_unique($free));
    }

    public function book(array $data, ?int $createdBy = null, bool $byStaff = false): Appointment
    {
        $doctor = TeamMember::query()->findOrFail($data['team_member_id']);
        $service = isset($data['service_id']) ? Service::query()->find($data['service_id']) : null;
        $duration = $this->normalizeDuration((int) ($data['duration_minutes'] ?? $service?->duration_minutes ?? 30));
        $start = CarbonImmutable::parse($data['starts_at']);

        if ($start->minute % self::GRID_MINUTES !== 0 || $start->second !== 0) {
            throw new DomainException(__('Ora aleasă nu este validă.'));
        }
        if (! $byStaff) {
            if (($closed = ClinicHours::closedReason($start)) !== null) {
                throw new DomainException(__('În ziua aleasă clinica este închisă (:reason). Alege altă zi.', ['reason' => mb_strtolower($closed)]));
            }
            if ($start->gt(CarbonImmutable::now()->addDays(self::MAX_DAYS_AHEAD))) {
                throw new DomainException(__('Programările se pot face cu cel mult :days de zile înainte.', ['days' => self::MAX_DAYS_AHEAD]));
            }
            if (! in_array($start->format('H:i'), $this->freeSlots($doctor, $start->startOfDay(), $duration), true)) {
                throw new DomainException(__('Intervalul ales nu mai este disponibil. Alege altă oră.'));
            }
        }

        try {
            return DB::transaction(function () use ($data, $doctor, $service, $duration, $start, $createdBy, $byStaff) {
                $appointment = Appointment::create([
                    'code' => 'HV-'.Str::upper(Str::random(8)), 'service_id' => $service?->id, 'team_member_id' => $doctor->id,
                    'user_id' => $data['user_id'] ?? null, 'starts_at' => $start, 'ends_at' => $start->addMinutes($duration),
                    'status' => $byStaff ? AppointmentStatus::Confirmed : AppointmentStatus::Requested,
                    'client_name' => $data['client_name'], 'client_phone' => $data['client_phone'], 'client_email' => $data['client_email'] ?? null,
                    'pet_name' => $data['pet_name'] ?? null, 'pet_species' => $data['pet_species'] ?? null, 'notes' => $data['notes'] ?? null,
                    'consent_processing' => (bool) ($data['consent_processing'] ?? false), 'manage_token' => Str::random(48), 'created_by' => $createdBy,
                ]);

                // Cheia unica (medic, interval) respinge a doua rezervare chiar daca doua cereri ajung simultan.
                for ($t = $start; $t->lt($start->addMinutes($duration)); $t = $t->addMinutes(self::GRID_MINUTES)) {
                    AppointmentSlot::create(['appointment_id' => $appointment->id, 'team_member_id' => $doctor->id, 'slot_at' => $t]);
                }

                Audit::log('appointment.created', $appointment, 'Programare '.$appointment->code.' la '.$start->format('d.m.Y H:i'));
                DB::afterCommit(fn () => $this->notify($appointment, 'created'));

                return $appointment;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException(__('Intervalul tocmai a fost ocupat de altcineva. Alege altă oră.'));
        }
    }

    /**
     * Cerere de programare fara ora exacta: ziua si intervalul preferat, medicul optional.
     * Nu ocupa nimic din orar pana nu o confirma clinica (confirmRequest).
     */
    public function request(array $data): Appointment
    {
        isset(self::PERIODS[$data['preferred_period'] ?? '']) || throw new DomainException(__('Alege intervalul care îți convine.'));
        $day = CarbonImmutable::parse($data['date'])->startOfDay();
        if ($day->lt(CarbonImmutable::today()) || $day->gt(CarbonImmutable::today()->addDays(self::MAX_DAYS_AHEAD))) {
            throw new DomainException(__('Alege o zi din următoarele :days de zile.', ['days' => self::MAX_DAYS_AHEAD]));
        }
        // Programul clinicii decide ce intervale exista in ziua aleasa (si cat de lungi sunt).
        if (($closed = ClinicHours::closedReason($day)) !== null) {
            throw new DomainException(__('În ziua aleasă clinica este închisă (:reason). Alege altă zi.', ['reason' => mb_strtolower($closed)]));
        }
        $period = ClinicHours::periods($day)[$data['preferred_period']]
            ?? throw new DomainException(__('Intervalul ales nu este în programul clinicii din acea zi. Alege alt interval.'));
        $start = $day->setTimeFromTimeString($period[1]);
        if ($day->isToday() && $day->setTimeFromTimeString($period[2])->lte(CarbonImmutable::now()->addMinutes(30))) {
            throw new DomainException(__('Intervalul ales a trecut deja pentru azi. Alege alt interval sau altă zi.'));
        }

        return DB::transaction(function () use ($data, $start, $day, $period) {
            $appointment = Appointment::create([
                'code' => 'HV-'.Str::upper(Str::random(8)), 'service_id' => $data['service_id'] ?? null, 'team_member_id' => $data['team_member_id'] ?? null,
                'user_id' => $data['user_id'] ?? null, 'starts_at' => $start, 'ends_at' => $day->setTimeFromTimeString($period[2]),
                'preferred_period' => $data['preferred_period'], 'status' => AppointmentStatus::Requested,
                'client_name' => $data['client_name'], 'client_phone' => $data['client_phone'], 'client_email' => $data['client_email'] ?? null,
                'pet_name' => $data['pet_name'] ?? null, 'pet_species' => $data['pet_species'] ?? null, 'notes' => $data['notes'] ?? null,
                'consent_processing' => (bool) ($data['consent_processing'] ?? false), 'manage_token' => Str::random(48),
            ]);
            Audit::log('appointment.created', $appointment, 'Cerere de programare '.$appointment->code.' pentru '.$day->format('d.m.Y').', '.\App\Support\Locales::asDefault(fn () => self::periodLabel($data['preferred_period'], $start, $day->setTimeFromTimeString($period[2]))));
            DB::afterCommit(fn () => $this->notify($appointment, 'created'));

            return $appointment;
        });
    }

    /** Clinica stabileste medicul si ora exacta pentru o cerere si o confirma (clientul primeste emailul de confirmare). */
    public function confirmRequest(Appointment $appointment, int $doctorId, string $startsAt, int $durationMinutes): Appointment
    {
        if ($appointment->status !== AppointmentStatus::Requested) {
            throw new DomainException('Doar cererile noi pot fi confirmate.');
        }
        $doctor = TeamMember::query()->findOrFail($doctorId);
        $duration = $this->normalizeDuration($durationMinutes);
        $start = CarbonImmutable::parse($startsAt)->seconds(0);
        if ($start->minute % self::GRID_MINUTES !== 0) {
            throw new DomainException('Ora trebuie să fie din 15 în 15 minute.');
        }

        try {
            DB::transaction(function () use ($appointment, $doctor, $duration, $start) {
                $appointment->slots()->delete();
                $appointment->forceFill(['team_member_id' => $doctor->id, 'starts_at' => $start, 'ends_at' => $start->addMinutes($duration),
                    'status' => AppointmentStatus::Confirmed])->save();
                for ($t = $start; $t->lt($start->addMinutes($duration)); $t = $t->addMinutes(self::GRID_MINUTES)) {
                    AppointmentSlot::create(['appointment_id' => $appointment->id, 'team_member_id' => $doctor->id, 'slot_at' => $t]);
                }
                Audit::log('appointment.status', $appointment, 'Programare '.$appointment->code.' confirmată pentru '.$start->format('d.m.Y H:i').', '.$doctor->name);
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('Medicul are deja o programare în acest interval. Alege altă oră.');
        }
        $this->notify($appointment->refresh(), 'confirmed');

        return $appointment;
    }

    public function setStatus(Appointment $appointment, AppointmentStatus $status, string $reason = ''): void
    {
        if ($status === AppointmentStatus::Confirmed && ($appointment->team_member_id === null || ($appointment->preferred_period && ! $appointment->slots()->exists()))) {
            throw new DomainException('Pentru această cerere stabilește întâi medicul și ora exactă.');
        }
        DB::transaction(function () use ($appointment, $status, $reason) {
            $appointment->status = $status;
            if ($status === AppointmentStatus::Cancelled) {
                $appointment->cancelled_at = now();
                $appointment->cancel_reason = $reason ?: null;
            }
            $appointment->save();

            if (! $status->holdsSlot()) {
                $appointment->slots()->delete();
            }
            Audit::log('appointment.status', $appointment, 'Programare '.$appointment->code.': '.$status->label());
        });

        if (in_array($status, [AppointmentStatus::Confirmed, AppointmentStatus::Cancelled], true)) {
            $this->notify($appointment, $status->value);
        }
    }

    private function notify(Appointment $appointment, string $event): void
    {
        // Emailurile (catre clinica si catre client) raman in romana, indiferent de limba site-ului.
        \App\Support\Locales::asDefault(fn () => $this->sendNotification($appointment, $event));
    }

    private function sendNotification(Appointment $appointment, string $event): void
    {
        $appointment->loadMissing(['doctor', 'service']);
        $flexible = $appointment->preferred_period && $appointment->status === AppointmentStatus::Requested;
        $when = $appointment->starts_at->format('d.m.Y').', '.($flexible ? self::periodLabel($appointment->preferred_period, $appointment->starts_at, $appointment->ends_at).' (interval preferat)' : 'ora '.$appointment->starts_at->format('H:i'));
        $details = '<p><strong>Data:</strong> '.$when.'<br><strong>Medic:</strong> '.e($appointment->doctor?->name ?? 'oricare medic disponibil')
            .($appointment->service ? '<br><strong>Serviciu:</strong> '.e($appointment->service->name) : '')
            .($appointment->pet_name ? '<br><strong>Pacient:</strong> '.e($appointment->pet_name) : '').'</p>';
        $subject = ['created' => 'Am primit cererea ta de programare', 'confirmed' => 'Programarea ta este confirmată', 'cancelled' => 'Programarea a fost anulată'][$event] ?? 'Programare HiKeVet';

        if ($appointment->client_email) {
            $intro = $event === 'created' ? '<p>Am primit cererea ta. Te contactăm cât mai repede pentru confirmare; programarea este stabilită doar după ce o confirmăm.</p>' : '';
            $this->notifier->send([$appointment->client_email], $subject, '<p>Bună, '.e($appointment->client_name).'!</p>'.$intro.$details
                .($event !== 'cancelled' ? '<p>Poți vedea sau anula programarea aici: <a href="'.route('booking.show', $appointment->manage_token).'">detalii programare</a>.</p>' : '')
                .'<p>Telefon clinică: '.e(Settings::get('clinic.phone')).'</p>', 'appointment_'.$event, 'appointment', $appointment->id, $appointment->user_id);
        }
        $clientCancelled = $event === 'cancelled' && $appointment->cancel_reason === 'Anulată de client';
        if ($event === 'created' || $clientCancelled) {
            $who = '<p><strong>'.e($appointment->client_name).'</strong>, '.e($appointment->client_phone)
                .($appointment->client_email ? ', <a href="mailto:'.e($appointment->client_email).'">'.e($appointment->client_email).'</a>' : '').'</p>';
            $pet = $appointment->pet_name ? '<p>Animal: '.e($appointment->pet_name).($appointment->pet_species ? ' ('.e($appointment->pet_species).')' : '').'</p>' : '';
            $this->notifier->send(self::clinicRecipients(),
                ($clientCancelled ? 'Cerere de programare anulată de client: ' : 'Cerere nouă de programare: ').$appointment->client_name,
                $who.$details.$pet.($appointment->notes ? '<p>'.e($appointment->notes).'</p>' : '')
                .'<p><a href="'.e(rtrim((string) config('app.url'), '/').'/admin/appointments').'">Deschide programările în admin</a></p>',
                $clientCancelled ? 'appointment_clinic_cancelled' : 'appointment_clinic', 'appointment', $appointment->id);
        }
    }

    /** Emailurile clinicii plus adresele dedicate programarilor (implicit contact@hikevet.com), fara dubluri. */
    public static function clinicRecipients(): array
    {
        return array_values(array_unique(array_map('strtolower', array_merge(Settings::emails('mail.clinic_recipients'), Settings::emails('booking.notify_emails')))));
    }

    private function normalizeDuration(int $minutes): int
    {
        $minutes = max(self::GRID_MINUTES, min(240, $minutes));

        return (int) (ceil($minutes / self::GRID_MINUTES) * self::GRID_MINUTES);
    }
}
