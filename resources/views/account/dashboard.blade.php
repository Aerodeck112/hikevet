@extends('layouts.site')

@section('content')
@php
    $money = fn ($v) => \App\Services\Wallet\WalletLedger::money((float) $v);
    $firstName = \Illuminate\Support\Str::before(trim($user->name), ' ') ?: $user->name;
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
    $activeContracts = $contracts->filter(fn ($c) => $c->status->value === 'active');
    $tabs = [
        'acasa' => [__('Acasă'), 'home'],
        'animale' => [__('Animalele mele'), 'paw'],
        'abonamente' => [__('Abonamente'), 'shield'],
        'wallet' => [__('Wallet'), 'heart'],
        'istoric' => [__('Istoric'), 'calendar'],
        'profil' => [__('Profil'), 'user'],
    ];
    $speciesParam = fn ($pet) => ['dog' => 'Câine', 'cat' => 'Pisică'][$pet->species] ?? 'Altă specie';
    $daysLeft = fn ($c) => $c->expires_at ? (int) ceil(now()->diffInDays($c->expires_at, false)) : null;
    $contractTerm = function ($c) {
        $start = $c->paid_at ?? $c->starts_at;
        if (! $start || ! $c->expires_at) {
            return null;
        }
        $total = max(1, $start->diffInDays($c->expires_at));

        return (int) round(min(100, max(0, $start->diffInDays(now()) / $total * 100)));
    };
@endphp

<header class="page-head page-head--buddy">
    <div class="wrap">
      <div class="page-panel">
        <div class="page-head-text">
            <p class="script">{{ __('Bine ai revenit') }}</p>
            <h1 class="display h-lg">{{ __('Bună, :name!', ['name' => $firstName]) }}</h1>
            <p class="acc-head-actions">
                <a class="btn btn-primary btn-sm" href="{{ site_url('/programare') }}"><x-hv-icon name="calendar" width="18" height="18" /> {{ __('Fă o programare') }}</a>
                <a class="btn btn-ghost btn-sm" href="#wallet">{{ __('Alimentează Wallet-ul') }}</a>
            </p>
        </div>
        <x-buddy class="head-buddy" kind="dog" pose="peek" :say="[__('Ham! Ce bine că ai venit, :name!', ['name' => $firstName]), __('Aici îți ții animăluții, contractele și Wallet-ul.'), __('Ai grijă de bonusuri. Și de mine.')]" />
      </div>
    </div>
</header>

