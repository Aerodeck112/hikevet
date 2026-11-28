<x-filament-panels::page>
    @php
        $busy = in_array($state['status'], ['queued', 'running'], true);
        $done = fn (string $k) => match ($k) { 'link' => (bool) $linked, 'download' => $state['downloaded'] || $state['imported'], 'dryrun' => $state['dry_run_ok'] || $state['imported'], 'import' => $state['imported'], default => false };
    @endphp
    <div class="hv-client" @if ($busy) wire:poll.5s @endif>
        <section class="hv-card">
            <h3>Mutarea datelor de pe site-ul vechi, fără terminal</h3>
            @if (! $cronOk)
                <p class="hv-pill hv-pill--bad" style="padding:.45rem .9rem;margin-bottom:.75rem">Cron-ul nu pare să ruleze, iar pașii de mai jos pornesc doar din cron. <a class="hv-link" href="{{ \App\Filament\Pages\CronHealth::getUrl() }}">Vezi comanda exactă în Sistem → Cron</a>.</p>
            @endif
            @if (! $sqliteOk)
                <p class="hv-pill hv-pill--bad" style="padding:.45rem .9rem;margin-bottom:.75rem">Serverul nu are extensia PHP pdo_sqlite, necesară copiei de lucru. Activeaz-o din cPanel → Select PHP Version → Extensions.</p>
            @endif
            <ol class="hv-steps">
                <li @class(['is-done' => $done('link')])><strong>Modulul pe site-ul vechi.</strong> Descarcă <a class="hv-link" href="{{ $pluginUrl }}">hikevet-export.zip</a>, apoi în WordPress: <em>Module → Adaugă modul → Încarcă</em>, activează-l și deschide <em>Instrumente → Mutare HiKeVet</em>.</li>
                <li @class(['is-done' => $done('link')])><strong>Leagă site-ul vechi</strong> (butonul de sus): lipește adresa și cheia afișate de modul.@if ($linked) <span class="hv-pill hv-pill--ok">legat: {{ $linked }}</span>@endif</li>
                <li @class(['is-done' => $done('download')])><strong>Descarcă datele.</strong> Tabelele și fișierele (contracte PDF, fotografii, acte) ajung într-o copie separată pe server.</li>
                <li @class(['is-done' => $done('dryrun')])><strong>Rulează proba.</strong> Nu scrie nimic; arată în „Loturi de import” ce s-ar crea și eventualele erori.</li>
                <li @class(['is-done' => $done('import')])><strong>Importă.</strong> Backup automat, apoi importul real.</li>
                <li><strong>Șterge copia</strong> și dezactivează modulul din WordPress.</li>
            </ol>

            <p style="margin-top:.9rem">
                @switch($state['status'])
                    @case('queued')<span class="hv-pill hv-pill--warn">În așteptare: {{ \App\Services\Import\WordPressMigration::STEPS[$state['request']] ?? '' }} pornește în cel mult un minut</span>@break
                    @case('running')<span class="hv-pill hv-pill--warn">Rulează: {{ \App\Services\Import\WordPressMigration::STEPS[$state['step']] ?? '' }}…</span>@break
                    @case('failed')<span class="hv-pill hv-pill--bad">Ultimul pas s-a oprit (vezi jurnalul)</span>@break
                    @case('done')<span class="hv-pill hv-pill--ok">Ultimul pas: {{ \App\Services\Import\WordPressMigration::STEPS[$state['step']] ?? '' }}, gata</span>@break
                @endswitch
                @if (! empty($state['progress']))
                    <span class="hv-muted">@foreach ($state['progress'] as $k => $v){{ ['tables' => 'tabele', 'rows' => 'rânduri', 'files' => 'fișiere', 'mb' => 'MB', 'missing_files' => 'fișiere inexistente', 'current' => 'acum'][$k] ?? $k }}: {{ $v }}@if (! $loop->last), @endif @endforeach</span>
                @endif
            </p>

            @if ($summary)
                <dl class="hv-stats" style="margin-top:1rem">
                    @foreach ($summary as $label => $value)<div class="hv-stat"><dt>{{ $label }}</dt><dd style="font-size:1.2rem">{{ $value ?? '–' }}</dd></div>@endforeach
                </dl>
            @endif

            @if ($state['log'])
                <details style="margin-top:1rem" @if ($busy || $state['status'] === 'failed') open @endif><summary><strong>Jurnal</strong></summary>
                    <ul class="hv-list" style="margin-top:.5rem;font-size:.85rem">@foreach (array_reverse($state['log']) as $line)<li>{{ $line }}</li>@endforeach</ul>
                </details>
            @endif
        </section>

        <section class="hv-card">
            <h3>Copia de lucru</h3>
            @if (! $connected)
                <p class="hv-muted">Încă nu există o copie a datelor WordPress. Ea apare după pasul „Descarcă datele”.</p>
            @else
                <p><span class="hv-pill hv-pill--ok">Sursă conectată</span> Prefix tabele: <code>{{ $preflight['prefix'] ?? '?' }}</code></p>
                @isset($preflight['tables'])
                    <table class="hv-table" style="margin-top:.75rem">
                        <thead><tr><th>Tabel</th><th>Rânduri</th><th>Coloane lipsă față de cod</th><th>Coloane în plus</th></tr></thead>
                        @foreach ($preflight['tables'] as $table => $info)
                            <tr><td>{{ $table }}</td><td>{{ $info['present'] ? $info['rows'] : 'lipsește' }}</td><td>{{ implode(', ', $info['missing_columns'] ?? []) ?: '–' }}</td><td>{{ implode(', ', $info['extra_columns'] ?? []) ?: '–' }}</td></tr>
                        @endforeach
                    </table>
                @endisset
            @endif
        </section>

        <div class="hv-grid-2">
            <section class="hv-card">
                <h3>Surse de date așteptate</h3>
                <table class="hv-table">@foreach ($expected as $label => $value)<tr><th style="white-space:normal;width:30%">{{ $label }}</th><td>{{ $value }}</td></tr>@endforeach</table>
            </section>
            <section class="hv-card">
                <h3>Ce este deja în platformă</h3>
                <table class="hv-table">@foreach ($archive as $label => $value)<tr><td>{{ $label }}</td><td style="text-align:right;font-weight:700">{{ $value }}</td></tr>@endforeach</table>
            </section>
        </div>

        <section class="hv-card">
            <h3>Loturi de import</h3>
            <div class="hv-scroll"><table class="hv-table">
                <thead><tr><th>Lot</th><th>Tip</th><th>Mod</th><th>Stare</th><th>Totaluri</th><th>Erori</th><th>Lipsuri</th><th>Checksum sursă</th><th>Rulat la</th></tr></thead>
                <tbody>
                @forelse ($batches as $batch)
                    <tr>
                        <td>#{{ $batch->id }}</td><td>{{ $batch->kind }}</td>
                        <td><span class="hv-pill {{ $batch->dry_run ? 'hv-pill--off' : 'hv-pill--ok' }}">{{ $batch->dry_run ? 'probă' : 'import real' }}</span></td>
                        <td>{{ $batch->status }}</td>
                        <td style="font-size:.8rem">@foreach (collect($batch->counts ?? [])->filter(fn ($v) => ! is_array($v)) as $k => $v){{ $k }}: <strong>{{ $v }}</strong>@if (! $loop->last), @endif @endforeach</td>
                        <td>{{ count($batch->errors ?? []) }}</td><td>{{ count($batch->missing ?? []) }}</td>
                        <td style="font-size:.75rem">{{ $batch->source_sha256 ? substr($batch->source_sha256, 0, 16).'…' : '–' }}</td>
                        <td>{{ $batch->started_at?->format('d.m.Y H:i') }}</td>
                    </tr>
                    @foreach (array_slice($batch->errors ?? [], 0, 5) as $error)
                        <tr><td></td><td colspan="8" style="color:#b91c1c;font-size:.82rem">{{ json_encode($error, JSON_UNESCAPED_UNICODE) }}</td></tr>
                    @endforeach
                @empty
                    <tr><td colspan="9" class="hv-muted">Nu a fost rulat niciun import.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
    </div>
</x-filament-panels::page>
