<x-filament-panels::page>
@php
    $money = fn ($v) => \App\Services\Wallet\WalletLedger::money((float) $v);
    $initials = collect(preg_split('/\s+/', trim($client->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $current = $contracts->filter(fn ($c) => in_array($c->status, [\App\Enums\ContractStatus::Active, \App\Enums\ContractStatus::AwaitingClinic, \App\Enums\ContractStatus::Suspended], true))
        ->sortBy(fn ($c) => [$c->status === \App\Enums\ContractStatus::AwaitingClinic ? 0 : 1, $c->expires_at?->timestamp ?? 0]);
    $history = $contracts->reject(fn ($c) => $current->contains($c));
    $mount = fn (string $action, array $args = []) => 'mountAction('.json_encode($action).', '.json_encode((object) $args).')';
    $speciesIcon = fn (?string $s) => $s === 'cat' ? '🐈' : ($s === 'dog' ? '🐕' : '🐾');
    $activePets = $pets->filter(fn ($p) => ! $p->isArchived());
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
@endphp

<div class="cf">
    {{-- 1. Cine este clientul --}}
    <section class="cf-hero">
        <div class="cf-avatar" aria-hidden="true">{{ $initials ?: '?' }}</div>
        <div class="cf-id">
            <h2>{{ $client->name }}</h2>
            <p class="cf-contact">
                @if ($client->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $client->phone) }}">{{ $client->phone }}</a>@endif
                @if ($client->email)<a href="mailto:{{ $client->email }}">{{ $client->email }}</a>@endif
                @if ($client->city || $client->address)<span>{{ collect([$client->address, $client->city])->filter()->implode(', ') }}</span>@endif
            </p>
            <p class="cf-meta">
                <span>Client din {{ $client->created_at->format('d.m.Y') }}</span>
                <span>ID {{ $client->id }}</span>
                <span>{{ $client->must_set_password || ! $client->email ? 'Contul online nu e activat' : 'Cont online activ' }}</span>
            </p>
            @if ($client->internal_notes)<p class="cf-note">{{ $client->internal_notes }}</p>@endif
        </div>
        <div class="cf-hero-side">
            <span @class(['cf-state', 'is-on' => $hasActive])>{{ $hasActive ? 'Abonament activ' : 'Fără abonament activ' }}</span>
            <a class="cf-help" href="{{ \App\Filament\Pages\SubscriptionGuide::getUrl() }}">Cum lucrez cu abonamentele și Wallet-ul?</a>
        </div>
    </section>

    @if ($alerts || $topups->isNotEmpty())
        <div class="cf-alerts" role="status">
            @foreach ($alerts as [$kind, $text])<p class="cf-alert cf-alert--{{ $kind }}">{{ $text }}</p>@endforeach
            @foreach ($topups as $topup)
                <p class="cf-alert cf-alert--warn">
                    Clientul a cerut din cont alimentarea Wallet-ului cu <strong>{{ $money($topup->amount) }} lei</strong> ({{ $topup->created_at->format('d.m.Y') }}).
                    @if ($can['operate'])<button type="button" class="cf-btn cf-btn--sm" wire:click="{{ $mount('deposit', ['request' => $topup->id]) }}">Am încasat, alimentează</button>@endif
                </p>
            @endforeach
        </div>
    @endif

    {{-- 2. Soldurile: puncte de abonament si Wallet --}}
    <div class="cf-balances">
        <section class="cf-points">
            <header>
                <h3>Puncte de abonament</h3>
                <span>pentru serviciile incluse</span>
            </header>
            <p class="cf-big"><strong>{{ number_format($balances['subscription_points'], 0, ',', '.') }}</strong> puncte disponibile</p>
            @if ($period['percent'] !== null)
                <div class="cf-meter" role="img" aria-label="Au rămas {{ $period['percent'] }}% din punctele perioadei">
                    <span style="width: {{ $period['percent'] }}%"></span>
                </div>
                <p class="cf-legend">
                    <span>Primite: <strong>{{ number_format($period['received'], 0, ',', '.') }}</strong></span>
                    <span>Folosite: <strong>{{ number_format($period['used'], 0, ',', '.') }}</strong></span>
                    <span>din {{ $period['since']->format('d.m.Y') }}</span>
                </p>
            @else
                <p class="cf-legend">Punctele se adaugă când se confirmă plata unui abonament: prețul lunar din contract × numărul de luni.</p>
            @endif
            <div class="cf-actions">
                @if ($can['treat'] && $hasActive)<button type="button" class="cf-btn cf-btn--sun" wire:click="{{ $mount('treatment') }}">Înregistrează un serviciu din abonament</button>@endif
                @if ($can['adjust'])<button type="button" class="cf-btn cf-btn--ghost-light" wire:click="{{ $mount('adjust', ['balance' => 'subscription']) }}">Corectează punctele</button>@endif
            </div>
        </section>

        @if ($canWallet)
        <section class="cf-wallet">
            <header>
                <h3>Wallet</h3>
                <span>bani depuși la clinică + bonusuri</span>
            </header>
            <dl class="cf-wallet-rows">
                <div><dt>Sold principal<small>banii clientului</small></dt><dd>{{ $money($balances['principal']) }} <small>lei</small></dd></div>
                <div class="cf-wallet-sub"><dt>din care la produse<small>cel mult o treime din banii depuși; produsele nu folosesc bonus</small></dt><dd>{{ $money($balances['product_bonus']) }} <small>lei</small></dd></div>
                <div><dt>Bonus servicii<small>egal cu suma depusă; acoperă până la 50% dintr-un serviciu</small></dt><dd>{{ $money($balances['bonus']) }} <small>lei</small></dd></div>
            </dl>
            <p class="cf-power">Poate plăti acum: servicii de până la <strong>{{ $money($balances['service_buying_power']) }} lei</strong>, produse de până la <strong>{{ $money($balances['product_buying_power']) }} lei</strong>.</p>
            @if ($can['operate'])
                <div class="cf-actions">
                    <button type="button" class="cf-btn" wire:click="{{ $mount('deposit') }}" @disabled(! $hasActive)>Alimentează</button>
                    <button type="button" class="cf-btn cf-btn--ghost" wire:click="{{ $mount('purchase', ['category' => 'service']) }}" @disabled(! $hasActive)>Plătește un serviciu</button>
                    <button type="button" class="cf-btn cf-btn--ghost" wire:click="{{ $mount('purchase', ['category' => 'product']) }}" @disabled(! $hasActive)>Plătește un produs</button>
                    @if ($can['adjust'])<button type="button" class="cf-btn cf-btn--text" wire:click="{{ $mount('adjust', ['balance' => 'wallet_principal']) }}">Ajustare</button>@endif
                </div>
                @unless ($hasActive)<p class="cf-hint">Wallet-ul se alimentează și se folosește doar cât timp clientul are un abonament activ.</p>@endunless
            @endif
        </section>
        @endif
    </div>

    {{-- 3. Abonamentele, pe animal --}}
    @if ($canContracts)
    <section class="cf-section">
        <header class="cf-section-head">
            <h3>Abonamente</h3>
            <span>{{ $current->count() }} în curs{{ $history->count() ? ', '.$history->count().' în istoric' : '' }}</span>
        </header>
        <div class="cf-contracts">
            @forelse ($current as $c)
                @php
                    $start = $c->paid_at ?? $c->starts_at;
                    $total = $start && $c->expires_at ? max(1, $start->diffInDays($c->expires_at)) : null;
                    $left = $c->expires_at ? (int) ceil(now()->diffInDays($c->expires_at, false)) : null;
                    $elapsed = $total ? (int) round(min(100, max(0, $start->diffInDays(now()) / $total * 100))) : 0;
                    $renewable = $c->status === \App\Enums\ContractStatus::Active && $c->expires_at && $left <= $renewalDays;
                @endphp
                <article @class(['cf-contract', 'is-awaiting' => $c->status === \App\Enums\ContractStatus::AwaitingClinic, 'is-ending' => $c->status === \App\Enums\ContractStatus::Active && $left !== null && $left <= 14])>
                    <header>
                        <span class="cf-pet-ico" aria-hidden="true">{{ $speciesIcon($c->species ?? $c->pet?->species) }}</span>
                        <h4>{{ $c->pet_name }}</h4>
                        <span class="cf-status cf-status--{{ $c->status->value }}">{{ $c->status->label() }}</span>
                    </header>
                    <p class="cf-contract-sub">{{ $c->tier_label }} · contract {{ $c->number }}</p>

                    @if ($c->status === \App\Enums\ContractStatus::AwaitingClinic)
                        <p class="cf-contract-text">Semnat la {{ $c->signed_at?->format('d.m.Y') }}. Devine activ după ce clientul plătește la clinică{{ $c->valid_until ? ', până la '.$c->valid_until->format('d.m.Y') : '' }}.</p>
                        <p class="cf-prices">
                            <span><strong>{{ $c->price_monthly }}</strong> lei / lună</span>
                            <span><strong>{{ $c->price_6m }}</strong> lei / 6 luni</span>
                            <span><strong>{{ $c->price_12m }}</strong> lei / 12 luni</span>
                            @if ($c->discount_percent)<span class="cf-discount">−{{ $c->discount_percent }}% (animalul nr. {{ $c->pet_ordinal }})</span>@endif
                        </p>
                    @elseif ($c->expires_at)
                        <div class="cf-timeline" role="img" aria-label="Au trecut {{ $elapsed }}% din perioada abonamentului">
                            <span style="width: {{ $elapsed }}%"></span>
                        </div>
                        <p class="cf-timeline-legend">
                            <span>{{ $start?->format('d.m.Y') }}</span>
                            <strong>{{ $left > 0 ? 'mai sunt '.$left.' '.($left === 1 ? 'zi' : 'zile') : 'expiră azi' }}</strong>
                            <span>{{ $c->expires_at->format('d.m.Y') }}</span>
                        </p>
                        <p class="cf-contract-text">Plătit {{ $money($c->payment_amount) }} lei, {{ $c->period_months === 1 ? 'lunar' : 'pe '.$c->period_months.' luni' }}{{ $c->paid_at ? ', confirmat la '.$c->paid_at->format('d.m.Y') : '' }}{{ $c->validator ? ' de '.$c->validator->name : '' }}{{ $c->payment_method === 'card' ? ' (online, cu cardul)' : '' }}.</p>
                    @endif

                    <footer>
                        @if ($can['validate'] && $c->status === \App\Enums\ContractStatus::AwaitingClinic)
                            <button type="button" class="cf-btn" wire:click="{{ $mount('validatePayment', ['contract' => $c->id]) }}">Confirmă plata</button>
                        @elseif ($can['validate'] && $renewable)
                            <button type="button" class="cf-btn" wire:click="{{ $mount('validatePayment', ['contract' => $c->id]) }}">Prelungește</button>
                        @endif
                        @if ($can['treat'] && $c->status === \App\Enums\ContractStatus::Active && $c->pet_id)
                            <button type="button" class="cf-btn cf-btn--ghost" wire:click="{{ $mount('treatment', ['pet' => $c->pet_id]) }}">Serviciu pentru {{ $c->pet_name }}</button>
                        @endif
                        @if ($c->pdf_path)<a class="cf-btn cf-btn--text" href="{{ route('admin.contracts.pdf', $c) }}" target="_blank" rel="noopener">Contractul (PDF)</a>@endif
                    </footer>
                </article>
            @empty
                <p class="cf-empty">Niciun abonament în curs. Clientul își poate face unul din contul lui, de pe hikevet.ro/abonamente, iar aici apare ca „Așteaptă plata la clinică”.</p>
            @endforelse
        </div>

        @if ($history->isNotEmpty())
            <details class="cf-history">
                <summary>Istoric abonamente ({{ $history->count() }})</summary>
                <div class="hv-scroll"><table class="hv-table">
                    <thead><tr><th>Contract</th><th>Animal</th><th>Categorie</th><th>Stare</th><th>Plată</th><th>Expirare</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($history as $c)
                        <tr>
                            <td>{{ $c->number }}<br><span class="hv-muted">semnat {{ $c->signed_at?->format('d.m.Y') }}</span></td>
                            <td>{{ $c->pet_name }}</td>
                            <td>{{ $c->tier_label }}</td>
                            <td><span class="cf-status cf-status--{{ $c->status->value }}">{{ $c->status->label() }}</span></td>
                            <td>{{ $c->payment_amount ? $money($c->payment_amount).' lei' : '–' }}</td>
                            <td>{{ $c->expires_at?->format('d.m.Y') ?? ($c->valid_until ? 'ofertă până la '.$c->valid_until->format('d.m.Y') : '–') }}</td>
                            <td>
                                @if ($can['validate'] && $c->status === \App\Enums\ContractStatus::Expired)<button type="button" class="cf-btn cf-btn--sm" wire:click="{{ $mount('validatePayment', ['contract' => $c->id]) }}">Reactivează</button>@endif
                                @if ($c->pdf_path)<a class="hv-link" href="{{ route('admin.contracts.pdf', $c) }}" target="_blank" rel="noopener">PDF</a>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </details>
        @endif
    </section>
    @endif

    {{-- 4. Animalele --}}
    <section class="cf-section">
        <header class="cf-section-head">
            <h3>Animale</h3>
            <span>{{ $activePets->count() }} active{{ $pets->count() > $activePets->count() ? ', '.($pets->count() - $activePets->count()).' arhivate' : '' }}</span>
            @if ($can['manage'])<button type="button" class="cf-btn cf-btn--ghost cf-btn--sm" wire:click="{{ $mount('addPet') }}">Adaugă animal</button>@endif
        </header>
        <div class="cf-pets">
            @forelse ($pets as $pet)
                <article @class(['cf-pet', 'is-archived' => $pet->isArchived()])>
                    <span class="cf-pet-ico" aria-hidden="true">{{ $speciesIcon($pet->species) }}</span>
                    <div class="cf-pet-body">
                        <h4><a href="{{ \App\Filament\Resources\Patients\PatientResource::getUrl('view', ['record' => $pet]) }}">{{ $pet->name }}</a></h4>
                        <p>{{ $pet->speciesLabel() }}{{ $pet->breed ? ', '.$pet->breed : '' }}</p>
                        <p class="cf-pet-tags">
                            @if ($pet->weight_kg)<span>{{ $kg($pet->weight_kg) }} kg</span>@endif
                            @if ($pet->tier_label)<span>{{ $pet->tier_label }}</span>@endif
                            @if ($pet->microchip)<span>cip {{ $pet->microchip }}</span>@endif
                            @if ($pet->isArchived())<span class="is-off">arhivat</span>@endif
                        </p>
                        <p class="cf-pet-links">
                            <a class="hv-link" href="{{ \App\Filament\Resources\Patients\PatientResource::getUrl('view', ['record' => $pet]) }}">Fișa medicală</a>
                            @if ($pet->isArchived()) {{ ($this->restorePetAction)(['id' => $pet->id]) }}
                            @else {{ ($this->editPetAction)(['id' => $pet->id]) }} {{ ($this->archivePetAction)(['id' => $pet->id]) }} @endif
                        </p>
                    </div>
                </article>
            @empty
                <p class="cf-empty">Niciun animal în cont.</p>
            @endforelse
        </div>
    </section>

    {{-- 5. Tot ce s-a intamplat --}}
    <section class="cf-section" x-data="{ tab: 'ops' }">
        <header class="cf-section-head">
            <h3>Activitate</h3>
            <nav class="cf-tabs" role="tablist">
                <button type="button" role="tab" :aria-selected="tab === 'ops'" x-on:click="tab = 'ops'">Servicii și plăți <span>{{ $treatments->count() }}</span></button>
                @if ($canWallet)<button type="button" role="tab" :aria-selected="tab === 'ledger'" x-on:click="tab = 'ledger'">Registru solduri <span>{{ $transactions->count() }}</span></button>@endif
                @if ($can['notes'])<button type="button" role="tab" :aria-selected="tab === 'notes'" x-on:click="tab = 'notes'">Notițe <span>{{ $notes->where('status', 'open')->count() ?: '' }}</span></button>@endif
                @if ($audit->isNotEmpty())<button type="button" role="tab" :aria-selected="tab === 'audit'" x-on:click="tab = 'audit'">Jurnal</button>@endif
            </nav>
        </header>

        <div x-show="tab === 'ops'" class="cf-feed">
            @forelse ($treatments as $t)
                <div @class(['cf-feed-row', 'is-deleted' => $t->isDeleted()])>
                    <span class="cf-feed-ico cf-feed-ico--{{ $t->payment_category }}" aria-hidden="true">{{ ['subscription' => 'P', 'service' => 'S', 'product' => 'R'][$t->payment_category] ?? '•' }}</span>
                    <div class="cf-feed-main">
                        <p><strong>{{ $t->name }}</strong>{{ $t->pet_name ? ' · '.$t->pet_name : '' }}</p>
                        <p class="hv-muted">@if ($t->performed_on && ! $t->performed_on->isSameDay($t->created_at))Efectuat la {{ $t->performed_on->format('d.m.Y') }}, trecut la {{ $t->created_at->format('d.m.Y H:i') }}@else{{ $t->created_at->format('d.m.Y H:i') }}@endif · {{ $t->exception_reason ? 'din abonament, produs sau excepție' : (['subscription' => 'din abonament', 'service' => 'serviciu din Wallet', 'product' => 'produs din Wallet'][$t->payment_category] ?? $t->payment_category) }}{{ $t->notes ? ' · '.$t->notes : '' }}</p>
                        @if ($t->exception_reason)<p class="hv-muted">Motiv: {{ $t->exception_reason }}</p>@endif
                        @if ($t->isDeleted())<p class="cf-deleted">Șters: {{ $t->delete_reason }} (soldul a fost restituit)</p>@endif
                    </div>
                    <div class="cf-feed-amount">
                        @if ($t->payment_category === 'subscription')
                            <strong>−{{ $t->points_used }} p</strong>
                        @else
                            <strong>−{{ $money($t->principal_used) }} lei</strong>@if ((float) $t->bonus_used > 0)<small>+ {{ $money($t->bonus_used) }} lei bonus</small>@endif
                        @endif
                    </div>
                    <div class="cf-feed-act">@if ($t->isDeleted()) {{ ($this->restoreTreatmentAction)(['id' => $t->id]) }} @else {{ ($this->deleteTreatmentAction)(['id' => $t->id]) }} @endif</div>
                </div>
            @empty
                <p class="cf-empty">Nicio operațiune încă. Serviciile din abonament și plățile din Wallet apar aici.</p>
            @endforelse
        </div>

        @if ($canWallet)
        <div x-show="tab === 'ledger'" x-cloak>
            <p class="hv-muted" style="margin-bottom:.6rem">Registrul nu se modifică și nu se șterge. Orice corecție apare ca o operațiune nouă, cu numele celui care a făcut-o.</p>
            <div class="cf-feed">
                @forelse ($transactions as $tx)
                    @php($positive = $tx->balance_type->isPoints() ? $tx->points_delta > 0 : (float) $tx->amount_delta > 0)
                    <div class="cf-feed-row">
                        <span @class(['cf-feed-ico', 'cf-feed-ico--in' => $positive, 'cf-feed-ico--out' => ! $positive]) aria-hidden="true">{{ $positive ? '+' : '−' }}</span>
                        <div class="cf-feed-main">
                            <p><strong>{{ $tx->balance_type->label() }}</strong></p>
                            <p class="hv-muted">{{ $tx->created_at->format('d.m.Y H:i') }} · {{ $tx->note }} · {{ $tx->actor_name ?? $tx->actor?->name ?? 'sistem' }}</p>
                        </div>
                        <div @class(['cf-feed-amount', 'is-in' => $positive])><strong>{{ $tx->balance_type->isPoints() ? sprintf('%+d p', $tx->points_delta) : ($positive ? '+' : '−').$money(abs((float) $tx->amount_delta)).' lei' }}</strong></div>
                    </div>
                @empty
                    <p class="cf-empty">Fără operațiuni în registru.</p>
                @endforelse
            </div>
        </div>
        @endif

        @if ($can['notes'])
        <div x-show="tab === 'notes'" x-cloak>
            <p style="margin-bottom:.6rem"><button type="button" class="cf-btn cf-btn--ghost cf-btn--sm" wire:click="{{ $mount('note') }}">Notiță nouă</button></p>
            @forelse ($notes as $note)
                <div class="cf-note-row">
                    <span class="cf-status {{ $note->status === 'open' ? ($note->priority === 'normal' ? 'cf-status--awaiting_clinic' : 'cf-status--cancelled') : 'cf-status--expired' }}">{{ $note->status === 'open' ? 'Nerezolvată' : 'Rezolvată' }}{{ $note->priority !== 'normal' ? ' · '.['high' => 'prioritate ridicată', 'urgent' => 'urgentă'][$note->priority] : '' }}</span>
                    <p>{{ $note->note_text }}</p>
                    <p class="hv-muted">{{ $note->created_at->format('d.m.Y H:i') }} · {{ $note->actor?->name ?? $note->actor_name }}{{ $note->pet ? ' · '.$note->pet->name : '' }} · {{ ($this->toggleNoteAction)(['id' => $note->id]) }}</p>
                </div>
            @empty
                <p class="cf-empty">Nicio notiță.</p>
            @endforelse
        </div>
        @endif

        @if ($audit->isNotEmpty())
        <div x-show="tab === 'audit'" x-cloak>
            <div class="hv-scroll" style="max-height:26rem;overflow-y:auto"><table class="hv-table">
                <thead><tr><th>Data</th><th>Cine</th><th>Ce</th></tr></thead>
                <tbody>@foreach ($audit as $entry)<tr><td>{{ $entry->created_at->format('d.m.Y H:i') }}</td><td>{{ $entry->actor_name ?? 'sistem' }}</td><td>{{ $entry->summary ?: $entry->action }}</td></tr>@endforeach</tbody>
            </table></div>
        </div>
        @endif
    </section>
</div>
</x-filament-panels::page>
