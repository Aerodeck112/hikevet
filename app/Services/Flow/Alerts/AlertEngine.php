<?php

namespace App\Services\Flow\Alerts;

use App\Enums\Flow\TaskPriority;
use App\Enums\Flow\TaskStatus;
use App\Models\ClinicTask;
use App\Services\Flow\TaskAccess;
use App\Services\Flow\TaskBoard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Serviciul central de reamintiri: repeta alerta pana la preluarea explicita (confirmata de server) si escaladeaza la
 * medic dupa intervalul prioritatii. Ruleaza din planificator la 10 secunde si, ca rezerva, la cererile panourilor,
 * independent de tableta sau telefonul deschis. Vazut / citit nu opreste repetarea.
 */
class AlertEngine
{
    public function __construct(private readonly AlertDispatcher $alerts, private readonly TaskAccess $access) {}

    /** Prima alerta a unei sarcini noi (sau ajunse la termen, ori redeschise catre echipa). */
    public function announce(ClinicTask $task): void
    {
        $task->forceFill(['last_alert_at' => now(), 'alert_count' => 1])->save();
        $this->alerts->toUsers($this->access->audience($task), 'task_new', $task->priority, $this->title($task), $this->body($task), $task, round: 1,
            audience: $task->assigned_to ? null : ($task->eligible_role ?: 'all'));
        app(TaskBoard::class)->event($task, 'alert', null, 'Runda 1');
    }

    /** Ruleaza o tura de verificari; protejat de rulari simultane. */
    public function tick(?Carbon $now = null): int
    {
        $lock = Cache::lock('flow:alert-tick', 20);
        if (! $lock->get()) {
            return 0;
        }
        try {
            return $this->run($now ?? now());
        } finally {
            $lock->release();
        }
    }

    /** Apelata de panouri la fiecare reimprospatare; cel mult o data la 5 secunde. */
    public function maybeTick(): void
    {
        if (Cache::add('flow:alert-tick-recent', 1, 5)) {
            $this->tick();
        }
    }

    private function run(Carbon $now): int
    {
        $sent = 0;
        $open = ClinicTask::query()->with(['visit.doctor', 'room', 'creator'])->where('status', TaskStatus::Open->value)
            ->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', $now))->get();
        foreach ($open as $task) {
            $base = $task->scheduled_at && $task->scheduled_at->gt($task->created_at) ? $task->scheduled_at : $task->created_at;
            if (! $task->last_alert_at) {
                $this->announce($task);
                $sent++;
            } elseif ($task->last_alert_at->diffInSeconds($now) >= $task->priority->repeatSeconds() - 1) {
                $round = $task->alert_count + 1;
                $task->forceFill(['last_alert_at' => $now, 'alert_count' => $round])->save();
                $this->alerts->toUsers($this->access->audience($task), 'task_repeat', $task->priority, $this->title($task), $this->body($task).' · nepreluată de '
                    .$this->age($base, $now), $task, round: $round, audience: $task->assigned_to ? null : ($task->eligible_role ?: 'all'));
                $sent++;
            }
            if (! $task->escalated_at && $base->diffInSeconds($now) >= $task->priority->escalateSeconds() - 1) {
                $task->forceFill(['escalated_at' => $now])->save();
                $this->alerts->toUsers($this->access->escalationTargets($task), 'escalation', $task->priority, 'Nepreluată: '.$task->title,
                    $this->body($task).' · '.$this->age($base, $now).' fără responsabil', $task);
                app(TaskBoard::class)->event($task, 'escalated', null, 'Medic alertat după '.$this->age($base, $now));
                $sent++;
            }
        }

        $owned = ClinicTask::query()->with(['visit.doctor', 'room', 'assignee'])
            ->whereIn('status', [TaskStatus::Claimed->value, TaskStatus::InProgress->value, TaskStatus::Returned->value])
            ->where(fn ($q) => $q->where('due_start_at', '<', $now)->orWhere('due_done_at', '<', $now))->get();
        foreach ($owned as $task) {
            $stage = $task->overdueStage();
            if (! $stage) {
                continue;
            }
            $first = $task->overdue_alerted !== $stage;
            if (! $first && $task->last_alert_at && $task->last_alert_at->diffInSeconds($now) < $task->priority->repeatSeconds() - 1) {
                continue;
            }
            $task->forceFill(['overdue_alerted' => $stage, 'last_alert_at' => $now])->save();
            $label = $stage === 'incepere' ? 'neîncepută' : 'nefinalizată';
            $targets = collect([$task->assignee_id])->merge($this->access->escalationTargets($task))->filter()->unique();
            $this->alerts->toUsers($targets, 'overdue', $task->priority, 'Termen depășit: '.$task->title, $this->body($task).' · '.$label
                .($task->assignee ? ' · '.$task->assignee->name : ''), $task);
            if ($first) {
                app(TaskBoard::class)->event($task, 'overdue', null, 'Termen de '.($stage === 'incepere' ? 'începere' : 'finalizare').' depășit');
            }
            $sent++;
        }

        return $sent;
    }

    private function title(ClinicTask $task): string
    {
        return ($task->priority === TaskPriority::Urgent ? 'URGENȚĂ: ' : '').$task->title;
    }

    /** Text scurt: incaperea si pacientul (doar dupa deblocare cu PIN se vede pe telefon). */
    private function body(ClinicTask $task): string
    {
        return collect([$task->room?->name ?? $task->visit?->room?->name, $task->visit?->petLabel()])->filter()->implode(' · ') ?: 'Administrativ';
    }

    private function age(Carbon $from, Carbon $now): string
    {
        $s = (int) $from->diffInSeconds($now);

        return $s < 120 ? $s.' s' : intdiv($s, 60).' min';
    }
}
