<?php

namespace App\Services\Import;

use App\Enums\AppointmentStatus;
use App\Enums\FlowStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\Consultation;
use App\Models\Pet;
use App\Models\TeamMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Muta datele din exporturile CSV SoftVet (Backup baze de date → Export ...): proprietari, animale,
 * consultatii, programari. Repetabil: fiecare rand e legat prin UID-ul SoftVet, deci a doua rulare
 * actualizeaza, nu dubleaza. Nu trimite niciun email/SMS si nu inventeaza valori: ce e invalid ramane gol
 * si apare in raport.
 */
class SoftVetImporter
{
    public const FILES = ['proprietari', 'animale', 'consultatii_full', 'programari', 'servicii', 'produse', 'doctori'];

    /** @var array<string, int> uidp => user_id */
    private array $owners = [];

    /** @var array<string, int> uida => pet_id */
    private array $pets = [];

    private array $report = [];

    /** @param array<string, int|null> $doctorMap UID medic SoftVet => team_member_id */
    public function __construct(private string $dir, private array $doctorMap = []) {}

    /** Ce fisiere s-au gasit si cate randuri au; plus codurile de medic care trebuie potrivite. */
    public function preflight(): array
    {
        $files = [];
        foreach (self::FILES as $kind) {
            $path = $this->file($kind);
            $files[$kind] = $path ? count($this->rows($kind)) : null;
        }

        return ['files' => $files, 'doctors' => $this->doctorCodes()];
    }

    /** Codurile de medic din consultatii si programari, cu numarul de aparitii si numele, daca exista exportul de medici. */
    public function doctorCodes(): array
    {
        $codes = [];
        foreach (['consultatii_full' => 'doctor', 'programari' => 'id_doctor'] as $kind => $column) {
            if (! $this->file($kind)) {
                continue;
            }
            foreach ($this->rows($kind) as $row) {
                $code = $this->doctorUid($row[$column] ?? '');
                if ($code !== '') {
                    $codes[$code] = ($codes[$code] ?? 0) + 1;
                }
            }
        }
        arsort($codes);
        $names = $this->doctorNames();

        return collect($codes)->map(fn ($count, $code) => ['code' => $code, 'count' => $count, 'name' => $names[$code] ?? null,
            'team_member_id' => $this->doctorMap[$code] ?? $this->matchTeamMember($names[$code] ?? null)])->values()->all();
    }

