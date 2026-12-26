<x-filament-panels::page>
    <div class="hv-cf" wire:poll.15s>
        <section class="hv-card">
            <h3>Telefoane noi cu aplicația HiKeVet Flux (Android)</h3>
            <dl class="hv-cf-status">
                <div><dt>Aplicația</dt><dd>@if ($apk)versiunea {{ $apk['version_name'] ?? $apk['version_code'] }}@else<span class="hv-pill hv-pill--warn">lipsește din această versiune</span>@endif</dd></div>
                <div><dt>Notificări push</dt><dd>@if ($firebase)<span class="hv-pill hv-pill--ok">pornite</span> <small class="hv-muted">proiect {{ $firebase['project_id'] ?? '' }}</small>@elseif ($firebasePartial)<span class="hv-pill hv-pill--warn">lipsește un fișier</span>@else<span class="hv-pill">oprite</span> <small class="hv-muted">alertele merg doar cât aplicația e deschisă</small>@endif</dd></div>
                <div><dt>Cod de mentenanță</dt><dd>@if ($maintenanceSet)<span class="hv-pill hv-pill--ok">setat</span>@else<span class="hv-pill hv-pill--warn">nesetat</span>@endif</dd></div>
            </dl>
            <ol class="hv-steps">
                <li>Resetați telefonul la setările din fabrică (sau porniți unul nou).</li>
                <li>Apăsați „Cod QR pentru telefon nou”. Pe ecranul de bun venit al telefonului atingeți de 6 ori același loc și scanați codul.</li>
                <li>Telefonul descarcă aplicația, intră în modul kiosk și ajunge singur la lista cu PIN-uri. Nu mai trebuie scris niciun cod.</li>
            </ol>
            <div class="hv-cf-pair">
                {{ $this->provisionAction }} {{ $this->firebaseAction }} {{ $this->maintenanceAction }}
            </div>
            @if ($provisionQr)
                <div class="hv-cf-qr">
                    <img src="{{ $provisionQr }}" alt="Cod QR de configurare pentru {{ $provisionName ?? 'telefon nou' }}" width="300" height="300">
                    <div>
                        <p><b>{{ $provisionName ?? 'Telefon nou' }}</b></p>
                        <p class="hv-muted">Valabil până la {{ $provisionUntil }}, pentru un singur telefon. Dacă ați pus parola Wi-Fi, ascundeți codul după scanare.</p>
                        <x-filament::button size="sm" color="gray" wire:click="hideQr">Ascunde codul</x-filament::button>
                    </div>
                </div>
            @endif
        </section>

        <section class="hv-card">
            <h3>Activează un telefon din browser</h3>
            <ol class="hv-steps">
                <li>Pentru un telefon sau o tabletă fără aplicație: deschideți în browser <b>{{ url('/flux') }}</b>. Alertele sună doar cât pagina e deschisă.</li>
                <li>Apăsați butonul de mai jos și scrieți pe telefon codul de 6 cifre. Codul e valabil {{ \App\Services\Flow\StaffAccess::PAIRING_TTL_MINUTES }} minute și merge o singură dată.</li>
                <li>Pe telefon apare lista celor care au PIN. Fiecare angajat își alege numele și scrie PIN-ul.</li>
            </ol>
            <div class="hv-cf-pair">
                <x-filament::button wire:click="pair" icon="heroicon-o-qr-code">Cod de activare</x-filament::button>
                @if ($pairingCode)
                    <p class="hv-cf-code" aria-live="polite"><span>{{ substr($pairingCode, 0, 3) }} {{ substr($pairingCode, 3) }}</span> <small>valabil până la {{ $pairingUntil }}</small></p>
                @endif
            </div>
        </section>

        <section class="hv-card">
            <h3>Telefoanele echipei</h3>
            @if ($devices->isEmpty())
                <p class="hv-muted">Niciun telefon activat încă.</p>
            @else
                <div class="hv-table-wrap">
                    <table class="hv-table">
                        <thead><tr><th>Telefon</th><th>Stare</th><th>Cine îl folosește</th><th>Ultima conectare</th><th>Aplicație / push</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($devices as $d)
                            <tr @class(['is-muted' => $d->revoked_at])>
                                <td><b>{{ $d->name }}</b><br><small class="hv-muted">{{ \Illuminate\Support\Str::limit($d->user_agent, 60) }}</small></td>
                                <td>@if ($d->revoked_at)<span class="hv-pill">dezactivat</span>@elseif ($d->isOnline())<span class="hv-pill hv-pill--ok">pornit</span>@else<span class="hv-pill">oprit</span>@endif</td>
                                <td>{{ $d->currentUser?->name ?? ($d->revoked_at ? '–' : 'blocat') }}@if ($d->user_since)<br><small class="hv-muted">din {{ $d->user_since->format('H:i') }}</small>@endif</td>
                                <td>{{ $d->last_seen_at?->diffForHumans() ?? '–' }}</td>
                                <td>
                                    {{ $d->app_version ? 'aplicația '.$d->app_version : 'browser' }}
                                    @if ($d->push_token)<br><small class="hv-muted">push activ{{ $d->last_push_at ? ', ultimul '.$d->last_push_at->format('d.m H:i') : '' }}</small>@endif
                                    @if ($d->last_push_error)<br><small class="hv-cf-err">eroare push: {{ $d->last_push_error }}</small>@endif
                                </td>
                                <td class="hv-right">
                                    @unless ($d->revoked_at)
                                        @if ($d->push_token && $firebase)<x-filament::button size="xs" color="gray" wire:click="testPush({{ $d->id }})">Test push</x-filament::button>@endif
                                        @if ($d->current_user_id)<x-filament::button size="xs" color="gray" wire:click="lockDevice({{ $d->id }})">Blochează</x-filament::button>@endif
                                        <x-filament::button size="xs" color="danger" wire:click="revokeDevice({{ $d->id }})" wire:confirm="Telefonul {{ $d->name }} nu va mai avea acces. Continuați?">Dezactivează</x-filament::button>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="hv-card">
            <h3>PIN-urile echipei</h3>
            <p class="hv-muted">Fiecare angajat are PIN-ul lui, valabil doar pe telefoanele activate. După 5 încercări greșite contul se blochează 10 minute. Un angajat e conectat pe un singur telefon odată; telefonul se blochează după {{ $autoLock }} de secunde fără atingere.</p>
            <div class="hv-table-wrap">
                <table class="hv-table">
                    <thead><tr><th>Angajat</th><th>Rol</th><th>PIN</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($staff as $u)
                        <tr>
                            <td><b>{{ $u->name }}</b></td>
                            <td>{{ collect(\App\Enums\Role::cases())->filter(fn ($r) => $u->hasRole($r->value))->map->label()->implode(', ') }}</td>
                            <td>
                                @if ($u->pin_hash)
                                    setat {{ $u->pin_set_at?->format('d.m.Y') }}
                                    @if ($u->pin_locked_until && $u->pin_locked_until->isFuture())<span class="hv-pill hv-pill--warn">blocat până la {{ $u->pin_locked_until->format('H:i') }}</span>@endif
                                @else
                                    <span class="hv-muted">fără PIN</span>
                                @endif
                            </td>
                            <td class="hv-right">
                                {{ ($this->setPinAction)(['user' => $u->id]) }}
                                @if ($u->pin_hash)<x-filament::button size="xs" color="gray" wire:click="clearPin({{ $u->id }})" wire:confirm="Ștergeți PIN-ul lui {{ $u->name }}?">Șterge</x-filament::button>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="hv-muted">Nu există angajați cu rolurile recepție, medic sau asistent. Adăugați-i din Personal și roluri.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="hv-card">
            <h3>Reguli de alertare</h3>
            <p class="hv-muted">Alerta se repetă până când cineva preia sarcina. „Văzut” nu oprește repetarea.</p>
            <div class="hv-table-wrap">
                <table class="hv-table">
                    <thead><tr><th>Prioritate</th><th>Repetare</th><th>Medicul e alertat după</th></tr></thead>
                    <tbody>
                    @foreach ($rules as [$label, $repeat, $escalate])
                        <tr><td><b>{{ $label }}</b></td><td>{{ $repeat < 60 ? $repeat.' s' : round($repeat / 60, 1).' min' }}</td><td>{{ $escalate < 60 ? $escalate.' s' : round($escalate / 60, 1).' min' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
