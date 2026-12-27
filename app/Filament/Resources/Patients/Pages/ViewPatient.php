<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Consultations\ConsultationResource;
use App\Filament\Resources\Patients\PatientResource;
use App\Models\ConsultationAttachment;
use App\Support\Audit;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Storage;

/** Fisa pacientului: proprietar, date, atentionari, greutate, consultatii, documente, programari. */
class ViewPatient extends ViewRecord
{
    protected static string $resource = PatientResource::class;

    protected string $view = 'filament.patients.view';

    public function getTitle(): string|Htmlable
    {
        return $this->record->name.' '.$this->record->fileNumber();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('consultation')->label('Consultație nouă')->icon('heroicon-o-plus')->color('success')
                ->visible(fn () => auth()->user()?->can(Permission::MEDICAL_NOTES))
                ->url(fn () => ConsultationResource::getUrl('create', ['pet' => $this->record->id])),
            Action::make('upload')->label('Încarcă document')->icon('heroicon-o-paper-clip')->color('gray')
                ->visible(fn () => auth()->user()?->can(Permission::CLIENTS_MANAGE))
                ->schema([
                    FileUpload::make('files')->label('Fișiere (analize, radiografii, ecografii, poze)')->multiple()->required()
                        ->disk('private')->directory('fise/'.$this->record->id)->storeFileNamesIn('file_names')->maxSize(20480)
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/heic']),
                    Select::make('kind')->label('Tip')->options(ConsultationAttachment::KINDS)->default('analiza')->required(),
                    Select::make('consultation_id')->label('La consultația')->placeholder('Fără legătură cu o consultație')
                        ->options(fn () => $this->record->consultations()->limit(30)->get()->mapWithKeys(fn ($c) => [$c->id => $c->occurred_at->format('d.m.Y').' · '.$c->summary(50)])),
                    TextInput::make('title')->label('Titlu (opțional)')->maxLength(190),
                ])
                ->action(function (array $data) {
                    foreach ((array) $data['files'] as $path) {
                        $this->record->attachments()->create([
                            'consultation_id' => $data['consultation_id'] ?? null, 'kind' => $data['kind'], 'title' => $data['title'] ?? null,
                            // nume aleator pe disc (doua fisiere cu acelasi nume nu se mai suprascriu), numele original pastrat separat
                            'path' => $path, 'original_name' => (string) (((array) ($data['file_names'] ?? []))[$path] ?? basename($path)), 'mime' => Storage::disk('private')->mimeType($path),
                            'size' => Storage::disk('private')->size($path), 'uploaded_by' => auth()->id(),
                        ]);
                    }
                    Audit::log('medical.attachment_added', $this->record, count((array) $data['files']).' document(e) adăugate în fișă', null, null, $this->record->user_id);
                    Notification::make()->title('Documentele au fost adăugate în fișă')->success()->send();
                }),
            EditAction::make()->label('Modifică datele')->color('gray'),
            Action::make('owner')->label('Fișa proprietarului')->icon('heroicon-o-user')->color('gray')
                ->url(fn () => ClientResource::getUrl('view', ['record' => $this->record->user_id])),
        ];
    }

    protected function getViewData(): array
    {
        $pet = $this->record->load('owner');

        return [
            'pet' => $pet,
            'owner' => $pet->owner,
            'siblings' => $pet->owner?->pets()->whereKeyNot($pet->id)->get() ?? collect(),
            'consultations' => $pet->consultations()->with('doctor')->withCount('attachments')->get(),
            'attachments' => $pet->attachments()->get(),
            'weights' => $pet->weightHistory(),
            'bcs' => $pet->consultations()->whereNotNull('body_condition')->value('body_condition'),
            'upcoming' => $pet->appointments()->where('starts_at', '>=', now()->startOfDay())->whereIn('status', ['requested', 'confirmed'])->orderBy('starts_at')->with('doctor')->get(),
            'canWrite' => (bool) auth()->user()?->can(Permission::MEDICAL_NOTES),
            'months' => PatientResource::months(),
        ];
    }
}
