<x-filament-panels::page>
    <div class="hv-cf" wire:poll.10s>
        {{-- Urgente si sarcini nepreluate --}}
        @if ($unclaimed->isNotEmpty())
            <section class="hv-cf-alerts" aria-label="Sarcini nepreluate">
                @foreach ($unclaimed->take(6) as $t)
                    <div @class(['hv-cf-alert', 'hv-cf-alert--'.$t->priority->value])>
                        <b>{{ $t->priority === \App\Enums\Flow\TaskPriority::Urgent ? 'URGENȚĂ NEPRELUATĂ' : 'Nepreluată' }}</b>
                        <span>{{ $t->title }}</span>
                        <small>{{ $t->subjectLabel() }}@if ($t->room) · {{ $t->room->name }}@endif · de {{ \App\Models\ClinicTask::duration((int) ($t->scheduled_at && $t->scheduled_at->gt($t->created_at) ? $t->scheduled_at : $t->created_at)->diffInSeconds(now())) }}</small>
                    </div>
                @endforeach
                @if ($unclaimed->count() > 6)<a class="hv-link" href="{{ \App\Filament\Resources\ClinicTasks\ClinicTaskResource::getUrl() }}">și încă {{ $unclaimed->count() - 6 }}</a>@endif
            </section>
        @endif

        <div class="hv-cf-top">
            <nav class="hv-cf-filters" aria-label="Filtru">
                @foreach (['toate' => 'Toți', 'asteptare' => 'În așteptare', 'clinic' => 'În consult / investigații', 'de_incasat' => 'De încasat'] as $key => $label)
                    <button type="button" wire:click="$set('filter', '{{ $key }}')" @class(['hv-cf-chip', 'is-on' => $filter === $key])>
                        {{ $label }} <span>{{ $key === 'toate' ? array_sum([$counts['asteptare'], $counts['clinic'], $counts['de_incasat']]) : $counts[$key] }}</span>
                    </button>
                @endforeach
            </nav>
            <p class="hv-muted">Se actualizează singur la 10 secunde.</p>
        </div>

        <div class="hv-cf-layout">
            <div class="hv-cf-main">
                {{-- Vizitele active --}}
                <section class="hv-card">
                    <h3>Pacienți în clinică</h3>
                    @forelse ($visits as $v)
                        @php $stage = $v->stage(); $active = $v->tasks->filter(fn ($t) => $t->status->isActive()); @endphp
                        <article @class(['hv-cf-visit', 'hv-cf-visit--urgent' => $v->priority === \App\Enums\Flow\TaskPriority::Urgent])>
                            <div class="hv-cf-visit-head">
                                <span class="hv-cf-stage hv-cf-stage--{{ $stage }}">{{ \App\Models\Visit::stageLabel($stage) }}</span>
                                <span class="hv-cf-time" title="Timp în etapa curentă">{{ $v->minutesInStage() }} min</span>
                                @if ($v->walk_in)<span class="hv-cf-tag">neprogramat</span>@endif
                                @if ($v->priority !== \App\Enums\Flow\TaskPriority::Normal)<span class="hv-cf-tag hv-cf-tag--{{ $v->priority->value }}">{{ $v->priority->label() }}</span>@endif
                            </div>
                            <p class="hv-cf-pet">
                                @if ($v->pet_id)<a class="hv-link" href="{{ \App\Filament\Resources\Patients\PatientResource::getUrl('view', ['record' => $v->pet_id]) }}">{{ $v->petLabel() }}</a>@else{{ $v->petLabel() }}@endif
                                <span class="hv-muted">· {{ $v->client?->name ?? $v->client_name ?? 'proprietar nespecificat' }}</span>
                            </p>
                            <p class="hv-cf-meta">
                                {{ $v->room?->name ?? 'fără încăpere' }} · {{ $v->doctor?->name ?? 'medic nealocat' }} · sosit la {{ $v->arrived_at?->format('H:i') }}
                                @if ($v->reason) · {{ \Illuminate\Support\Str::limit($v->reason, 80) }}@endif
                            </p>
                            @if ($active->isNotEmpty())
                                <ul class="hv-cf-tasks">
                                    @foreach ($active as $t)
                                        <li @class(['is-late' => $t->overdueStage()])><span class="hv-cf-dot hv-cf-dot--{{ $t->priority->value }}"></span>{{ $t->title }} <small>{{ mb_strtolower($t->status->label()) }}{{ $t->assignee ? ' · '.$t->assignee->name : '' }}</small></li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($v->finance_note && $stage === 'de_incasat')<p class="hv-cf-meta">{{ $v->finance_note }}</p>@endif
                            <div class="hv-cf-actions">
                                @if ($canVisits && $stage === 'asteptare')
                                    {{ ($this->callVisitAction)(['visit' => $v->id]) }}
                                @endif
                                @if ($canVisits && in_array($stage, ['consultatie', 'investigatii', 'validare', 'internat'], true))
                                    @if ($v->status === \App\Enums\Flow\VisitStatus::Consultation)
                                        <x-filament::button size="sm" color="gray" wire:click="toInvestigations({{ $v->id }})">Investigații</x-filament::button>
                                    @elseif ($v->status === \App\Enums\Flow\VisitStatus::Investigations)
                                        <x-filament::button size="sm" color="gray" wire:click="backToConsult({{ $v->id }})">Înapoi la consult</x-filament::button>
                                    @endif
                                    {{ ($this->moveVisitAction)(['visit' => $v->id]) }}
                                @endif
                                @if ($canTasks && $stage !== 'de_incasat'){{ ($this->taskAction)(['visit' => $v->id]) }}@endif
                                @if ($canClinical && in_array($stage, ['consultatie', 'investigatii', 'validare', 'internat'], true)){{ ($this->closeClinicalAction)(['visit' => $v->id]) }}@endif
                                @if ($canVisits && ($stage === 'de_incasat' || $stage === 'asteptare')){{ ($this->closeVisitAction)(['visit' => $v->id]) }}@endif
                                @if ($v->appointment?->consultation)
                                    <x-filament::button size="sm" color="gray" tag="a" href="{{ \App\Filament\Resources\Consultations\ConsultationResource::getUrl('view', ['record' => $v->appointment->consultation]) }}">Fișa consultației</x-filament::button>
                                @endif
                                <x-filament::button size="sm" color="gray" outlined wire:click="toggleHistory({{ $v->id }})">Istoric</x-filament::button>
                            </div>
                            @if ($historyFor === $v->id)
                                <ol class="hv-cf-history">
                                    @foreach ($history as $e)
                                        <li><time>{{ $e->created_at->format('H:i:s') }}</time> <b>{{ $e->label() }}</b>@if ($e->from_value || $e->to_value) {{ $e->from_value ?? '–' }} → {{ $e->to_value ?? '–' }}@endif @if ($e->user_name) · {{ $e->user_name }}@endif @if ($e->note)<div class="hv-muted">{{ $e->note }}</div>@endif</li>
                                    @endforeach
                                </ol>
                            @endif
                        </article>
                    @empty
                        <p class="hv-muted">Niciun pacient în această listă. Confirmați sosirea din programările de azi sau adăugați un pacient neprogramat.</p>
                    @endforelse
                </section>
            </div>

            <aside class="hv-cf-side">
                {{-- Programarile de azi care nu au sosit --}}
                <section class="hv-card">
                    <h3>Programări azi, încă nesosite</h3>
                    @forelse ($notArrived as $a)
                        <div class="hv-cf-appt">
                            <b>{{ $a->starts_at->format('H:i') }}</b>
                            <span>{{ $a->pet_name ?: 'Pacient' }} <small class="hv-muted">· {{ $a->client_name }}@if ($a->doctor) · {{ $a->doctor->name }}@endif</small></span>
                            @if ($canVisits)<x-filament::button size="xs" wire:click="arrive({{ $a->id }})">A sosit</x-filament::button>@endif
                        </div>
                    @empty
                        <p class="hv-muted">Toate programările de azi au sosit sau au fost închise.</p>
                    @endforelse
                </section>

                {{-- Incaperile --}}
                <section class="hv-card">
                    <h3>Încăperi</h3>
                    @if ($rooms->isEmpty())
                        <p class="hv-muted">Nu există încăperi. <a class="hv-link" href="{{ \App\Filament\Resources\Rooms\RoomResource::getUrl() }}">Adăugați cabinetele</a>.</p>
                    @endif
                    <div class="hv-cf-rooms">
                        @foreach ($rooms as $r)
                            <div class="hv-cf-room hv-cf-room--{{ $r->status->value }}">
                                <b>{{ $r->name }}</b>
                                <small>{{ $r->status->label() }}@if ($r->currentVisits->isNotEmpty()) · {{ $r->currentVisits->map->petLabel()->implode(', ') }}@endif</small>
                                @if ($canVisits)
                                    <div class="hv-cf-room-actions">
                                        @if ($r->status !== \App\Enums\Flow\RoomStatus::Free)<button type="button" wire:click="roomStatus({{ $r->id }}, 'disponibil')">disponibil</button>@endif
                                        @if ($r->status === \App\Enums\Flow\RoomStatus::Free)<button type="button" wire:click="roomStatus({{ $r->id }}, 'rezervat')">rezervă</button>@endif
                                        @if ($r->status !== \App\Enums\Flow\RoomStatus::Unavailable)<button type="button" wire:click="roomStatus({{ $r->id }}, 'indisponibil')">indisponibil</button>@endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            </aside>
        </div>
    </div>
</x-filament-panels::page>
