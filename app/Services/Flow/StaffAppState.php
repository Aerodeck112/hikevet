<?php

namespace App\Services\Flow;

use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use App\Enums\Flow\VisitStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\ClinicTask;
use App\Models\Room;
use App\Models\StaffAlert;
use App\Models\StaffDevice;
use App\Models\TaskTemplate;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Str;

/**
 * Ce vede aplicatia echipei pe telefon. Blocat: doar urgentele nepreluate, fara date despre pacient, si lista
 * persoanelor cu PIN. Deblocat: sarcinile, validarile si pacientii, dupa drepturile persoanei.
 */
class StaffAppState
{
    public function __construct(private readonly TaskAccess $access, private readonly StaffAccess $staff) {}

    public function locked(StaffDevice $device): array
    {
        return [
            'locked' => true, 'device' => $device->name, 'autoLock' => $this->staff->autoLockSeconds(),
            'roster' => $this->staff->roster()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'initials' => $this->initials($u->name),
                'role' => $this->roleLabel($u)])->all(),
            'urgent' => $this->openQuery()->where('priority', TaskPriority::Urgent->value)->with(['room', 'visit.room'])->get()
                ->map(fn (ClinicTask $t) => ['id' => $t->id, 'where' => $t->room?->name ?? $t->visit?->room?->name ?? 'Clinică',
                    'age' => $this->age($t->scheduled_at ?? $t->created_at)])->values()->all(),
        ];
    }

    public function unlocked(StaffDevice $device, User $user): array
    {
        $can = [
            'manage' => $user->can(Permission::TASKS_MANAGE), 'validate' => $user->can(Permission::TASKS_VALIDATE),
            'visits' => $user->can(Permission::VISITS_MANAGE), 'clinical' => $user->can(Permission::VISITS_CLINICAL),
        ];
        $with = ['visit.pet', 'visit.client', 'visit.room', 'room', 'assignee', 'assignedTo', 'participants'];
        $open = $this->openQuery()->with($with)->get()->filter(fn (ClinicTask $t) => $this->access->canClaim($user, $t))
            ->sortBy(fn (ClinicTask $t) => [$t->priority->rank(), $t->created_at->timestamp])->values();
        $mine = ClinicTask::query()->with($with)->where('assignee_id', $user->id)
            ->whereIn('status', [TaskStatus::Claimed->value, TaskStatus::InProgress->value, TaskStatus::Returned->value, TaskStatus::Blocked->value])
            ->get()->sortBy(fn (ClinicTask $t) => [$t->status === TaskStatus::Returned ? 0 : 1, $t->priority->rank(), $t->claimed_at?->timestamp])->values();
        $validate = $can['validate'] ? ClinicTask::query()->with($with)->where('status', TaskStatus::Done->value)->where('requires_validation', true)
            ->orderByRaw('CASE WHEN doctor_user_id = ? THEN 0 ELSE 1 END', [$user->id])->orderBy('done_at')->limit(40)->get() : collect();
        $upcoming = ClinicTask::query()->with($with)->where('status', TaskStatus::Open->value)->where('scheduled_at', '>', now())
            ->where('scheduled_at', '<=', now()->addHours(3))->orderBy('scheduled_at')->limit(20)->get()
            ->filter(fn (ClinicTask $t) => $this->access->canClaim($user, $t))->values();
        $others = $can['manage'] ? ClinicTask::query()->with($with)->whereIn('status', [TaskStatus::Claimed->value, TaskStatus::InProgress->value, TaskStatus::Blocked->value, TaskStatus::Returned->value])
            ->where('assignee_id', '!=', $user->id)->orderBy('claimed_at')->limit(40)->get() : collect();

        $alerts = StaffAlert::query()->where('user_id', $user->id)->where('created_at', '>=', now()->subMinutes(30))->latest('id')->limit(30)->get();
        $visits = $can['visits'] || $can['validate'] ? Visit::query()->with(['pet', 'client', 'room', 'doctor', 'tasks'])->whereNull('closed_at')
            ->where('status', '!=', VisitStatus::Cancelled->value)->where('arrived_at', '>=', now()->subDays(3))->orderBy('arrived_at')->get() : collect();

        return [
            'locked' => false, 'device' => $device->name, 'autoLock' => $this->staff->autoLockSeconds(), 'serverTime' => now()->toIso8601String(),
            'me' => ['id' => $user->id, 'name' => $user->name, 'initials' => $this->initials($user->name), 'role' => $this->roleLabel($user), 'can' => $can],
            'open' => $open->map(fn ($t) => $this->task($t, $user))->all(),
            'mine' => $mine->map(fn ($t) => $this->task($t, $user))->all(),
            'validate' => $validate->map(fn ($t) => $this->task($t, $user))->all(),
            'upcoming' => $upcoming->map(fn ($t) => $this->task($t, $user))->all(),
            'others' => $others->map(fn ($t) => $this->task($t, $user))->all(),
            'alerts' => $alerts->map(fn (StaffAlert $a) => ['id' => $a->id, 'kind' => $a->kind, 'priority' => $a->priority->value, 'title' => $a->title, 'body' => $a->body,
                'task' => $a->clinic_task_id, 'seen' => (bool) $a->seen_at, 'at' => $a->created_at->format('H:i:s')])->all(),
            'visits' => $visits->map(fn (Visit $v) => ['id' => $v->id, 'title' => $v->title(), 'pet' => $v->petLabel(), 'stage' => Visit::stageLabel($v->stage()), 'stageKey' => $v->stage(),
                'room' => $v->room?->name, 'doctor' => $v->doctor?->name, 'priority' => $v->priority->value, 'minutes' => $v->minutesInStage(),
                'openTasks' => $v->tasks->filter(fn ($t) => $t->status->isActive())->count()])->all(),
            'rooms' => Room::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get()->map(fn (Room $r) => ['id' => $r->id, 'name' => $r->name, 'status' => $r->status->value,
                'statusLabel' => $r->status->label()])->all(),
            'templates' => $can['manage'] ? TaskTemplate::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'priority', 'kind'])
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'priority' => $t->priority->value, 'kind' => $t->kind])->all() : [],
            'colleagues' => User::query()->where('is_active', true)->whereKeyNot($user->id)->role(TaskAccess::rolesFor(null))->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'groups' => collect(TaskAccess::groups())->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
        ];
    }

    public function task(ClinicTask $t, User $user): array
    {
        $owner = $t->assignee_id === $user->id;
        $manage = $user->can(Permission::TASKS_MANAGE);
        $validator = $user->can(Permission::TASKS_VALIDATE);
        $active = $t->status->isActive();

        return [
            'id' => $t->id, 'title' => $t->title, 'kind' => $t->kind, 'priority' => $t->priority->value, 'priorityLabel' => $t->priority->label(),
            'status' => $t->status->value, 'statusLabel' => $t->status->label(), 'patient' => $t->visit?->petLabel(), 'owner' => $t->visit?->client?->name ?? $t->visit?->client_name,
            'room' => $t->room?->name ?? $t->visit?->room?->name, 'assignee' => $t->assignee?->name, 'designated' => $t->assignedTo?->name,
            'overdue' => $t->overdueStage(), 'age' => $this->age($t->scheduled_at && $t->scheduled_at->gt($t->created_at) ? $t->scheduled_at : $t->created_at),
            'scheduled' => $t->scheduled_at?->format('H:i'), 'instructions' => $t->instructions, 'checklist' => array_values((array) $t->checklist),
            'results' => (object) ((array) $t->results), 'notes' => $t->notes, 'statusNote' => $t->status_note, 'requiresValidation' => $t->requires_validation,
            'version' => $t->version, 'participants' => $t->participants->pluck('name')->all(),
            'can' => [
                'claim' => $t->status === TaskStatus::Open && $t->isDue() && $this->access->canClaim($user, $t),
                'start' => $owner && in_array($t->status, [TaskStatus::Claimed, TaskStatus::Returned], true),
                'complete' => $owner && in_array($t->status, [TaskStatus::Claimed, TaskStatus::InProgress, TaskStatus::Returned], true),
                'block' => $owner && in_array($t->status, [TaskStatus::Claimed, TaskStatus::InProgress], true),
                'unblock' => $t->status === TaskStatus::Blocked && ($owner || $manage),
                'transfer' => $active && ($owner || $manage),
                'cancel' => $active && $manage,
                'help' => $owner && $active,
                'join' => ! $owner && $t->status->isOwned() && ! $t->participants->contains('id', $user->id),
                'validate' => $validator && $t->status === TaskStatus::Done && $t->requires_validation,
            ],
        ];
    }

    /** Sarcinile deschise care trebuie preluate acum (cele programate intra la termen). */
    private function openQuery()
    {
        return ClinicTask::query()->where('status', TaskStatus::Open->value)->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()));
    }

    private function age($from): string
    {
        $s = max(0, (int) $from->diffInSeconds(now()));

        return $s < 60 ? $s.' s' : ($s < 3600 ? intdiv($s, 60).' min' : intdiv($s, 3600).' h '.intdiv($s % 3600, 60).' min');
    }

    private function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($p) => Str::upper(Str::substr($p, 0, 1)))->implode('');
    }

    private function roleLabel(User $user): string
    {
        return collect(Role::cases())->filter(fn ($r) => $user->hasRole($r->value))->map->label()->implode(', ');
    }
}
