<?php

namespace App\Filament\Pages;

use App\Enums\FlowStatus;
use App\Enums\Permission;
use App\Filament\Resources\Consultations\ConsultationResource;
use App\Filament\Resources\Patients\PatientResource;
use App\Models\Appointment;
use App\Services\Flow\FlowException;
use App\Services\Medical\ReceptionFlow;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use UnitEnum;

/** „Flux recepție”: programarile zilei pe coloane, actualizate singure la 20 de secunde. */
class ReceptionFlowPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|UnitEnum|null $navigationGroup = 'ERP';

    protected static ?string $navigationLabel = 'Flux recepție';

    protected static ?string $title = 'Flux recepție';

    protected static ?string $slug = 'flux-receptie';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.reception-flow';

    #[Url]
    public ?string $day = null;

    public ?int $historyFor = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::APPOINTMENTS_MANAGE);
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Appointment::query()->whereDate('starts_at', today())->whereIn('flow_status', ['asteptare', 'cabinet', 'de_incasat'])->count();

        return $n ?: null;
    }

    public function date(): Carbon
    {
        try {
            return Carbon::parse($this->day ?: 'today');
        } catch (\Throwable) {
            return Carbon::today();
        }
    }

    public function shift(int $days): void
    {
        $this->day = $this->date()->addDays($days)->toDateString();
        $this->historyFor = null;
    }

    public function move(int $id, string $to): void
    {
        $appointment = Appointment::findOrFail($id);
        try {
            app(ReceptionFlow::class)->move($appointment, FlowStatus::from($to), auth()->user());
        } catch (FlowException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        Notification::make()->title(($appointment->pet_name ?: $appointment->client_name).': '.FlowStatus::from($to)->label())->success()->send();
    }

    public function resetFlow(int $id): void
    {
        try {
            app(ReceptionFlow::class)->reset(Appointment::findOrFail($id), auth()->user());
        } catch (FlowException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function toggleHistory(int $id): void
    {
        $this->historyFor = $this->historyFor === $id ? null : $id;
    }

    protected function getViewData(): array
    {
        $flow = app(ReceptionFlow::class);
        $board = $flow->board($this->date());
        $canWrite = (bool) auth()->user()?->can(Permission::MEDICAL_NOTES);

        return [
            'board' => $board,
            'columns' => [FlowStatus::Scheduled, FlowStatus::Waiting, FlowStatus::InRoom, FlowStatus::ToCollect],
            'done' => $board[FlowStatus::Done->value],
            'cancelled' => $board[FlowStatus::Cancelled->value],
            'date' => $this->date(),
            'history' => $this->historyFor ? $flow->history(Appointment::findOrFail($this->historyFor)) : collect(),
            'consultUrl' => fn (Appointment $a) => $a->consultation
                ? ConsultationResource::getUrl($canWrite && ! $a->consultation->isClosed() ? 'edit' : 'view', ['record' => $a->consultation])
                : ($canWrite ? ConsultationResource::getUrl('create', array_filter(['appointment' => $a->id, 'pet' => $a->pet_id])) : null),
            'petUrl' => fn (Appointment $a) => $a->pet_id ? PatientResource::getUrl('view', ['record' => $a->pet_id]) : null,
        ];
    }
}
