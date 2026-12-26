<?php

namespace App\Services\Flow;

use App\Enums\Flow\RoomStatus;
use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\ClinicTask;
use App\Models\Room;
use App\Models\TaskTemplate;
use App\Models\User;
use App\Models\Visit;
use App\Services\Flow\Alerts\AlertDispatcher;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sarcinile din circuitul pacientului. Preluarea este atomica (un singur responsabil, confirmat de server);
 * fiecare pas, inclusiv versiunile rezultatelor la retrimitere, ramane in istoric.
 */
class TaskBoard
{
    public function __construct(private readonly AlertDispatcher $alerts, private readonly TaskAccess $access) {}

    public function create(array $data, ?User $actor = null): ClinicTask
    {
        $template = ! empty($data['template_id']) ? TaskTemplate::find($data['template_id']) : null;
        $visit = ! empty($data['visit_id']) ? Visit::find($data['visit_id']) : null;
        $kind = $data['kind'] ?? $template?->kind ?? 'medical';
        if (! in_array($kind, ['medical', 'administrativ', 'curatare'], true)) {
            $kind = 'medical';
        }
        if ($kind === 'medical' && ! $visit) {
            throw new FlowException('O sarcină medicală trebuie legată de vizita pacientului. Sarcinile administrative pot exista fără pacient.');
        }
        if ($visit && ($visit->isClosed())) {
            throw new FlowException('Vizita este închisă; nu se mai pot adăuga sarcini.');
        }
        $title = trim((string) ($data['title'] ?? '')) ?: $template?->name;
        if (! $title) {
            throw new FlowException('Scrieți ce trebuie făcut sau alegeți un șablon.');
        }
        $priority = TaskPriority::tryFrom((string) ($data['priority'] ?? '')) ?? $template?->priority ?? TaskPriority::Normal;
        $scheduled = ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null;
        if ($scheduled && $priority !== TaskPriority::Urgent && $scheduled->gt(now()->addMinute())) {
            $priority = TaskPriority::Scheduled;
        }
        $base = $scheduled && $scheduled->gt(now()) ? $scheduled->copy() : now();
        $minutes = fn (string $key) => isset($data[$key]) && $data[$key] !== '' && $data[$key] !== null ? (int) $data[$key] : $template?->{$key};
        $room = ! empty($data['room_id']) ? Room::find($data['room_id']) : null;
        $doctorUserId = $data['doctor_user_id'] ?? $visit?->doctor?->user_id ?? ($actor?->hasRole(Role::Doctor->value) ? $actor->id : null);
        $group = array_key_exists('eligible_role', $data) ? ($data['eligible_role'] ?: null) : $template?->eligible_role;
        if ($group !== null && ! array_key_exists($group, TaskAccess::groups())) {
            $group = null;
        }

        return DB::transaction(function () use ($data, $template, $visit, $kind, $title, $priority, $scheduled, $base, $minutes, $room, $doctorUserId, $group, $actor) {
            $claim = $minutes('claim_minutes');
            $start = $minutes('start_minutes');
            $done = $minutes('done_minutes');
            $task = ClinicTask::create([
                'visit_id' => $visit?->id, 'template_id' => $template?->id, 'service_id' => $data['service_id'] ?? $template?->service_id,
                'room_id' => $room?->id ?? ($kind === 'medical' ? $visit?->room_id : null), 'kind' => $kind, 'title' => Str::limit($title, 155, ''),
                'priority' => $priority, 'status' => TaskStatus::Open, 'eligible_role' => $group, 'assigned_to' => $data['assigned_to'] ?? null,
                'doctor_user_id' => $doctorUserId,
                'requires_validation' => (bool) ($data['requires_validation'] ?? $template?->requires_validation ?? false) && $kind === 'medical',
                'mandatory' => (bool) ($data['mandatory'] ?? $template?->mandatory ?? ($kind === 'medical')),
                'instructions' => ($data['instructions'] ?? null) ?: $template?->instructions, 'checklist' => self::cleanChecklist($data['checklist'] ?? $template?->checklist ?? []),
                'scheduled_at' => $scheduled, 'due_claim_at' => $claim ? $base->copy()->addMinutes($claim) : null,
                'due_start_at' => $start ? $base->copy()->addMinutes(($claim ?? 0) + $start) : null,
                'due_done_at' => $done ? $base->copy()->addMinutes(($claim ?? 0) + ($start ?? 0) + $done) : null,
                'repeat_every_minutes' => $minutes('repeat_every_minutes') ?: null, 'repeat_until' => ! empty($data['repeat_until']) ? Carbon::parse($data['repeat_until']) : null,
                'series_id' => $data['series_id'] ?? null, 'created_by' => $actor?->id,
            ]);
            if (! $task->series_id && $task->repeat_every_minutes) {
                $task->forceFill(['series_id' => $task->id])->save();
            }
            $this->event($task, 'created', $actor, $task->assigned_to ? 'Desemnată: '.User::find($task->assigned_to)?->name : null);
            if ($task->isDue()) {
                app(Alerts\AlertEngine::class)->announce($task);
            }

            return $task;
        });
    }