<section class="acc" x-data="accountTabs(@js(array_keys($tabs)))">
    <div class="wrap">
        @if (session('status'))<p class="notice notice--ok" role="status">{{ session('status') }}</p>@endif
        @if (session('error'))<p class="notice notice--error" role="alert">{{ session('error') }}</p>@endif

        <nav class="acc-tabs" role="tablist" aria-label="{{ __('Secțiunile contului') }}">
            @foreach ($tabs as $id => [$label, $icon])
                <a href="#{{ $id }}" role="tab" id="tab-{{ $id }}" :aria-selected="(tab === '{{ $id }}').toString()" @click.prevent="go('{{ $id }}')" aria-controls="panel-{{ $id }}">
                    <x-hv-icon :name="$icon" width="18" height="18" />
                    <span>{{ $label }}</span>
                    @if ($id === 'acasa' && count($todo))<b class="acc-count">{{ count($todo) }}</b>@endif
                    @if ($id === 'animale')<small>{{ $pets->count() }}</small>@endif
                </a>
            @endforeach
        </nav>

        {{-- ============ ACASA ============ --}}
        <div class="acc-panel" id="panel-acasa" role="tabpanel" aria-labelledby="tab-acasa" x-show="tab === 'acasa'">
            @if ($todo)
                <h2 class="acc-h">{{ __('De făcut') }}</h2>
                <div class="acc-todo">
                    @foreach ($todo as $item)
                        @switch($item['kind'])
                            @case('pay')
                                <article class="acc-todo-card acc-todo-card--pay">
                                    <x-hv-icon name="shield" width="28" height="28" />
                                    <div>
                                        <h3>{{ __('Abonamentul pentru :pet așteaptă plata', ['pet' => $item['contract']->pet_name]) }}</h3>
                                        <p>{{ $item['contract']->valid_until ? __('Oferta e valabilă până la :date. Abonamentul începe după plată.', ['date' => $item['contract']->valid_until->format('d.m.Y')]) : __('Abonamentul începe după plată.') }}</p>
                                    </div>
                                    <a class="btn btn-dark btn-sm" href="#abonamente" @click.prevent="go('abonamente')">{{ __('Vezi cum plătești') }}</a>
                                </article>
                                @break
                            @case('renew')
                                <article class="acc-todo-card acc-todo-card--renew">
                                    <x-hv-icon name="calendar" width="28" height="28" />
                                    <div>
                                        <h3>{{ __('Abonamentul pentru :pet expiră la :date', ['pet' => $item['contract']->pet_name, 'date' => $item['contract']->expires_at->format('d.m.Y')]) }}</h3>
                                        <p>{{ __('Dacă îl reînnoiești acum, noua perioadă continuă de la data expirării. Nu pierzi nicio zi.') }}</p>
                                    </div>
                                    <a class="btn btn-dark btn-sm" href="#abonamente" @click.prevent="go('abonamente')">{{ __('Reînnoiește') }}</a>
                                </article>
                                @break
                            @case('topup')
                                <article class="acc-todo-card">
                                    <x-hv-icon name="heart" width="28" height="28" />
                                    <div>
                                        <h3>{{ __('Ai cerut alimentarea Wallet-ului cu :amount lei', ['amount' => $money($item['topup']->amount)]) }}</h3>
                                        <p>{{ __('Plătești la clinică, iar soldul apare imediat după ce colegii confirmă plata.') }}</p>
                                    </div>
                                </article>
                                @break
                            @case('password')
                                <article class="acc-todo-card">
                                    <x-hv-icon name="user" width="28" height="28" />
                                    <div>
                                        <h3>{{ __('Alege-ți o parolă') }}</h3>
                                        <p>{{ __('Contul a fost creat automat la semnarea contractului și nu are încă o parolă aleasă de tine.') }}</p>
                                    </div>
                                    <form method="post" action="{{ site_url('/panou-cont/retrimite-activare') }}">@csrf<button class="btn btn-dark btn-sm" type="submit">{{ __('Trimite-mi emailul') }}</button></form>
                                </article>
                                @break
                        @endswitch
                    @endforeach
                </div>
            @else
                <p class="acc-allgood"><x-hv-icon name="check" width="22" height="22" /> {{ __('Totul e în regulă. Nu ai nimic de făcut acum.') }}</p>
            @endif

            <div class="acc-tiles">
                <a href="#abonamente" @click.prevent="go('abonamente')" class="acc-tile acc-tile--points">
                    <span class="acc-tile-label">{{ __('Puncte de abonament') }}</span>
                    <strong class="acc-tile-big">{{ number_format($balances['subscription_points'], 0, ',', '.') }}</strong>
                    @if ($period['percent'] !== null)
                        <span class="acc-meter" role="img" aria-label="{{ __('Au rămas :percent% din punctele perioadei', ['percent' => $period['percent']]) }}"><span style="width: {{ $period['percent'] }}%"></span></span>
                        <span class="acc-tile-foot">{{ __('Ai folosit :used din :received puncte.', ['used' => number_format($period['used'], 0, ',', '.'), 'received' => number_format($period['received'], 0, ',', '.')]) }}</span>
                    @else
                        <span class="acc-tile-foot">{{ $hasActive ? __('pentru serviciile incluse') : __('Punctele apar după plata abonamentului.') }}</span>
                    @endif
                </a>
                <a href="#wallet" @click.prevent="go('wallet')" class="acc-tile acc-tile--wallet">
                    <span class="acc-tile-label">{{ __('Wallet') }}</span>
                    <strong class="acc-tile-big">{{ $money($balances['principal']) }} <small>{{ __('lei') }}</small></strong>
                    <span class="acc-tile-foot">{{ __('+ :bonus lei bonus pentru servicii; la produse încă :product lei', ['bonus' => $money($balances['bonus']), 'product' => $money($balances['product_bonus'])]) }}</span>
                </a>
                <a href="#abonamente" @click.prevent="go('abonamente')" class="acc-tile acc-tile--subs">
                    <span class="acc-tile-label">{{ __('Abonamente active') }}</span>
                    <strong class="acc-tile-big">{{ $activeContracts->count() }}</strong>
                    @php($nextEnd = $activeContracts->filter(fn ($c) => $c->expires_at)->sortBy('expires_at')->first())
                    <span class="acc-tile-foot">{{ $nextEnd ? __('Primul expiră la :date.', ['date' => $nextEnd->expires_at->format('d.m.Y')]) : __('Niciun abonament activ.') }}</span>
                </a>
            </div>

            @if ($pets->isNotEmpty())
                <h2 class="acc-h">{{ __('Animăluții tăi') }}</h2>
                <div class="acc-petstrip">
                    @foreach ($pets as $pet)
                        @php($pc = $petContracts[$pet->id] ?? null)
                        <a href="#animale" @click.prevent="go('animale')" class="acc-petchip">
                            <span class="acc-avatar acc-avatar--{{ $pet->species }}" aria-hidden="true"><x-hv-icon name="paw" width="22" height="22" /></span>
                            <span><strong>{{ $pet->name }}</strong><small>{{ $pc && $pc->status->value === 'active' && $pc->expires_at ? __('abonament până la :date', ['date' => $pc->expires_at->format('d.m.Y')]) : ($pc ? __($pc->status->label()) : __('fără abonament')) }}</small></span>
                        </a>
                    @endforeach
                </div>
            @endif

            @if ($treatments->isNotEmpty())
                <h2 class="acc-h">{{ __('Ultimele servicii') }}</h2>
                <ul class="acc-feed">
                    @foreach ($treatments->take(4) as $t)
                        <li>
                            <span class="acc-feed-dot acc-feed-dot--{{ $t->payment_category }}" aria-hidden="true"></span>
                            <span><span><strong>{{ $t->name }}</strong>{{ $t->pet_name ? ' · '.$t->pet_name : '' }}</span><small>{{ ($t->performed_on ?? $t->created_at)->format('d.m.Y') }}</small></span>
                            <b>{{ $t->payment_category === 'subscription' ? __('−:points puncte', ['points' => $t->points_used]) : __('−:amount lei', ['amount' => $money((float) $t->principal_used + (float) $t->bonus_used)]) }}</b>
                        </li>
                    @endforeach
                </ul>
                <p><a class="link-arrow" href="#istoric" @click.prevent="go('istoric')">{{ __('Tot istoricul') }}</a></p>
            @endif
        </div>

        {{-- ============ ANIMALE ============ --}}
        <div class="acc-panel" id="panel-animale" role="tabpanel" aria-labelledby="tab-animale" x-show="tab === 'animale'" x-cloak>
            <div class="acc-panel-head">
                <h2 class="acc-h">{{ __('Animalele mele') }}</h2>
                <a class="btn btn-primary btn-sm" href="{{ site_url('/abonamente/') }}?hv_new_pet=1#configurator">{{ __('Adaugă animăluț cu abonament') }}</a>
            </div>
            <div class="acc-pets">
                @forelse ($pets as $pet)
                    @php($pc = $petContracts[$pet->id] ?? null)
                    @php($left = $pc ? $daysLeft($pc) : null)
                    <article class="acc-pet">
                        <header>
                            <span class="acc-avatar acc-avatar--{{ $pet->species }}" aria-hidden="true"><x-hv-icon name="paw" width="26" height="26" /></span>
                            <div>
                                <h3>{{ $pet->name }}</h3>
                                <p>{{ __($pet->speciesLabel()) }}{{ $pet->breed ? ', '.$pet->breed : '' }}</p>
                            </div>
                        </header>
                        <p class="acc-tags">
                            @if ($pet->weight_kg)<span>{{ $kg($pet->weight_kg) }} kg</span>@endif
                            @if ($pet->tier_label)<span>{{ __('Categoria :tier', ['tier' => $pet->tier_label]) }}</span>@endif
                            @if ($pet->date_of_birth)<span>{{ __('născut(ă) :date', ['date' => $pet->date_of_birth->format('d.m.Y')]) }}</span>@endif
                        </p>
                        <div class="acc-pet-sub">
                            @if ($pc && $pc->status->value === 'active' && $pc->expires_at)
                                <p><span class="badge badge--ok">{{ __('Abonament activ') }}</span> {{ __('până la :date', ['date' => $pc->expires_at->format('d.m.Y')]) }}</p>
                                <span class="acc-term" role="img" aria-label="{{ __('Mai sunt :count zile din abonament.', ['count' => max(0, $left)]) }}"><span style="width: {{ $contractTerm($pc) ?? 0 }}%"></span></span>
                                <small>{{ $left === 1 ? __('Mai este o zi din abonament.') : __('Mai sunt :count zile din abonament.', ['count' => max(0, $left)]) }}</small>
                            @elseif ($pc && $pc->status->value === 'awaiting_clinic')
                                <p><span class="badge badge--warn">{{ __('Așteaptă plata') }}</span></p>
                            @else
                                <p><span class="badge badge--off">{{ __('Fără abonament activ') }}</span></p>
                            @endif
                        </div>
                        @if (($petServices[$pet->id] ?? collect())->isNotEmpty())
                            <ul class="acc-mini">
                                @foreach ($petServices[$pet->id]->take(3) as $t)<li><span>{{ $t->name }}</span><small>{{ ($t->performed_on ?? $t->created_at)->format('d.m.Y') }}</small></li>@endforeach
                            </ul>
                        @endif
                        <footer>
                            <a class="btn btn-dark btn-sm" href="{{ site_url('/programare') }}?animal={{ urlencode($pet->name) }}&specie={{ urlencode($speciesParam($pet)) }}">{{ __('Programează-l') }}</a>
                            @if ($pc)<a class="btn btn-ghost btn-sm" href="#abonamente" @click.prevent="go('abonamente')">{{ __('Abonamentul') }}</a>@endif
                        </footer>
                    </article>
                @empty
                    <div class="empty-buddy">
                        <x-buddy kind="cat" :greet="false" :say="[__('Locul ăsta e liber? Atunci mă așez eu.'), __('Adaugă-ți animăluțul, îi țin locul cald.')]" />
                        <p class="notice">{{ __('Nu ai încă niciun animal în cont. Adaugă primul animăluț din configuratorul de abonamente.') }}</p>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- ============ ABONAMENTE ============ --}}
        <div class="acc-panel" id="panel-abonamente" role="tabpanel" aria-labelledby="tab-abonamente" x-show="tab === 'abonamente'" x-cloak>
            <h2 class="acc-h">{{ __('Contractele mele') }}</h2>
            <div class="acc-contracts">
                @forelse ($contracts as $contract)
                    @php($left = $daysLeft($contract))
                    <article @class(['acc-contract', 'is-awaiting' => $contract->status->value === 'awaiting_clinic', 'is-off' => ! in_array($contract->status->value, ['active', 'awaiting_clinic'], true)])>
                        <header>
                            <h3>{{ $contract->pet_name }}</h3>
                            <span class="badge {{ ['active' => 'badge--ok', 'awaiting_clinic' => 'badge--warn'][$contract->status->value] ?? 'badge--off' }}">{{ __($contract->status->label()) }}</span>
                        </header>
                        <p class="acc-contract-sub">{{ __('Categoria :tier', ['tier' => $contract->tier_label]) }} · {{ $contract->number }}</p>
                        <p class="acc-prices">
                            <span><strong>{{ $contract->price_monthly }}</strong> {{ __('lei / lună') }}</span>
                            <span><strong>{{ $contract->price_6m }}</strong> {{ __('lei / 6 luni') }}</span>
                            <span><strong>{{ $contract->price_12m }}</strong> {{ __('lei / 12 luni') }}</span>
                        </p>
                        @if ($contract->status->value === 'active' && $contract->expires_at)
                            <span class="acc-term"><span style="width: {{ $contractTerm($contract) ?? 0 }}%"></span></span>
                            <p class="acc-term-legend"><span>{{ ($contract->paid_at ?? $contract->starts_at)?->format('d.m.Y') }}</span><strong>{{ $left > 0 ? ($left === 1 ? __('Mai este o zi din abonament.') : __('Mai sunt :count zile din abonament.', ['count' => $left])) : __('Expiră azi.') }}</strong><span>{{ $contract->expires_at->format('d.m.Y') }}</span></p>
                        @elseif ($contract->status->value === 'awaiting_clinic')
                            <p class="acc-contract-text">{{ $contract->valid_until ? __('Oferta e valabilă până la :date. Abonamentul începe după plată.', ['date' => $contract->valid_until->format('d.m.Y')]) : __('Abonamentul începe după plată.') }} {{ __('Poți plăti la clinică (cash sau card) sau aici, online.') }}</p>
                        @elseif ($contract->expires_at)
                            <p class="acc-contract-text">{{ __('Valabil până la :date.', ['date' => $contract->expires_at->format('d.m.Y')]) }}</p>
                        @endif

                        @if (! ($cardPayments && \App\Services\Payments\StripeCheckout::canPayOnline($contract)) && ($contract->status->value === 'awaiting_clinic' || ($contract->status->value === 'active' && $left !== null && $left <= 14)))
                            <p class="acc-clinic-pay"><x-hv-icon name="pin" width="18" height="18" /> {{ $contract->status->value === 'awaiting_clinic' ? __('Plătești la recepția clinicii (cash sau card). Abonamentul se activează pe loc.') : __('Reînnoirea se face la recepția clinicii. Noua perioadă continuă de la data expirării.') }}</p>
                        @endif
                        <footer>
                            @if ($cardPayments && \App\Services\Payments\StripeCheckout::canPayOnline($contract))
                                <form method="post" action="{{ route('account.pay.subscription', $contract) }}" class="acc-pay" x-data="{ months: {{ $contract->period_months ?: 1 }} }">
                                    @csrf
                                    <div class="acc-period" role="radiogroup" aria-label="{{ __('Perioada') }}">
                                        @foreach ([1 => __('1 lună'), 6 => __('6 luni'), 12 => __('12 luni')] as $m => $label)
                                            <label :class="{ on: months === {{ $m }} }"><input type="radio" name="months" value="{{ $m }}" x-model.number="months"><span>{{ $label }}</span><strong>{{ __(':amount lei', ['amount' => number_format($contract->priceForPeriod($m), 0, ',', '.')]) }}</strong></label>
                                        @endforeach
                                    </div>
                                    <button class="btn btn-primary btn-sm" type="submit">{{ $contract->status->value === 'awaiting_clinic' ? __('Plătește cu cardul') : __('Reînnoiește cu cardul') }}</button>
                                </form>
                            @endif
                            @if ($contract->pdf_path)<a class="btn btn-ghost btn-sm" href="{{ route('account.contract.pdf', $contract) }}"><x-hv-icon name="download" width="18" height="18" /> {{ __('Contractul (PDF)') }}</a>@endif
                        </footer>
                    </article>
                @empty
                    <div class="empty-buddy">
                        <x-buddy kind="dog" pose="peek" :greet="false" :say="[__('Niciun contract încă. Eu zic să alegi 12 luni.'), __('Calculatorul de la Abonamente îți arată prețul exact.')]" />
                        <p class="notice">{{ __('Nu ai încă niciun contract.') }} <a href="{{ site_url('/abonamente/') }}">{{ __('Vezi abonamentele') }}</a></p>
                    </div>
                @endforelse
            </div>
            <p class="hint">{{ __('Punctele și bonusurile dau dreptul la servicii în condițiile din contract și din Termeni; nu sunt bani și nu se pot retrage în numerar.') }}</p>
        </div>

        {{-- ============ WALLET ============ --}}
        <div class="acc-panel" id="panel-wallet" role="tabpanel" aria-labelledby="tab-wallet" x-show="tab === 'wallet'" x-cloak>
            <h2 class="acc-h">{{ __('Wallet-ul meu') }}</h2>
            <div class="acc-wallet">
                <div class="acc-balances">
                    <div class="acc-bal acc-bal--main"><span>{{ __('Sold principal') }}</span><strong>{{ $money($balances['principal']) }} <small>{{ __('lei') }}</small></strong><small>{{ __('banii tăi, depuși la clinică') }}</small>
                        <p class="acc-bal-part"><i aria-hidden="true"></i>{{ __('din care la produse: :amount lei', ['amount' => $money($balances['product_bonus'])]) }} <small>{{ __('(cel mult o treime din banii depuși)') }}</small></p></div>
                    <div class="acc-bal acc-bal--service"><span>{{ __('Bonus pentru servicii') }}</span><strong>{{ $money($balances['bonus']) }} <small>{{ __('lei') }}</small></strong><small>{{ __('acoperă până la jumătate dintr-un serviciu') }}</small></div>
                    <p class="acc-power">{{ __('Cu ce ai acum poți plăti servicii de până la :service lei sau produse de până la :product lei.', ['service' => $money($balances['service_buying_power']), 'product' => $money($balances['product_buying_power'])]) }}</p>
                    <details class="acc-how">
                        <summary>{{ __('Cum funcționează?') }}</summary>
                        <p>{{ __('Pentru fiecare leu depus primești încă un leu bonus, pentru servicii. Bonusul acoperă cel mult jumătate din prețul unui serviciu; restul se ia din soldul principal. Produsele se plătesc din soldul principal, iar din banii depuși cel mult o treime se poate folosi la produse.') }}</p>
                        <p>{{ __('Exemplu: depui 300 lei și ai 300 lei sold și 300 lei bonus pentru servicii, în total 600 lei. Un serviciu de 300 lei se plătește cu 150 lei bonus + 150 lei din sold. La produse poți folosi cel mult 100 lei din sold.') }}</p>
                    </details>
                </div>

                <div class="acc-topup card">
                    <h3 class="h-sm">{{ __('Alimentează Wallet-ul') }}</h3>
                    @if ($hasActive)
                        <div x-data="walletCalc()" x-init="amount = 200">
                            <p style="margin:.6rem 0 .9rem">{{ __('Alege suma; vezi pe loc cât primești.') }}{{ $cardPayments ? ' '.__('Plătești online cu cardul sau la clinică.') : ' '.__('Plata se face la clinică.') }}</p>
                            <div class="amount-chips" role="group" aria-label="{{ __('Sume rapide') }}">
                                @foreach ([100, 200, 500, 1000] as $chip)
                                    <button type="button" :aria-pressed="(amount === {{ $chip }}).toString()" @click="amount = {{ $chip }}">{{ __(':amount lei', ['amount' => $chip]) }}</button>
                                @endforeach
                            </div>
                            <div class="field" style="margin-top:.75rem"><label for="w-amount">{{ __('Altă sumă (lei)') }}</label><input id="w-amount" type="number" min="{{ $cardPayments ? \App\Services\Payments\StripeCheckout::WALLET_MIN : 1 }}" max="{{ \App\Services\Payments\StripeCheckout::WALLET_MAX }}" step="1" inputmode="numeric" x-model.number="amount">@error('amount')<span class="error">{{ $message }}</span>@enderror</div>
                            <dl class="topup-preview" aria-live="polite">
                                <div class="tp-principal"><dt>{{ __('Sold principal') }}</dt><dd x-text="money(principal || 0) + ' ' + @js(__('lei'))"></dd></div>
                                <div class="tp-product tp-sub"><dt>{{ __('din sold, la produse maximum') }}</dt><dd x-text="money(productBonus || 0) + ' ' + @js(__('lei'))"></dd></div>
                                <div class="tp-service"><dt>{{ __('Bonus pentru servicii') }}</dt><dd x-text="'+' + money(bonus || 0) + ' ' + @js(__('lei'))"></dd></div>
                            </dl>
                            @if ($cardPayments)
                                <form method="post" action="{{ route('account.pay.wallet') }}">
                                    @csrf
                                    <input type="hidden" name="amount" :value="amount">
                                    <button class="btn btn-primary" type="submit" style="width:100%" :disabled="!amount || amount < {{ \App\Services\Payments\StripeCheckout::WALLET_MIN }}">{!! __('Plătește :amount lei cu cardul', ['amount' => '<span x-text="money(amount || 0)"></span>']) !!}</button>
                                    <p class="hint" style="margin:.5rem 0 1rem">{{ __('Plata se face pe pagina securizată Stripe; datele cardului nu ajung la noi.') }}</p>
                                </form>
                            @endif
                            <form method="post" action="{{ site_url('/panou-cont/wallet/solicitare') }}">
                                @csrf
                                <input type="hidden" name="amount" :value="amount">
                                <button class="btn {{ $cardPayments ? 'btn-ghost' : 'btn-dark' }}" type="submit" style="width:100%" :disabled="!amount || amount < 1">{{ __('Plătesc la clinică') }}</button>
                            </form>
                        </div>
                        @if ($onlinePayments->isNotEmpty() || $topups->isNotEmpty())
                            <h4 class="acc-sub">{{ __('Cererile tale') }}</h4>
                            <ul class="acc-mini">
                                @foreach ($onlinePayments as $op)
                                    <li><span>{{ __($op->purposeLabel()) }}, {{ __(':amount lei', ['amount' => $money($op->amount)]) }}, {{ __('card') }}</span><small>{{ $op->created_at->format('d.m.Y') }} · {{ ['paid' => __('plătită'), 'paid_needs_review' => __('plătită, în verificare la clinică'), 'pending' => __('în curs')][$op->status] ?? $op->status }}</small></li>
                                @endforeach
                                @foreach ($topups as $topup)
                                    <li><span>{{ __(':amount lei', ['amount' => $money($topup->amount)]) }}, {{ __('la clinică') }}</span><small>{{ $topup->created_at->format('d.m.Y') }} · {{ ['pending' => __('în așteptare'), 'confirmed' => __('confirmată'), 'rejected' => __('respinsă')][$topup->status] ?? $topup->status }}</small></li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <p style="margin:.6rem 0 0">{{ __('Wallet-ul poate fi alimentat doar cu un abonament activ.') }}</p>
                        <p><a class="btn btn-ghost btn-sm" href="#abonamente" @click.prevent="go('abonamente')">{{ __('Vezi abonamentele') }}</a></p>
                    @endif
                </div>
            </div>
        </div>

        {{-- ============ ISTORIC ============ --}}
        <div class="acc-panel" id="panel-istoric" role="tabpanel" aria-labelledby="tab-istoric" x-show="tab === 'istoric'" x-cloak x-data="{ filter: 'all' }">
            <div class="acc-panel-head">
                <h2 class="acc-h">{{ __('Istoric puncte și Wallet') }}</h2>
                <div class="acc-filter" role="group" aria-label="{{ __('Filtru') }}">
                    @foreach (['all' => __('Toate'), 'points' => __('Puncte'), 'wallet' => __('Wallet')] as $k => $label)
                        <button type="button" :aria-pressed="(filter === '{{ $k }}').toString()" @click="filter = '{{ $k }}'">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            @if ($transactions->isEmpty())
                <p class="notice">{{ __('Încă nu există operațiuni.') }}</p>
            @else
                <ul class="acc-feed acc-feed--full">
                    @foreach ($transactions as $tx)
                        @php($in = $tx->balance_type->isPoints() ? $tx->points_delta > 0 : (float) $tx->amount_delta > 0)
                        <li x-show="filter === 'all' || filter === '{{ $tx->balance_type->isPoints() ? 'points' : 'wallet' }}'">
                            <span @class(['acc-feed-dot', 'acc-feed-dot--in' => $in, 'acc-feed-dot--out' => ! $in]) aria-hidden="true"></span>
                            <span><strong>{{ __($tx->balance_type->label()) }}</strong><small>{{ $tx->created_at->format('d.m.Y H:i') }} · {{ $tx->note }}</small></span>
                            <b @class(['is-in' => $in])>{{ $tx->balance_type->isPoints() ? __(':points puncte', ['points' => sprintf('%+d', $tx->points_delta)]) : ($in ? '+' : '−').__(':amount lei', ['amount' => $money(abs((float) $tx->amount_delta))]) }}</b>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- ============ PROFIL ============ --}}
        <div class="acc-panel" id="panel-profil" role="tabpanel" aria-labelledby="tab-profil" x-show="tab === 'profil'" x-cloak>
            <div class="acc-profile">
                <div class="card">
                    <h2 class="h-sm">{{ __('Datele mele') }}</h2>
                    <form method="post" action="{{ site_url('/panou-cont/profil') }}" style="margin-top:1rem">
                        @csrf
                        <div class="field"><label for="pr-name">{{ __('Nume și prenume') }}</label><input id="pr-name" name="name" value="{{ old('name', $user->name) }}" autocomplete="name" required>@error('name')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="grid-2">
                            <div class="field"><label for="pr-phone">{{ __('Telefon') }}</label><input id="pr-phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" autocomplete="tel"></div>
                            <div class="field"><label for="pr-city">{{ __('Localitate') }}</label><input id="pr-city" name="city" value="{{ old('city', $user->city) }}" autocomplete="address-level2"></div>
                        </div>
                        <div class="field"><label for="pr-address">{{ __('Adresă') }}</label><input id="pr-address" name="address" value="{{ old('address', $user->address) }}" autocomplete="street-address"></div>
                        <p class="hint">{{ __('Emailul de cont: :email. Pentru a-l schimba, scrie-ne.', ['email' => $user->email]) }}</p>
                        <label class="check"><input type="checkbox" name="marketing" value="1" @checked($user->marketing_opt_in_at)><span>{{ __('Vreau să primesc noutăți și oferte HiKeVet pe email. Mesajele despre contract și programări le primești oricum.') }}</span></label>
                        <p style="margin-top:1rem;display:flex;flex-wrap:wrap;gap:.5rem"><button class="btn btn-dark" type="submit">{{ __('Salvează') }}</button><a class="btn btn-ghost" href="{{ site_url('/acces-cont/parola-uitata') }}">{{ __('Schimbă parola') }}</a></p>
                    </form>
                    <form method="post" action="{{ site_url('/acces-cont/iesire') }}" style="margin-top:1rem">@csrf<button class="link-arrow" type="submit" style="background:none;border:0;padding:0;cursor:pointer">{{ __('Ieși din cont') }}</button></form>
                </div>

                <div class="card">
                    <h2 class="h-sm">{{ __('Notificări') }}</h2>
                    @forelse ($notifications as $n)
                        <details class="acc-notif">
                            <summary><strong>{{ $n->subject }}</strong><small>{{ $n->created_at->format('d.m.Y H:i') }}</small></summary>
                            <div class="acc-notif-body">{!! \Illuminate\Support\Str::of(strip_tags((string) $n->message, '<br><strong><em><p>'))->toString() !!}</div>
                        </details>
                    @empty
                        <p style="margin:.6rem 0 0">{{ __('Nu ai notificări.') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
