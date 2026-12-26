<?php

namespace App\Services\Flow;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\ClinicTask;
use App\Models\User;
use Illuminate\Support\Collection;

/** Cine vede, poate prelua si primeste alerte pentru o sarcina, dupa rol si desemnare. */
class TaskAccess
{
    /** Grupurile eligibile pe care le poate alege cine creeaza o sarcina. */
    public static function groups(): array
    {
        return [
            '' => 'Toată echipa',
            'medical' => 'Personal medical (medici și asistenți)',
            'assistant' => 'Asistenți / tehnicieni',
            'doctor' => 'Medici',
            'reception' => 'Recepție',
        ];
    }

    /** @return list<string> */
    public static function rolesFor(?string $group): array
    {
        return match ($group) {
            'medical' => [Role::Doctor->value, Role::Assistant->value],
            'assistant' => [Role::Assistant->value],
            'doctor' => [Role::Doctor->value],
            'reception' => [Role::Reception->value],
            default => [Role::Reception->value, Role::Doctor->value, Role::Assistant->value],
        };
    }

    public function matchesGroup(User $user, ?string $group): bool
    {
        return $user->hasAnyRole(self::rolesFor($group ?: null));
    }

    public function canSee(User $user, ClinicTask $task): bool
    {
        if (! $user->is_active || ! $user->can(Permission::TASKS_WORK)) {
            return false;
        }

        return $user->can(Permission::TASKS_MANAGE) || $user->can(Permission::TASKS_VALIDATE) || $this->canClaim($user, $task)
            || $task->assignee_id === $user->id || $task->participants->contains('id', $user->id);
    }

    public function canClaim(User $user, ClinicTask $task): bool
    {
        if (! $user->is_active || ! $user->can(Permission::TASKS_WORK)) {
            return false;
        }
        if ($task->assigned_to) {
            return $task->assigned_to === $user->id || $user->can(Permission::TASKS_MANAGE);
        }

        return $this->matchesGroup($user, $task->eligible_role) || $user->can(Permission::TASKS_MANAGE);
    }

    /** Cui suna alerta de preluare: persoana desemnata sau grupul eligibil (conturi active). */
    public function audience(ClinicTask $task): Collection
    {
        if ($task->assigned_to) {
            return User::query()->whereKey($task->assigned_to)->where('is_active', true)->pluck('id');
        }

        return self::usersInGroup($task->eligible_role);
    }

    public static function usersInGroup(?string $group): Collection
    {
        return User::query()->where('is_active', true)->role(self::rolesFor($group ?: null))->pluck('id')->unique()->values();
    }

    /** Medicul alertat la escaladare: medicul sarcinii, al vizitei, autorul daca e medic; altfel toti medicii. */
    public function escalationTargets(ClinicTask $task): Collection
    {
        $ids = collect([$task->doctor_user_id, $task->visit?->doctor?->user_id])->filter()->unique()->values();
        if ($ids->isEmpty() && $task->creator?->hasRole(Role::Doctor->value)) {
            $ids = collect([$task->created_by]);
        }

        return $ids->isNotEmpty() ? $ids : self::usersInGroup('doctor');
    }
}