    /** Preluare atomica: daca doua persoane apasa simultan, serverul aloca unui singur responsabil si o anunta pe cealalta. */
    public function claim(ClinicTask $task, User $user): ClinicTask
    {
        if (! $this->access->canClaim($user, $task)) {
            throw new FlowException('Sarcina nu vă este destinată.');
        }
        $won = ClinicTask::query()->whereKey($task->id)->where('status', TaskStatus::Open->value)->whereNull('assignee_id')
            ->update(['status' => TaskStatus::Claimed->value, 'assignee_id' => $user->id, 'claimed_at' => now(), 'updated_at' => now(),
                // Dupa preluare, urgenta trebuie inceputa repede; altfel alerta se reia catre responsabil si medic.
                'due_start_at' => $task->due_start_at ?? ($task->priority === TaskPriority::Urgent ? now()->addMinutes(max(1, (int) Settings::get('flow.urgent_start_minutes', 2))) : null)]);
        $task->refresh();
        if (! $won) {
            $this->event($task, 'claim_rejected', $user);
            throw new FlowException($task->assignee ? 'A preluat-o deja '.$task->assignee->name.'.' : 'Sarcina nu mai poate fi preluată ('.$task->status->label().').');
        }
        $this->event($task, 'claimed', $user);

        return $task;
    }

    public function start(ClinicTask $task, User $user): ClinicTask
    {
        $this->assertOwner($task, $user);
        if (! in_array($task->status, [TaskStatus::Claimed, TaskStatus::Returned], true)) {
            throw new FlowException('Sarcina nu poate fi începută acum ('.$task->status->label().').');
        }
        $task->forceFill(['status' => TaskStatus::InProgress, 'started_at' => $task->started_at ?? now(), 'overdue_alerted' => null, 'last_alert_at' => null])->save();
        $this->event($task, 'started', $user);

        return $task;
    }

    /** Executata: valorile obligatorii din checklist trebuie completate. La retrimitere, versiunea creste. */
    public function complete(ClinicTask $task, User $user, array $results = [], ?string $notes = null): ClinicTask
    {
        $this->assertOwner($task, $user);
        if ($task->status === TaskStatus::Claimed || $task->status === TaskStatus::Returned) {
            $this->start($task, $user);
        }
        if ($task->status !== TaskStatus::InProgress) {
            throw new FlowException('Sarcina nu este în curs ('.$task->status->label().').');
        }
        $clean = [];
        $missing = [];
        foreach ((array) $task->checklist as $i => $item) {
            $key = (string) ($item['key'] ?? $i);
            $value = $results[$key] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            if (($item['type'] ?? 'check') === 'check') {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }
            if (! empty($item['required']) && ($value === null || $value === '' || $value === false)) {
                $missing[] = $item['label'] ?? $key;
            }
            if (($item['type'] ?? '') === 'number' && $value !== null && $value !== '' && ! is_numeric(str_replace(',', '.', (string) $value))) {
                $missing[] = ($item['label'] ?? $key).' (număr)';
            }
            $clean[$key] = is_string($value) ? Str::limit($value, 300, '') : $value;
        }
        if ($missing) {
            throw new FlowException('Completați câmpurile obligatorii.', $missing);
        }
        $returned = $task->events()->where('kind', 'returned')->exists();

        return DB::transaction(function () use ($task, $user, $clean, $notes, $returned) {
            $task->forceFill(['status' => TaskStatus::Done, 'done_at' => now(), 'results' => $clean, 'notes' => $notes !== null ? Str::limit(trim($notes), 2000, '') : $task->notes,
                'version' => $returned ? $task->version + 1 : $task->version, 'overdue_alerted' => null])->save();
            $this->event($task, 'done', $user, null, ['version' => $task->version, 'results' => $clean, 'notes' => $task->notes]);
            $this->afterDone($task, $user);

            return $task;
        });
    }

    public function validate(ClinicTask $task, User $doctor, ?string $note = null): ClinicTask
    {
        if (! $doctor->can(Permission::TASKS_VALIDATE)) {
            throw new FlowException('Validarea medicală o face medicul.');
        }
        if ($task->status !== TaskStatus::Done || ! $task->requires_validation) {
            throw new FlowException('Sarcina nu așteaptă validare.');
        }
        $task->forceFill(['status' => TaskStatus::Validated, 'validated_at' => now(), 'validated_by' => $doctor->id])->save();
        $this->event($task, 'validated', $doctor, $note, ['version' => $task->version]);

        return $task;
    }

