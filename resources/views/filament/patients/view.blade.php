<x-filament-panels::page>
@php
    $alerts = array_filter([
        $pet->is_deceased ? ['off', 'Decedat'.($pet->deceased_at ? ' la '.$pet->deceased_at->format('d.m.Y') : '').($pet->euthanized ? ' (eutanasiat)' : '')] : null,
        $pet->aggressive ? ['bad', 'Atenție: agresiv la manipulare'] : null,
        $pet->allergies ? ['bad', 'Alergii: '.$pet->allergies] : null,
        $pet->chronic_conditions ? ['warn', 'Boli cronice: '.$pet->chronic_conditions] : null,
        $pet->special_diet ? ['warn', 'Dietă specială'] : null,
    ]);
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
@endphp
<div class="hv-client hv-pet">
    @if ($alerts)
        <div class="hv-pet-alerts">@foreach ($alerts as [$kind, $text])<span class="hv-pill hv-pill--{{ $kind }}">{{ $text }}</span>@endforeach</div>
    @endif

    <div class="hv-grid-2">
        <section class="hv-card">
            <h3>Pacient</h3>
            <dl class="hv-facts">
                <div><dt>Specie, rasă</dt><dd>{{ $pet->speciesLabel() }}{{ $pet->breed ? ', '.$pet->breed : '' }}</dd></div>
                <div><dt>Sex</dt><dd>{{ ['male' => 'Mascul', 'female' => 'Femelă'][$pet->sex] ?? '–' }}{{ $pet->sterilized === 'da' ? ', sterilizat'.($pet->sterilized_at ? ' ('.$pet->sterilized_at->format('d.m.Y').')' : '') : '' }}</dd></div>
                <div><dt>Data nașterii</dt><dd>{{ $pet->date_of_birth?->format('d.m.Y') ?? '–' }}@if ($pet->ageLabel()) <span class="hv-muted">· {{ $pet->ageLabel() }}</span>@endif</dd></div>
                <div><dt>Greutate</dt><dd>{{ $pet->weight_kg ? $kg($pet->weight_kg).' kg' : '–' }}</dd></div>
                <div><dt>Culoare</dt><dd>{{ $pet->color ?: '–' }}</dd></div>
                <div><dt>Grupă sanguină</dt><dd>{{ $pet->blood_type ?: 'Necunoscută' }}</dd></div>
                <div><dt>Microcip</dt><dd>{{ $pet->microchip ?: '–' }}</dd></div>
                <div><dt>Carnet / pașaport</dt><dd>{{ $pet->carnet_number ?: '–' }} / {{ $pet->passport_number ?: '–' }}</dd></div>
                <div><dt>Vaccinare anuală</dt><dd>{{ $pet->annual_vaccination ? 'Da'.($pet->vaccination_month ? ', în '.mb_strtolower($months[$pet->vaccination_month]) : '') : 'Nu' }}</dd></div>
                <div><dt>Antirabic</dt><dd>{{ $pet->rabies_vaccinated ? 'Da' : 'Nu' }}</dd></div>
            </dl>
            @if ($pet->internal_notes)<p class="hv-note"><strong>Observații interne:</strong> {{ $pet->internal_notes }}</p>@endif
        </section>

        <section class="hv-card">
            <h3>Proprietar</h3>
            @if ($owner)
                <p><a class="hv-link" href="{{ \App\Filament\Resources\Clients\ClientResource::getUrl('view', ['record' => $owner]) }}"><strong>{{ $owner->name }}</strong></a>@if ($owner->company_name) · {{ $owner->company_name }}@endif</p>
                <p>@if ($owner->phone)<a class="hv-link" href="tel:{{ preg_replace('/[^0-9+]/', '', $owner->phone) }}">{{ $owner->phone }}</a>@endif @if ($owner->email) · {{ $owner->email }}@endif</p>
                <p class="hv-muted">{{ collect([$owner->address, $owner->city])->filter()->implode(', ') ?: 'Adresă necompletată' }}</p>
                @if ($siblings->isNotEmpty())
                    <p style="margin-top:.75rem" class="hv-muted">Alte animale:
                        @foreach ($siblings as $s)<a class="hv-link" href="{{ \App\Filament\Resources\Patients\PatientResource::getUrl('view', ['record' => $s]) }}">{{ $s->name }}</a>@if (! $loop->last), @endif @endforeach
                    </p>
                @endif
            @endif

            @if ($upcoming->isNotEmpty())
                <h3 style="margin-top:1.25rem">Programări viitoare</h3>
                <ul class="hv-list">
                    @foreach ($upcoming as $a)<li><strong>{{ $a->starts_at->format('d.m.Y H:i') }}</strong> · {{ $a->doctor?->name ?? 'Oricare medic' }}@if ($a->notes) · <span class="hv-muted">{{ \Illuminate\Support\Str::limit($a->notes, 70) }}</span>@endif</li>@endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="hv-grid-2">
        <section class="hv-card">
            <h3>Scorul condiției corporale</h3>
            @if ($bcs)
                <div class="hv-bcs" role="img" aria-label="Scor {{ $bcs }} din 9">
                    @for ($i = 1; $i <= 9; $i++)<span @class(['on' => round((float) $bcs) == $i, 'mid' => $i === 5])>{{ $i }}</span>@endfor
                </div>
                <p class="hv-muted" style="margin-top:.4rem">{{ str_replace('.', ',', (string) (float) $bcs) }} / 9 · {{ match (true) { round((float) $bcs) < 4 => 'sub greutatea ideală', round((float) $bcs) <= 5 => 'ideal', round((float) $bcs) <= 7 => 'supraponderal', default => 'obezitate' } }} (ultima măsurare)</p>
            @else
                <p class="hv-muted">Nu a fost notat încă.</p>
            @endif
        </section>
        <section class="hv-card">
            <h3>Istoric greutate</h3>
            @if (count($weights) >= 2)
                @php
                    $vals = array_column($weights, 'kg'); $min = min($vals); $max = max($vals); $span = max(0.1, $max - $min); $n = count($weights);
                    $pts = collect($weights)->values()->map(fn ($w, $i) => round(10 + $i * (480 / max(1, $n - 1)), 1).','.round(90 - (($w['kg'] - $min) / $span) * 70, 1))->implode(' ');
                @endphp
                <svg viewBox="0 0 500 110" class="hv-spark" role="img" aria-label="Greutatea între {{ $weights[0]['date'] }} și {{ end($weights)['date'] }}">
                    <polyline points="{{ $pts }}" fill="none" stroke="#21b073" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>
                    @foreach (explode(' ', $pts) as $p)@php([$x, $y] = explode(',', $p))<circle cx="{{ $x }}" cy="{{ $y }}" r="3.5" fill="#0e7a50"/>@endforeach
                </svg>
                <p class="hv-muted" style="display:flex;justify-content:space-between"><span>{{ $weights[0]['date'] }}: {{ $kg($weights[0]['kg']) }} kg</span><span>{{ end($weights)['date'] }}: <strong>{{ $kg(end($weights)['kg']) }} kg</strong></span></p>
            @elseif (count($weights) === 1)
                <p>{{ $weights[0]['date'] }}: <strong>{{ $kg($weights[0]['kg']) }} kg</strong></p>
            @else
                <p class="hv-muted">Nicio greutate notată în consultații.</p>
            @endif
        </section>
    </div>

    <section class="hv-card">
        <h3>Consultații ({{ $consultations->count() }})</h3>
        @forelse ($consultations as $c)
            <details class="hv-visit" @if ($loop->first) open @endif>
                <summary>
                    <span class="hv-visit-date">{{ $c->occurred_at->format('d.m.Y H:i') }}</span>
                    <span class="hv-visit-doc">{{ $c->doctorLabel() }}</span>
                    <span class="hv-visit-sum">{{ $c->summary() }}</span>
                    @if (! $c->isClosed())<span class="hv-pill hv-pill--warn">Deschisă</span>@endif
                    @if ($c->attachments_count)<span class="hv-pill hv-pill--off">{{ $c->attachments_count }} doc.</span>@endif
                </summary>
                <div class="hv-visit-body">
                    @php($v = collect(\App\Models\Consultation::VITALS)->filter(fn ($x, $k) => filled($c->{$k}) && (float) $c->{$k} !== 0.0 || (filled($c->{$k}) && ! is_numeric($c->{$k}))))
                    @if ($v->isNotEmpty())
                        <p class="hv-vitals">@foreach ($v as $k => [$label, $unit])<span>{{ $label }}: <strong>{{ is_numeric($c->{$k}) ? $kg($c->{$k}) : $c->{$k} }}</strong>{{ $unit ? ' '.$unit : '' }}</span>@endforeach</p>
                    @endif
                    @foreach (\App\Models\Consultation::SECTIONS as $k => $label)
                        @if (filled($c->{$k}))<div class="hv-visit-sec"><strong>{{ $label }}</strong><p>{{ $c->{$k} }}</p></div>@endif
                    @endforeach
                    <p class="hv-visit-actions">
                        <a class="hv-link" href="{{ \App\Filament\Resources\Consultations\ConsultationResource::getUrl($canWrite && ! $c->isClosed() ? 'edit' : 'view', ['record' => $c]) }}">{{ $canWrite && ! $c->isClosed() ? 'Continuă consultația' : 'Deschide' }}</a>
                        · <a class="hv-link" href="{{ route('admin.medical.print', $c) }}" target="_blank" rel="noopener">Tipărește</a>
                    </p>
                </div>
            </details>
        @empty
            <p class="hv-muted">Nicio consultație încă.</p>
        @endforelse
    </section>

    <section class="hv-card">
        <h3>Documente ({{ $attachments->count() }})</h3>
        @forelse ($attachments as $file)
            <p class="hv-file">
                <a class="hv-link" href="{{ route('admin.medical.attachment', $file) }}" target="_blank" rel="noopener">{{ $file->title ?: $file->original_name }}</a>
                <span class="hv-muted">· {{ \App\Models\ConsultationAttachment::KINDS[$file->kind] ?? $file->kind }} · {{ $file->created_at->format('d.m.Y') }}{{ $file->consultation ? ' · consultația din '.$file->consultation->occurred_at->format('d.m.Y') : '' }}</span>
            </p>
        @empty
            <p class="hv-muted">Niciun document. Analizele, radiografiile și pozele se adaugă cu „Încarcă document”.</p>
        @endforelse
    </section>
</div>
</x-filament-panels::page>
