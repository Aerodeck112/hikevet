<x-filament-panels::page>
@php
    $at = $info['at'] ?? null;
    $ago = $at ? \Illuminate\Support\Carbon::parse($at)->diffForHumans() : null;
@endphp
<div class="hv-client" wire:poll.30s>
    <section @class(['hv-card', 'hv-cron-hero', 'is-'.$status])>
        <div class="hv-cron-light" aria-hidden="true"></div>
        <div>
            <h3>
                @switch($status)
                    @case('ok') Cron-ul merge @break
                    @case('late') Cron-ul a rulat ultima dată {{ $ago }} @break
                    @case('stopped') Cron-ul s-a oprit (ultima rulare {{ $ago }}) @break
                    @default Cron-ul nu a rulat niciodată
                @endswitch
            </h3>
            <p class="hv-muted">
                @if ($status === 'ok')
                    Ultima rulare {{ $ago }}.@if ($coverage !== null) În ultima oră a rulat în {{ $coverage }} din 60 de minute{{ $coverage < 55 ? ' (la început e normal să fie mai puțin; după o oră ar trebui să fie aproape 60)' : '' }}.@endif
                @elseif ($status === 'never')
                    Fără cron nu pleacă emailurile din coadă, nu se face backupul zilnic, nu se verifică abonamentele și nu rulează mutarea datelor. Pune comanda de mai jos în cPanel.
                @else
                    Emailurile, backupul și verificările așteaptă. Verifică sarcina din cPanel → Cron Jobs și fișierul cron.log de mai jos.
                @endif
            </p>
            @if (! empty($info['php_version']))
                <p style="margin-top:.4rem">PHP folosit de cron: <strong>{{ $info['php_version'] }}</strong> <code>{{ $info['php_binary'] }}</code>@if ($phpMismatch) <span class="hv-pill hv-pill--bad">diferit de site ({{ $sitePhp }})</span>@else <span class="hv-pill hv-pill--ok">la fel ca site-ul</span>@endif</p>
            @endif
            @if ($pathMismatch)<p class="hv-pill hv-pill--bad" style="margin-top:.4rem">Cron-ul rulează în alt folder ({{ $info['base_path'] }}) decât site-ul ({{ $basePath }}).</p>@endif
        </div>
    </section>

    <section class="hv-card">
        <h3>Comanda pentru cPanel</h3>
        <p class="hv-muted">cPanel → <strong>Cron Jobs</strong> → Common Settings: <strong>Once Per Minute (* * * * *)</strong> → la Command lipești rândul de mai jos → Add New Cron Job. Dacă există deja o sarcină cu <code>schedule:run</code>, apasă Edit pe ea și înlocuiește comanda; nu pune două.</p>
        @foreach ([['Recomandată', $command, 'fără jurnal'], ['Cu jurnal, pentru depanare', $commandLog, 'scrie în storage/logs/cron.log; după ce merge, treci înapoi la cea recomandată']] as [$label, $cmd, $hint])
            <div class="hv-cmd" x-data="{ copied: false }">
                <p class="hv-cmd-label"><strong>{{ $label }}</strong> <span class="hv-muted">· {{ $hint }}</span></p>
                <div class="hv-cmd-row">
                    <code>{{ $cmd }}</code>
                    <button type="button" class="hv-flow-btn hv-flow-btn--main" x-on:click="navigator.clipboard.writeText(@js($cmd)); copied = true; setTimeout(() => copied = false, 2000)" x-text="copied ? 'Copiat' : 'Copiază'">Copiază</button>
                </div>
            </div>
        @endforeach
        @if (count($candidates) > 1)
            <details style="margin-top:.75rem"><summary>Alte variante de PHP găsite pe server (dacă cea recomandată nu merge)</summary>
                <ul class="hv-list" style="margin-top:.5rem">
                    @foreach ($candidates as $c)<li><code>{{ $c['path'] }}</code> @if ($c['version']) <span class="hv-pill {{ $c['matches'] ? 'hv-pill--ok' : 'hv-pill--off' }}">PHP {{ $c['version'] }}</span>@endif</li>@endforeach
                </ul>
            </details>
        @endif
    </section>

    <section class="hv-card">
        <h3>Sarcini programate</h3>
        @if (! $tasks)
            <p class="hv-muted">Lista apare după prima rulare a cron-ului.</p>
        @else
            <div class="hv-scroll"><table class="hv-table">
                <thead><tr><th>Sarcina</th><th>Când</th><th>Ultima rulare</th><th>Durată</th><th>Rezultat</th><th>Erori (7 zile)</th><th>Următoarea</th></tr></thead>
                <tbody>
                @foreach ($tasks as $t)
                    <tr>
                        <td>{{ $t['name'] }}</td>
                        <td>{{ \App\Services\Cron\CronMonitor::frequency($t['expression']) }}</td>
                        <td>{{ $t['last']?->started_at?->format('d.m H:i') ?? '–' }}</td>
                        <td>{{ $t['last']?->duration_ms !== null ? ($t['last']->duration_ms < 1000 ? $t['last']->duration_ms.' ms' : round($t['last']->duration_ms / 1000, 1).' s') : '–' }}</td>
                        <td>@if (! $t['last'])–@elseif ($t['last']->ok === null)<span class="hv-pill hv-pill--warn">rulează</span>@elseif ($t['last']->ok)<span class="hv-pill hv-pill--ok">reușit</span>@else<span class="hv-pill hv-pill--bad">eroare</span>@endif</td>
                        <td>{{ $t['failures'] ?: '–' }}</td>
                        <td>{{ $t['next'] ? \Illuminate\Support\Carbon::parse($t['next'])->format('d.m H:i') : '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    @if ($failures->isNotEmpty())
        <section class="hv-card">
            <h3>Ultimele erori</h3>
            <ul class="hv-list">@foreach ($failures as $f)<li><strong>{{ $f->started_at->format('d.m.Y H:i') }}</strong> · {{ $f->task }}@if ($f->exit_code !== null) · cod {{ $f->exit_code }}@endif @if ($f->error)<br><span class="hv-muted">{{ $f->error }}</span>@endif</li>@endforeach</ul>
        </section>
    @endif

    <section class="hv-card">
        <h3>Fișierul cron.log</h3>
        @if ($log)
            <pre class="hv-log">@foreach ($log as $line){{ $line }}
@endforeach</pre>
        @else
            <p class="hv-muted">Nu există. Apare doar dacă folosești varianta „cu jurnal” a comenzii; acolo se văd erorile de pornire (folder greșit, versiune PHP greșită), care nu ajung în tabelul de mai sus.</p>
        @endif
    </section>
</div>
</x-filament-panels::page>