    /** Retrimitere pentru corectare, cu motiv; responsabilul ramane acelasi si primeste alerta. */
    public function returnForCorrection(ClinicTask $task, User $doctor, string $reason): ClinicTask
    {
        if (! $doctor->can(Permission::TASKS_VALIDATE)) {
            throw new FlowException('Retrimiterea o face medicul.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new FlowException('Scrieți motivul corectării.');
        }
        if ($task->status !== TaskStatus::Done) {
            throw new FlowException('Doar o sarcină executată poate fi retrimisă.');
        }
        $task->forceFill(['status' => TaskStatus::Returned, 'status_note' => Str::limit($reason, 490), 'done_at' => null, 'last_alert_at' => now()])->save();
        $this->event($task, 'returned', $doctor, $reason, ['version' => $task->version]);
        if ($task->assignee_id) {
            $this->alerts->toUsers([$task->assignee_id], 'returned', $task->priority, 'Corectare cerută: '.$task->title, $reason, $task);
        }

        return $task;
    }

    public function block(ClinicTask $task, User $user, string $reason): ClinicTask
    {
        $this->assertOwner($task, $user);
        $reason = trim($reason);
        if ($reason === '') {
            throw new FlowException('Scrieți de ce este blocată sarcina.');
        }
        $task->forceFill(['status' => TaskStatus::Blocked, 'status_note' => Str::limit($reason, 490)])->save();
        $this->event($task, 'blocked', $user, $reason);
        $this->alerts->toUsers(app(TaskAccess::class)->escalationTargets($task), 'blocked', $task->priority, 'Sarcină blocată: '.$task->title,
            $user->name.': '.$reason, $task);

        return $task;
    }

    public function unblock(ClinicTask $task, User $user): ClinicTask
    {
        if ($task->status !== TaskStatus::Blocked) {
            throw new FlowException('Sarcina nu este blocată.');
        }
        if ($task->assignee_id !== $user->id && ! $user->can(Permission::TASKS_MANAGE)) {
            throw new FlowException('Doar responsabilul sau cine coordonează sarcinile o poate debloca.');
        }
        $task->forceFill(['status' => $task->started_at ? TaskStatus::InProgress : TaskStatus::Claimed, 'status_note' => null])->save();
        $this->event($task, 'unblocked', $user);

        return $task;
    }

    /** Transfer motivat: catre un coleg (devine responsabil) sau inapoi la echipa (alertele de preluare reincep). */
    public function transfer(ClinicTask $task, User $actor, ?User $to, string $reason): ClinicTask
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new FlowException('Scrieți motivul transferului.');
        }
        if (! $task->status->isActive()) {
            throw new FlowException('Sarcina este '.mb_strtolower($task->status->label()).'.');
        }
        if ($task->assignee_id !== $actor->id && ! $actor->can(Permission::TASKS_MANAGE)) {
            throw new FlowException('Doar responsabilul sau cine coordonează sarcinile o poate transfera.');
        }
        if ($to && ! $this->access->canClaim($to, $task) && ! $to->can(Permission::TASKS_WORK)) {
            throw new FlowException($to->name.' nu poate prelua sarcini.');
        }
        $from = $task->assignee?->name;
        if ($to) {
            $task->forceFill(['assignee_id' => $to->id, 'assigned_to' => $to->id, 'status' => $task->status === TaskStatus::Open ? TaskStatus::Claimed : $task->status,
                'claimed_at' => $task->claimed_at ?? now()])->save();
            $this->alerts->toUsers([$to->id], 'transferred', $task->priority, 'Sarcină transferată ție: '.$task->title, $actor->name.': '.$reason, $task);
        } else {
            $task->forceFill(['assignee_id' => null, 'assigned_to' => null, 'status' => TaskStatus::Open, 'claimed_at' => null, 'started_at' => null,
                'last_alert_at' => null, 'alert_count' => 0, 'escalated_at' => null, 'overdue_alerted' => null])->save();
            app(Alerts\AlertEngine::class)->announce($task);
        }
        $this->event($task, 'transferred', $actor, $reason, ['from' => $from, 'to' => $to?->name ?? 'echipa']);