    public function run(bool $dryRun = true): array
    {
        foreach (['proprietari', 'animale'] as $required) {
            if (! $this->file($required)) {
                throw new RuntimeException("Lipsește exportul „{$required}”.");
            }
        }
        $this->report = ['dry_run' => $dryRun, 'started_at' => now()->toDateTimeString(), 'counts' => [], 'warnings' => []];

        DB::beginTransaction();
        try {
            $this->importOwners();
            $this->importPets();
            if ($this->file('consultatii_full')) {
                $this->importConsultations();
            }
            if ($this->file('programari')) {
                $this->importAppointments();
            }
            foreach (['servicii', 'produse'] as $later) {
                if ($this->file($later)) {
                    $this->report['counts'][$later] = ['găsite (se importă la modulele Stocuri și Facturare)' => count($this->rows($later))];
                }
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $this->report['finished_at'] = now()->toDateTimeString();
        $this->report['warnings'] = array_slice($this->report['warnings'], 0, 300);

        return $this->report;
    }

    // ---------------------------------------------------------------- proprietari

    private function importOwners(): void
    {
        $c = ['create' => 0, 'link' => 0, 'update' => 0, 'fără email' => 0];
        $byEmail = User::query()->whereNotNull('email')->pluck('id', 'email')->mapWithKeys(fn ($id, $e) => [mb_strtolower($e) => $id])->all();
        $byPhone = User::query()->whereNotNull('phone')->get(['id', 'phone'])->mapWithKeys(fn ($u) => [$this->phoneKey($u->phone) => $u->id])->forget('')->all();
        $seenEmails = [];
        // Parola nu o stie nimeni: contul cere setarea parolei la prima intrare. O singura criptare pe import (bcrypt e lent).
        $password = Hash::make(Str::random(40));

        foreach ($this->rows('proprietari') as $i => $row) {
            $uid = trim($row['uidp'] ?? '');
            if ($uid === '') {
                $this->warn('proprietari', $i, 'rând fără UID, sărit');

                continue;
            }
            $email = mb_strtolower(trim($row['email'] ?? ''));
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->warn('proprietari', $i, 'email invalid, lăsat gol');
                $email = '';
            }
            $phone = trim($row['telefon'] ?? '');
            $data = array_filter(['name' => $this->clean($row['nume'] ?? '', 120) ?: 'Proprietar fără nume', 'phone' => $this->clean($phone, 60),
                'address' => $this->clean($row['adresa'] ?? '', 250), 'city' => $this->clean($row['oras'] ?? '', 120)], fn ($v) => $v !== null && $v !== '');

            $user = User::query()->where('softvet_uid', $uid)->first();
            // Potrivim cu un cont existent (email, apoi telefon) doar daca acel cont nu e deja legat de alt proprietar SoftVet.
            $free = fn (?User $u) => $u && ($u->softvet_uid === null || $u->softvet_uid === $uid) ? $u : null;
            if (! $user && $email !== '' && isset($byEmail[$email])) {
                $user = $free(User::find($byEmail[$email]));
            }
            if (! $user && ($key = $this->phoneKey($phone)) !== '' && isset($byPhone[$key])) {
                $user = $free(User::find($byPhone[$key]));
            }

            if ($user) {
                $linked = $user->softvet_uid === null;
                // Datele existente nu se suprascriu; completam doar ce lipseste.
                $fill = array_filter($data, fn ($v, $k) => blank($user->{$k}), ARRAY_FILTER_USE_BOTH);
                $user->forceFill($fill + ['softvet_uid' => $uid])->save();
                $linked ? $c['link']++ : ($fill ? $c['update']++ : null);
            } else {
                if ($email !== '' && isset($seenEmails[$email])) {
                    $this->warn('proprietari', $i, 'email folosit deja de alt proprietar din export; al doilea rămâne fără email');
                    $email = '';
                }
                $user = new User;
                $user->forceFill($data + ['email' => $email ?: null, 'password' => $password,
                    'must_set_password' => true, 'is_active' => true, 'softvet_uid' => $uid])->save();
                $user->assignRole(Role::Client->value);
                $c['create']++;
                if ($email === '') {
                    $c['fără email']++;
                }
            }
            if ($email !== '') {
                $seenEmails[$email] = true;
                $byEmail[$email] = $user->id;
            }
            if (($key = $this->phoneKey($phone)) !== '') {
                $byPhone[$key] = $user->id;
            }
            $this->owners[$uid] = $user->id;
        }
        $this->report['counts']['proprietari'] = $c;
    }

    // ---------------------------------------------------------------- animale

    private function importPets(): void
    {
        $c = ['create' => 0, 'link' => 0, 'update' => 0, 'fără proprietar' => 0];
        $species = ['canide' => 'dog', 'felide' => 'cat', 'rozatoare' => 'rodent', 'pasari' => 'bird'];

        foreach ($this->rows('animale') as $i => $row) {
            $uid = trim($row['uida'] ?? '');
            $owner = $this->owners[trim($row['uidp'] ?? '')] ?? null;
            if ($uid === '' || ! $owner) {
                $c['fără proprietar']++;
                $this->warn('animale', $i, 'animal fără proprietar în export, sărit');

                continue;
            }
            $born = $this->date($row['nastere'] ?? '', 'animale', $i, 'data nașterii');
            $weight = $this->number($row['greutate'] ?? '', 0.01, 150);
            $data = [
                'record_number' => ctype_digit(trim($row['id_animal'] ?? '')) ? (int) $row['id_animal'] : null,
                'name' => $this->clean($row['nume_animal'] ?? '', 120) ?: 'Fără nume',
                'species' => $species[mb_strtolower(trim($row['specie'] ?? ''))] ?? 'other',
                'breed' => $this->clean($row['rasa'] ?? '', 190),
                'sex' => ['m' => 'male', 'f' => 'female'][mb_strtolower(trim($row['sex'] ?? ''))] ?? null,
                'color' => $this->clean($row['culoare'] ?? '', 60),
                'blood_type' => in_array(mb_strtolower(trim($row['sange'] ?? '')), ['', 'necunoscut'], true) ? null : $this->clean($row['sange'], 30),
                'date_of_birth' => $born,
                'weight_kg' => $weight,
                'annual_vaccination' => ($row['vaccinare'] ?? '') === '1',
                'vaccination_month' => $this->number($row['lunavaccinare'] ?? '', 1, 12),
                'rabies_vaccinated' => ($row['rabic'] ?? '') === '1',
                'sterilized' => ($row['sterilizat'] ?? '') === '1' ? 'da' : null,
                'sterilized_at' => $this->date($row['data_sterilizat'] ?? '', 'animale', $i, 'data sterilizării'),
                'allergies' => $this->clean($row['alergii'] ?? '', 250),
                'chronic_conditions' => $this->clean($row['boli_cronice'] ?? '', 250),
                'microchip' => $this->clean($row['microcip'] ?? '', 40),
                'carnet_number' => $this->clean($row['nr_carnet'] ?? '', 40),
                'passport_number' => $this->clean($row['pasaport'] ?? '', 40),
                'special_diet' => ($row['diete'] ?? '') === '1',
                'aggressive' => ($row['agresiv'] ?? '') === '1',
                'euthanized' => ($row['eutanasiat'] ?? '') === '1',
                'is_deceased' => ($row['decedat'] ?? '') === '1' || ($row['eutanasiat'] ?? '') === '1',
            ];
            if (! $born && ($age = $this->clean($row['varsta'] ?? '', 40))) {
                $data['internal_notes'] = 'Vârstă declarată în SoftVet: '.$age;
            }
            if ($data['record_number'] && Pet::query()->where('record_number', $data['record_number'])->where(fn ($q) => $q->whereNull('softvet_uid')->orWhere('softvet_uid', '!=', $uid))->exists()) {
                $this->warn('animale', $i, 'numărul de fișă '.$data['record_number'].' e deja folosit; rămâne doar UID-ul');
                $data['record_number'] = null;
            }

            $pet = Pet::query()->where('softvet_uid', $uid)->first()
                ?? Pet::query()->where('user_id', $owner)->whereNull('softvet_uid')->get()
                    ->first(fn (Pet $p) => Str::lower(Str::ascii($p->name)) === Str::lower(Str::ascii($data['name'])) && in_array($p->species, [$data['species'], null], true));

            if ($pet) {
                $linked = $pet->softvet_uid === null;
                // Pentru animalele deja existente (din conturile de abonament) nu suprascriem ce e completat.
                $fill = $linked ? array_filter($data, fn ($v, $k) => $v !== null && $v !== false && blank($pet->{$k}), ARRAY_FILTER_USE_BOTH) : $data;
                $pet->forceFill($fill + ['softvet_uid' => $uid])->save();
                $linked ? $c['link']++ : $c['update']++;
            } else {
                $pet = new Pet;
                $pet->forceFill($data + ['user_id' => $owner, 'softvet_uid' => $uid])->save();
                $c['create']++;
            }
            $this->pets[$uid] = $pet->id;
        }
        $this->report['counts']['animale'] = $c;
    }

    // ---------------------------------------------------------------- consultatii

    private function importConsultations(): void
    {
        $c = ['create' => 0, 'update' => 0, 'fără pacient' => 0, 'fără medic potrivit' => 0];
        $petOwners = Pet::query()->whereIn('id', array_values($this->pets))->pluck('user_id', 'id')->all();
        $text = ['detalii_vizita' => 'reason', 'detalii_istoric' => 'history', 'detalii_examen' => 'exam', 'detalii_consultatie' => 'assessment',
            'detalii_diagnostic' => 'diagnosis', 'detalii_diagnostic_certitudine' => 'diagnosis_confirmed', 'detalii_tratament' => 'treatment',
            'detalii_plan' => 'plan', 'detalii_recomandari' => 'recommendations'];
        $short = ['detalii_piele' => ['skin', 250], 'detalii_mucoase' => ['mucous', 120], 'detalii_limfonoduli' => ['lymph_nodes', 160],
            'detalii_puls' => ['pulse', 120], 'detalii_respiratie' => ['respiration', 120], 'detalii_anestezie' => ['anesthesia', 250]];

        foreach ($this->rows('consultatii_full') as $i => $row) {
            $petId = $this->pets[trim($row['uida'] ?? '')] ?? null;
            $id = trim($row['id_consultatie'] ?? '');
            $at = $this->dateTime($row['data'] ?? '');
            if (! $petId || ! ctype_digit($id) || ! $at) {
                $c['fără pacient']++;
                $this->warn('consultatii', $i, $petId ? 'consultație fără dată validă, sărită' : 'consultație pentru un animal care nu e în export, sărită');

                continue;
            }
            $doctor = $this->doctorFor($row['doctor'] ?? '');
            if (! $doctor && $this->doctorUid($row['doctor'] ?? '') !== '') {
                $c['fără medic potrivit']++;
            }
            $data = ['pet_id' => $petId, 'user_id' => $petOwners[$petId] ?? null, 'team_member_id' => $doctor, 'occurred_at' => $at,
                'status' => 'closed', 'closed_at' => $at,
                'temperature' => $this->number($row['detalii_temperatura'] ?? '', 30, 45),
                'weight_kg' => $this->number($row['detalii_greutate'] ?? '', 0.01, 150),
                'body_condition' => $this->number($row['detalii_scc'] ?? '', 1, 9)];
            foreach ($text as $from => $to) {
                $data[$to] = $this->longText($row[$from] ?? '');
            }
            foreach ($short as $from => [$to, $max]) {
                $data[$to] = $this->clean($row[$from] ?? '', $max);
            }
            $temp = (float) str_replace(',', '.', $row['detalii_temperatura'] ?? '0');
            if ($temp > 0 && $data['temperature'] === null) {
                $this->warn('consultatii', $i, 'temperatură imposibilă ('.$temp.'), lăsată goală');
            }

            $existing = Consultation::query()->where('softvet_id', (int) $id)->first();
            if ($existing) {
                $existing->forceFill($data)->save();
                $c['update']++;
            } else {
                Consultation::query()->forceCreate($data + ['softvet_id' => (int) $id, 'created_at' => $at, 'updated_at' => $at]);
                $c['create']++;
            }
        }
        // Greutatea curenta a animalului = ultima greutate masurata.
        foreach (Consultation::query()->whereNotNull('softvet_id')->whereNotNull('weight_kg')->orderBy('occurred_at')->get(['pet_id', 'weight_kg']) as $row) {
            Pet::query()->whereKey($row->pet_id)->update(['weight_kg' => $row->weight_kg]);
        }
        $this->report['counts']['consultatii'] = $c;
    }

    // ---------------------------------------------------------------- programari

    private function importAppointments(): void
    {
        $c = ['create' => 0, 'update' => 0, 'fără pacient' => 0, 'viitoare' => 0, 'interval ocupat' => 0];
        $flows = array_column(FlowStatus::cases(), null, 'value');
        $owners = User::query()->whereIn('id', array_values($this->owners))->get(['id', 'name', 'phone', 'email'])->keyBy('id');
        $pets = Pet::query()->whereIn('id', array_values($this->pets))->get(['id', 'name', 'species'])->keyBy('id');
        $limit = now()->addYears(2);

        foreach ($this->rows('programari') as $i => $row) {
            $uid = trim($row['uid'] ?? '');
            $ownerId = $this->owners[trim($row['uidp'] ?? '')] ?? null;
            $petId = $this->pets[trim($row['uida'] ?? '')] ?? null;
            $start = $this->dateTime($row['data_programare'] ?? '');
            if ($uid === '' || ! $ownerId || ! $start || $start->greaterThan($limit)) {
                $c['fără pacient']++;
                $this->warn('programari', $i, $start && $start->greaterThan($limit) ? 'dată imposibilă ('.$start->format('Y').'), sărită' : 'programare fără proprietar sau dată, sărită');

                continue;
            }
            $stare = mb_strtolower(trim($row['stare'] ?? ''));
            $cancel = mb_strtolower(trim($row['motiv_anulare'] ?? ''));
            $status = match (true) {
                $cancel === 'neprezentat' => AppointmentStatus::NoShow,
                $stare === 'anulata' || $cancel !== '' => AppointmentStatus::Cancelled,
                $stare === 'consultatie' => AppointmentStatus::Completed,
                default => AppointmentStatus::Confirmed,
            };
            $flow = $flows[trim($row['status_flux'] ?? '')] ?? FlowStatus::Scheduled;
            if ($status === AppointmentStatus::Cancelled || $status === AppointmentStatus::NoShow) {
                $flow = FlowStatus::Cancelled;
            }
            $owner = $owners[$ownerId];
            $pet = $petId ? $pets[$petId] ?? null : null;
            $doctor = $this->doctorFor($row['id_doctor'] ?? '');
            $created = $this->dateTime($row['data_creare'] ?? '') ?? $start;
            $data = ['team_member_id' => $doctor, 'user_id' => $ownerId, 'pet_id' => $petId, 'starts_at' => $start, 'ends_at' => $start->addMinutes(30),
                'status' => $status, 'flow_status' => $flow, 'client_name' => $owner->name, 'client_phone' => $owner->phone ?: '-',
                'client_email' => $owner->email, 'pet_name' => $pet?->name, 'pet_species' => $pet?->speciesLabel(),
                'notes' => $this->longText($row['detalii'] ?? ''),
                'cancelled_at' => in_array($status, [AppointmentStatus::Cancelled, AppointmentStatus::NoShow], true) ? ($this->dateTime($row['data_anulare'] ?? '') ?? $start) : null,
                'cancel_reason' => match ($cancel) { 'neprezentat' => 'Neprezentat', 'sters' => 'Ștearsă în SoftVet', 'anulare' => 'Anulată', default => $status === AppointmentStatus::Cancelled ? 'Anulată' : null }];

            $appointment = Appointment::query()->where('softvet_uid', $uid)->first();
            if ($appointment) {
                $appointment->forceFill($data)->save();
                $c['update']++;
            } else {
                $appointment = Appointment::query()->forceCreate($data + ['softvet_uid' => $uid, 'code' => 'SV-'.Str::upper(Str::random(8)),
                    'manage_token' => Str::random(48), 'consent_processing' => false, 'created_at' => $created, 'updated_at' => $created]);
                $c['create']++;
            }

            // Programarile viitoare ocupa intervalul medicului, ca sa nu se suprapuna cu cele facute online.
            if ($doctor && $start->isFuture() && $status->holdsSlot()) {
                $c['viitoare']++;
                for ($t = $start; $t->lessThan($start->addMinutes(30)); $t = $t->addMinutes(15)) {
                    $exists = AppointmentSlot::query()->where('team_member_id', $doctor)->where('slot_at', $t)->first();
                    if ($exists && $exists->appointment_id !== $appointment->id) {
                        $c['interval ocupat']++;
                        $this->warn('programari', $i, 'intervalul '.$t->format('d.m.Y H:i').' era deja ocupat la același medic; programarea e importată, intervalul nu');
                    } elseif (! $exists) {
                        AppointmentSlot::create(['appointment_id' => $appointment->id, 'team_member_id' => $doctor, 'slot_at' => $t]);
                    }
                }
            }
        }
        $this->report['counts']['programari'] = $c;
    }

    // ---------------------------------------------------------------- utilitare

    private function file(string $kind): ?string
    {
        $matches = glob(rtrim($this->dir, '/').'/export_'.$kind.'_*.csv') ?: [];
        if (! $matches && $kind !== 'consultatii_full') {
            $matches = glob(rtrim($this->dir, '/').'/export_'.$kind.'.csv') ?: [];
        }

        return $matches[0] ?? null;
    }

    private array $cache = [];

    /** @return list<array<string, string>> */
    private function rows(string $kind): array
    {
        if (isset($this->cache[$kind])) {
            return $this->cache[$kind];
        }
        $path = $this->file($kind);
        if (! $path) {
            return [];
        }
        $handle = fopen($path, 'r');
        $first = fgets($handle);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', (string) $first);
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($h) => mb_strtolower(trim($h)), str_getcsv($first, $delimiter, '"', ''));
        $rows = [];
        while (($line = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($line === [null]) {
                continue;
            }
            $rows[] = array_combine($header, array_pad(array_slice($line, 0, count($header)), count($header), ''));
        }
        fclose($handle);

        return $this->cache[$kind] = $rows;
    }

    private function doctorUid(string $value): string
    {
        return trim($value, " |\t");
    }

    private function doctorFor(string $value): ?int
    {
        $code = $this->doctorUid($value);
        if ($code === '') {
            return null;
        }
        if (array_key_exists($code, $this->doctorMap)) {
            return $this->doctorMap[$code] ?: null;
        }

        return $this->doctorMap[$code] = $this->matchTeamMember($this->doctorNames()[$code] ?? null);
    }

    /** Numele medicilor, din exportul „Doctori”, daca a fost incarcat (UID => nume). */
    private function doctorNames(): array
    {
        $names = [];
        foreach ($this->rows('doctori') as $row) {
            $uid = null;
            $name = null;
            foreach ($row as $key => $value) {
                $value = trim((string) $value, " |\t");
                if (! $uid && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-/i', $value)) {
                    $uid = $value;
                } elseif (! $name && preg_match('/nume|name|doctor/', $key) && ! preg_match('/^[0-9a-f-]{20,}$/i', $value) && $value !== '') {
                    $name = $value;
                }
            }
            if ($uid && $name) {
                $names[$uid] = $name;
            }
        }

        return $names;
    }

    private function matchTeamMember(?string $name): ?int
    {
        if (! $name) {
            return null;
        }
        $key = fn (string $s) => collect(preg_split('/\s+/', Str::lower(Str::ascii(preg_replace('/^(dr|asist|med)\.?\s+/i', '', trim($s))))))->sort()->implode(' ');
        $wanted = $key($name);

        return TeamMember::query()->get(['id', 'name'])->first(fn ($m) => $key($m->name) === $wanted)?->id;
    }

    private function phoneKey(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : '';
    }

    private function clean(?string $value, int $max): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)));

        return $value === '' ? null : Str::limit($value, $max - 1, '…');
    }

    private function longText(?string $value): ?string
    {
        $value = trim(str_replace(["\r\n", "\r"], "\n", strip_tags(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));

        return $value === '' ? null : $value;
    }

    private function number(?string $value, float $min, float $max): ?float
    {
        $value = str_replace(',', '.', trim((string) $value));
        if ($value === '' || ! is_numeric($value)) {
            return null;
        }
        $n = (float) $value;

        return $n >= $min && $n <= $max ? $n : null;
    }

    private function date(?string $value, string $file, int $row, string $label): ?string
    {
        $value = trim((string) $value);
        // 0000-00-00 si 1970-01-01 sunt valorile „necompletat” din SoftVet.
        if ($value === '' || str_starts_with($value, '0000') || str_starts_with($value, '1970-01-01')) {
            return null;
        }
        try {
            $date = preg_match('/^\d{2}[.\/-]\d{2}[.\/-]\d{4}$/', $value)
                ? CarbonImmutable::createFromFormat('d#m#Y', $value) : CarbonImmutable::parse(substr($value, 0, 10));
        } catch (Throwable) {
            $this->warn($file, $row, $label.' ilizibilă, lăsată goală');

            return null;
        }
        if ($date->year < 1985 || $date->isAfter(now()->addDay())) {
            $this->warn($file, $row, $label.' imposibilă ('.$date->format('d.m.Y').'), lăsată goală');

            return null;
        }

        return $date->toDateString();
    }

    private function dateTime(?string $value): ?CarbonImmutable
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000')) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function warn(string $file, int $index, string $message): void
    {
        // Randul din fisier (antetul e randul 1); fara date personale in raport.
        $this->report['warnings'][] = $file.', rândul '.($index + 2).': '.$message;
    }
}
