<x-filament-panels::page>
<div class="hv-client" wire:poll.5s>

    {{-- ===== Tabletele ===== --}}
    <section class="hv-card tbl-devices">
        <div class="tbl-head">
            <div>
                <h3>Tabletele din clinică</h3>
                <p class="hv-muted">Tableta afișează <a class="tbl-link" href="{{ $tabletUrl }}" target="_blank" rel="noopener">{{ $tabletUrl }}</a> pe tot ecranul. Se asociază o singură dată, cu un cod.</p>
            </div>
            <div class="tbl-head-actions">
                <x-filament::button color="gray" size="sm" wire:click="idle">Revino la pauză</x-filament::button>
                <x-filament::button color="gray" size="sm" wire:click="reload">Reîncarcă</x-filament::button>
                <x-filament::button size="sm" wire:click="pair" icon="heroicon-o-link">Asociază o tabletă</x-filament::button>
            </div>
        </div>

        @if ($pairingCode)
            <div class="tbl-pairing">
                <div>
                    <p>Pe tabletă, deschide <strong>{{ $tabletUrl }}</strong> și scrie codul:</p>
                    <p class="tbl-code">{{ substr($pairingCode, 0, 3) }} {{ substr($pairingCode, 3) }}</p>
                    <p class="hv-muted">Valabil până la {{ $pairingUntil }}, o singură dată.</p>
                </div>
            </div>
        @endif

        @forelse ($devices as $device)
            <div class="tbl-device">
                <span @class(['tbl-light', 'is-on' => $device->isOnline()]) aria-hidden="true"></span>
                <div class="tbl-device-main">
                    <strong>{{ $device->name }}</strong>
                    <span class="hv-muted">
                        @if ($device->isOnline())
                            Pornită · acum: <strong>{{ $device->screenLabel() }}</strong>
                        @else
                            Oprită sau fără internet · văzută ultima dată {{ $device->last_seen_at?->diffForHumans() ?? 'niciodată' }}
                        @endif
                    </span>
                </div>
                <x-filament::button color="danger" size="xs" outlined wire:click="revoke({{ $device->id }})" wire:confirm="Deconectezi {{ $device->name }}? Va trebui asociată din nou cu un cod.">Deconectează</x-filament::button>
            </div>
        @empty
            <p class="hv-muted tbl-empty">Nicio tabletă asociată încă. Apasă <strong>Asociază o tabletă</strong>, apoi deschide adresa de mai sus pe Surface și scrie codul.</p>
        @endforelse
    </section>

    <div class="hv-grid-2">
        {{-- ===== De semnat ===== --}}
        <section class="hv-card">
            <h3>De semnat pe tabletă</h3>
            <p class="hv-muted" style="margin-bottom:.75rem">Consimțămintele care așteaptă semnătura. <strong>Trimite pe tabletă</strong> deschide documentul imediat; clientul nu mai scrie codul. Codul de 6 cifre rămâne valabil.</p>
            @forelse ($pending as $consent)
                <div class="tbl-row">
                    <div>
                        <strong>{{ $consent->pet_name ?: 'Pacient' }}</strong> · {{ $consent->owner_name ?: 'proprietar necompletat' }}
                        <span class="hv-muted">{{ $consent->procedure ?: 'consimțământ' }} · cod valabil până la {{ $consent->code_expires_at?->format('H:i') }}</span>
                    </div>
                    <div class="tbl-row-actions">
                        <a class="tbl-link" href="{{ $consentUrl($consent) }}">Deschide</a>
                        <x-filament::button size="xs" wire:click="sendConsent({{ $consent->id }})" icon="heroicon-o-paper-airplane">Trimite pe tabletă</x-filament::button>
                    </div>
                </div>
            @empty
                <p class="hv-muted">Nimic de semnat acum. <a class="tbl-link" href="{{ $newConsentUrl }}">Consimțământ nou</a></p>
            @endforelse
            @if ($waiting->isNotEmpty())
                <p class="hv-pill hv-pill--warn" style="margin-top:.75rem">{{ $waiting->count() }} {{ $waiting->count() === 1 ? 'comandă așteaptă' : 'comenzi așteaptă' }} ca tableta să pornească.</p>
            @endif
        </section>

        {{-- ===== Ce ruleaza in pauza ===== --}}
        <section class="hv-card">
            <h3>Ce rulează în pauză</h3>
            <p class="hv-muted" style="margin-bottom:.75rem">Când nimeni nu atinge tableta, slide-urile se schimbă singure. Ordinea de mai jos e cea de pe ecran.</p>
            <ol class="tbl-slides">
                @foreach ($slides as $slide)
                    <li>
                        <span class="tbl-slide-kind">
                            @switch($slide['type'])
                                @case('welcome') Bun venit @break
                                @case('hours') Program @break
                                @case('emergency') Urgențe @break
                                @case('certs') Certificări ({{ count($slide['items']) }}) @break
                                @case('video') Video @break
                                @case('text') Anunț @break
                                @default Imagine
                            @endswitch
                        </span>
                        <span>{{ $slide['title'] }}@if ($slide['type'] === 'emergency'): <strong>{{ $slide['phone'] }}</strong>@endif</span>
                    </li>
                @endforeach
            </ol>
            @if (! $hours)
                <p class="hv-pill hv-pill--warn" style="margin-top:.6rem">Programul clinicii nu e completat, deci nu apare pe tabletă. <a href="{{ $settingsUrl }}">Completează-l în Setări clinică</a>.</p>
            @endif
            <div class="tbl-row-actions" style="margin-top:.9rem">
                <x-filament::button tag="a" size="sm" href="{{ $createSlideUrl }}" icon="heroicon-o-plus">Adaugă certificare sau reclamă</x-filament::button>
                <x-filament::button tag="a" size="sm" color="gray" href="{{ $slidesUrl }}">Toate ({{ $slideCount }} active)</x-filament::button>
            </div>
        </section>
    </div>

    {{-- ===== Instalare pe Surface ===== --}}
    <section class="hv-card">
        <h3>Instalare pe Surface Go 4</h3>
        <ol class="tbl-steps">
            <li>Pe Surface, deschide Microsoft Edge la <strong>{{ $tabletUrl }}</strong> și asociază tableta cu codul de mai sus.</li>
            <li>Apasă <strong>Pornire pentru Windows</strong> (sus, în dreapta), copiază fișierul pe Surface și deschide-l: tableta pornește pe tot ecranul, fără bara browserului.</li>
            <li>Ca să pornească singură: <strong>Win + R</strong>, scrie <code>shell:startup</code>, Enter, și pune fișierul în folderul care se deschide.</li>
            <li>În Windows: <strong>Setări → Sistem → Alimentare</strong>: ecranul și repausul pe <em>Niciodată</em> cât timp e la priză. Tableta ține și ea ecranul aprins cât e deschisă.</li>
            <li>Opțional, pentru blocare completă: <strong>Setări → Conturi → Alte utilizatori → Configurare chioșc</strong> (Assigned Access) cu Microsoft Edge și adresa de mai sus.</li>
        </ol>
        <p class="hv-muted">Ieșire din ecranul complet: tasta F11 sau Alt + F4 de pe tastatura Type Cover. Fără tastatură, clientul nu poate ieși din aplicație.</p>
    </section>
</div>
</x-filament-panels::page>
