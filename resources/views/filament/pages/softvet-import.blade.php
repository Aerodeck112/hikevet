<x-filament-panels::page>
<div class="hv-client">
    @if (! $preflight)
        <section class="hv-card">
            <h3>Cum se mută datele</h3>
            <ol class="hv-list" style="list-style:decimal;padding-left:1.25rem">
                <li>În SoftVet: <strong>Backup baze de date</strong> → Export Proprietari, Export Animale, Export consultații, Export Programări (și Export Doctori).</li>
                <li>Aici: <strong>Încarcă exporturile</strong>. Fișierele stau doar pe server.</li>
                <li>Leagă fiecare medic din SoftVet de medicul de aici.</li>
                <li><strong>Rulează proba</strong>: vezi ce s-ar importa, fără să se scrie nimic.</li>
                <li><strong>Importă</strong>. Se poate repeta oricând cu exporturi mai noi, fără dubluri.</li>
            </ol>
        </section>
    @elseif (isset($preflight['error']))
        <p class="hv-pill hv-pill--bad">Fișierele nu pot fi citite: {{ $preflight['error'] }}</p>
    @else
        <section class="hv-card">
            <h3>Fișiere încărcate</h3>
            <dl class="hv-stats">
                @foreach ($preflight['files'] as $kind => $rows)
                    <div class="hv-stat"><dt>{{ ['proprietari' => 'Proprietari', 'animale' => 'Animale', 'consultatii_full' => 'Consultații', 'programari' => 'Programări', 'servicii' => 'Servicii', 'produse' => 'Produse', 'doctori' => 'Doctori'][$kind] }}</dt>
                        <dd>{{ $rows === null ? 'lipsă' : number_format($rows, 0, ',', '.') }}</dd></div>
                @endforeach
            </dl>
        </section>

        @if ($preflight['doctors'])
            <section class="hv-card">
                <h3>Medicii din SoftVet</h3>
                <p class="hv-muted">Exportul SoftVet are pentru medici doar un cod. Alege pentru fiecare cod medicul corespunzător (după numărul de consultații îl recunoști ușor).</p>
                <div class="hv-scroll"><table class="hv-table">
                    <thead><tr><th>Cod SoftVet</th><th>Nume în export</th><th>Apariții</th><th>Medic</th></tr></thead>
                    <tbody>
                    @foreach ($preflight['doctors'] as $d)
                        <tr>
                            <td><code>{{ \Illuminate\Support\Str::limit($d['code'], 13) }}</code></td>
                            <td>{{ $d['name'] ?? '–' }}</td>
                            <td>{{ number_format($d['count'], 0, ',', '.') }}</td>
                            <td><select wire:model="doctorMap.{{ $d['code'] }}" class="hv-select">
                                <option value="">Nepotrivit (rămâne fără medic)</option>
                                @foreach ($doctors as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <x-filament::button size="sm" wire:click="saveDoctors" style="margin-top:.75rem">Salvează potrivirea</x-filament::button>
            </section>
        @endif
    @endif

    @if ($report)
        <section class="hv-card">
            <h3>{{ $report['dry_run'] ? 'Ultima probă' : 'Ultimul import' }} · {{ \Illuminate\Support\Carbon::parse($report['finished_at'] ?? $report['started_at'])->format('d.m.Y H:i') }}</h3>
            <div class="hv-scroll"><table class="hv-table">
                <tbody>
                @foreach ($report['counts'] as $file => $counts)
                    <tr><th style="text-transform:capitalize">{{ $file }}</th><td>@foreach ($counts as $k => $v)<span class="hv-pill hv-pill--off" style="margin:.1rem">{{ ['create' => 'noi', 'link' => 'legate de conturi existente', 'update' => 'actualizate'][$k] ?? $k }}: {{ number_format($v, 0, ',', '.') }}</span>@endforeach</td></tr>
                @endforeach
                </tbody>
            </table></div>
            @if ($report['warnings'])
                <details style="margin-top:.75rem"><summary><strong>{{ count($report['warnings']) }} observații</strong> (valori invalide lăsate goale, rânduri sărite)</summary>
                    <ul class="hv-list" style="margin-top:.5rem">@foreach ($report['warnings'] as $w)<li>{{ $w }}</li>@endforeach</ul>
                </details>
            @endif
        </section>
    @endif
</div>
</x-filament-panels::page>