        return $task;
    }

    public function cancel(ClinicTask $task, User $actor, string $reason): ClinicTask
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new FlowException('Scrieți motivul anulării.');
        }
        if (! $task->status->isActive()) {
            throw new FlowException('Sarcina este deja '.mb_strtolower($task->status->label()).'.');
        }
        $task->forceFill(['status' => TaskStatus::Cancelled, 'status_note' => Str::limit($reason, 490)])->save();
        $this->event($task, 'cancelled', $actor, $reason);
        if ($task->kind === 'curatare' && $task->room && $task->room->status === RoomStatus::Cleaning) {
            app(VisitFlow::class)->setRoomStatus($task->room, RoomStatus::Free, $actor);
        }

        return $task;
    }

    public function addParticipant(ClinicTask $task, User $user, ?User $actor = null): void
    {
        if ($task->assignee_id === $user->id || $task->participants()->whereKey($user->id)->exists()) {
            return;
        }
        $task->participants()->attach($user->id, ['created_at' => now()]);
        $this->event($task, 'participant', $actor ?? $user, $user->name);
    }

    /** Cerere de ajutor: alerta catre grupul eligibil, fara a schimba responsabilul. */
    public function requestHelp(ClinicTask $task, User $user, ?string $note = null): void
    {
        $this->event($task, 'help', $user, $note);
        $ids = TaskAccess::usersInGroup($task->eligible_role ?: 'medical')->reject(fn ($id) => $id === $user->id);
        $this->alerts->toUsers($ids, 'help', $task->priority === TaskPriority::Urgent ? TaskPriority::Urgent : TaskPriority::High,
            'Ajutor cerut: '.$task->title, $user->name.($note ? ': '.$note : ''), $task);
    }

    private function afterDone(ClinicTask $task, User $user): void
    {
        if ($task->kind === 'curatare' && $task->room) {
            app(VisitFlow::class)->setRoomStatus($task->room, RoomStatus::Free, $user);
        }
        if ($task->requires_validation) {
            $this->alerts->toUsers(app(TaskAccess::class)->escalationTargets($task), 'to_validate', TaskPriority::Normal,
                'De validat: '.$task->title, ($task->visit ? $task->visit->petLabel().' · ' : '').$user->name, $task);
        }
        // Sarcina recurenta (de exemplu monitorizare ATI): urmatoarea aparitie, cat timp vizita e deschisa si nu s-a depasit limita.
        if ($task->repeat_every_minutes && $task->version === 1) {
            $next = ($task->scheduled_at ?? $task->created_at)->copy()->addMinutes($task->repeat_every_minutes);
            while ($next->lt(now())) {
                $next->addMinutes($task->repeat_every_minutes);
            }
            $visitOpen = ! $task->visit || ! $task->visit->isClosed();
            $already = ClinicTask::where('series_id', $task->series_id)->where('id', '>', $task->id)->exists();
            if ($visitOpen && ! $already && (! $task->repeat_until || $next->lte($task->repeat_until))) {
                $this->create(['visit_id' => $task->visit_id, 'template_id' => $task->template_id, 'service_id' => $task->service_id, 'room_id' => $task->room_id,
                    'kind' => $task->kind, 'title' => $task->title, 'priority' => TaskPriority::Scheduled->value, 'eligible_role' => $task->eligible_role,
                    'assigned_to' => $task->assigned_to, 'doctor_user_id' => $task->doctor_user_id, 'requires_validation' => $task->requires_validation,
                    'mandatory' => $task->mandatory, 'instructions' => $task->instructions, 'checklist' => $task->checklist, 'scheduled_at' => $next,
                    'repeat_every_minutes' => $task->repeat_every_minutes, 'repeat_until' => $task->repeat_until, 'series_id' => $task->series_id], $user);
            }
        }
    }

    private function assertOwner(ClinicTask $task, User $user): void
    {
        if ($task->assignee_id !== $user->id) {
            throw new FlowException($task->assignee_id ? 'Responsabil este '.$task->assignee?->name.'.' : 'Preluați întâi sarcina.');
        }
    }

    public function event(ClinicTask $task, string $kind, ?User $user, ?string $note = null, ?array $data = null): void
    {
        $task->events()->create(['kind' => $kind, 'user_id' => $user?->id, 'user_name' => $user?->name, 'note' => $note ? Str::limit($note, 490) : null,
            'data' => $data, 'created_at' => now()]);
    }

    /** Checklist: [{key, label, type: check|number|text, unit, required}] */
    public static function cleanChecklist(mixed $items): array
    {
        $out = [];
        foreach ((array) $items as $i => $item) {
            if (is_string($item)) {
                $item = ['label' => $item];
            }
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = Str::slug((string) ($item['key'] ?? $label), '_') ?: 'c'.$i;
            while (isset($out[$key])) {
                $key .= '_';
            }
            $out[$key] = ['key' => $key, 'label' => Str::limit($label, 80, ''), 'type' => in_array($item['type'] ?? 'check', ['check', 'number', 'text'], true) ? ($item['type'] ?? 'check') : 'check',
                'unit' => isset($item['unit']) ? Str::limit(trim((string) $item['unit']), 12, '') : null, 'required' => (bool) ($item['required'] ?? false)];
        }

        return array_values($out);
    }
}
