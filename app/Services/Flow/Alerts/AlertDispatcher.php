<?php

namespace App\Services\Flow\Alerts;

use App\Enums\Flow\TaskPriority;
use App\Models\ClinicTask;
use App\Models\StaffAlert;
use App\Models\Visit;
use App\Services\Flow\TaskAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/** Scrie alertele (cate una pentru fiecare persoana) si le trimite prin canalele configurate. */
class AlertDispatcher
{
    /** @var list<AlertChannel> */
    private array $channels;

    public function __construct()
    {
        $this->channels = array_map(fn (string $class) => app($class), (array) config('hikevet.flow_alert_channels', []));
    }

    /** @return Collection<int, StaffAlert> */
    public function toUsers(iterable $userIds, string $kind, TaskPriority $priority, string $title, ?string $body = null,
        ?ClinicTask $task = null, ?Visit $visit = null, int $round = 1, ?string $audience = null): Collection
    {
        $out = collect();
        foreach (collect($userIds)->filter()->unique() as $userId) {
            $alert = StaffAlert::create(['user_id' => $userId, 'audience' => $audience, 'clinic_task_id' => $task?->id, 'visit_id' => $visit?->id ?? $task?->visit_id,
                'kind' => $kind, 'priority' => $priority, 'title' => mb_substr($title, 0, 160), 'body' => $body ? mb_substr($body, 0, 300) : null,
                'round' => $round, 'created_at' => now()]);
            foreach ($this->channels as $channel) {
                try {
                    $channel->send($alert);
                } catch (\Throwable $e) {
                    // Un canal cazut nu opreste fluxul; alerta ramane in aplicatie si pe panouri.
                    Log::warning('Alertă nelivrată pe '.get_class($channel).': '.$e->getMessage());
                }
            }
            $out->push($alert);
        }

        return $out;
    }

    public function toAudience(string $group, string $kind, TaskPriority $priority, string $title, ?string $body = null,
        ?ClinicTask $task = null, ?Visit $visit = null, int $round = 1): Collection
    {
        return $this->toUsers(TaskAccess::usersInGroup($group), $kind, $priority, $title, $body, $task, $visit, $round, $group);
    }
}
