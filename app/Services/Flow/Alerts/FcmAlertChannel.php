<?php

namespace App\Services\Flow\Alerts;

use App\Enums\Flow\TaskPriority;
use App\Models\StaffAlert;
use App\Models\StaffDevice;
use App\Services\Flow\Firebase;
use Illuminate\Support\Facades\Cache;

/**
 * Trimite alertele pe telefoanele echipei (aplicatia Android). Mesajul contine doar tipul alertei si numele sarcinii,
 * fara date despre pacient: detaliile apar in aplicatie. Urgentele nepreluate suna si pe telefoanele blocate.
 */
class FcmAlertChannel implements AlertChannel
{
    public const LABELS = [
        'task_new' => 'Sarcină nouă', 'task_repeat' => 'Sarcină nepreluată', 'escalation' => 'Nepreluată la timp', 'overdue' => 'Termen depășit',
        'returned' => 'Corectare cerută', 'blocked' => 'Sarcină blocată', 'transferred' => 'Sarcină transferată ție', 'help' => 'Un coleg cere ajutor',
        'to_validate' => 'De validat', 'to_collect' => 'De încasat',
    ];

    public function __construct(private readonly Firebase $firebase) {}

    public function send(StaffAlert $alert): void
    {
        if (! $this->firebase->enabled()) {
            return;
        }
        $urgent = $alert->priority === TaskPriority::Urgent;
        $task = $alert->task;
        $data = ['type' => 'alert', 'alert_id' => $alert->id, 'kind' => $alert->kind, 'priority' => $alert->priority->value,
            'title' => ($urgent ? 'URGENȚĂ · ' : '').(self::LABELS[$alert->kind] ?? 'Alertă'), 'body' => $task?->title, 'task_id' => $alert->clinic_task_id];

        foreach ($this->active()->where('current_user_id', $alert->user_id)->get() as $device) {
            $this->firebase->send($device, $data, $urgent);
        }

        // Telefoanele blocate primesc doar urgentele nepreluate, o data pe runda, fara niciun detaliu.
        if ($urgent && in_array($alert->kind, ['task_new', 'task_repeat'], true) && $alert->clinic_task_id
            && Cache::add('flux:fcm-locked:'.$alert->clinic_task_id.':'.$alert->round, 1, 300)) {
            foreach ($this->active()->whereNull('current_user_id')->get() as $device) {
                $this->firebase->send($device, ['type' => 'urgent_locked', 'priority' => 'urgenta', 'title' => 'URGENȚĂ', 'body' => 'Deblocați telefonul pentru a prelua.'], true);
            }
        }
    }

    private function active()
    {
        return StaffDevice::query()->whereNull('revoked_at')->whereNotNull('push_token');
    }
}
