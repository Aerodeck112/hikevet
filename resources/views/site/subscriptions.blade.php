@extends('layouts.site')

@php
    $user = auth()->user();
    $existingPets = $user ? $user->activePets()->count() : 0;
    $prefill = $user ? ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'address' => $user->address] : [];
@endphp

@section('content')
@include('site._head', ['title' => __('Abonamente pentru animăluțe'), 'lead' => $page->lead])

<section style="padding-bottom: var(--section)">
    <div class="wrap split" style="align-items:start">
        <div class="prose">
            {!! $page->body !!}
            <p><strong>{{ __('Abonamentul este un plan de servicii veterinare, nu o asigurare.') }}</strong> {{ \App\Services\Payments\StripeCheckout::enabled() ? __('Plătești la clinică sau online, cu cardul, lunar, pe 6 luni sau pe 12 luni.') : __('Plătești la clinică, lunar, pe 6 luni sau pe 12 luni.') }} {{ __('Deparazitările interne și externe nu sunt incluse și se achită separat.') }}</p>
            <p><a class="btn btn-primary" href="#configurator" data-track="subscription_start">{{ __('Configurează abonamentul') }}</a></p>
        </div>
        @include('partials.pet-calculator', ['id' => 'calc-weight-sub'])
    </div>
</section>

<section class="section section--mint" id="configurator">
    <div class="wrap" style="max-width:920px">
        @include('partials.configurator')
    </div>
</section>

<section class="section section--cobalt" id="wallet">
    <div class="wrap split" style="align-items:center">
        <div>
            <h2 class="display h-lg">{{ __('Wallet-ul HiKeVet') }}</h2>
            <p class="measure" style="margin-top:1.25rem">{{ __('Cu abonament activ poți pune bani deoparte în Wallet. Pentru fiecare leu depus primești încă un leu bonus pentru servicii. Din banii depuși, cel mult o treime se poate folosi la produse.') }}</p>
            <ul class="ticks">
                <li><x-hv-icon name="check" /> {{ \App\Services\Payments\StripeCheckout::enabled() ? __('Alimentezi la clinică sau online, cu cardul, din contul tău.') : __('Alimentezi la clinică.') }}</li>
                <li><x-hv-icon name="check" /> {{ __('Soldul și fiecare plată apar în contul tău de client.') }}</li>
                <li><x-hv-icon name="check" /> {{ __('Punctele și bonusurile nu sunt bani și nu se pot retrage în numerar.') }}</li>
            </ul>
            <a class="btn btn-primary" href="{{ site_url(auth()->check() ? '/panou-cont/' : '/acces-cont/') }}">{{ auth()->check() ? __('Mergi la Wallet-ul tău') : __('Intră în cont') }}</a>
        </div>
        @include('partials.wallet-calculator')
    </div>
</section>

<section class="section">
    <div class="wrap split" style="align-items:start">
        <div>
            <h2 class="display h-md">{{ __('Mai multe animăluțe, preț mai mic') }}</h2>
            <p style="margin-top:1.25rem">{{ __('Primul animal are prețul standard al abonamentului, conform categoriei lui de greutate.') }}</p>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">{{ __('Animal') }}</th><th scope="col">{{ __('Aceeași categorie de kg') }}</th><th scope="col">{{ __('Categorie diferită') }}</th></tr></thead>
                    <tbody>
                        @foreach ($list->multi_pet_rules['different_tier_percent'] as $ordinal => $percent)
                            @php
                                $andNext = (int) $ordinal === (int) $list->multi_pet_rules['max_ordinal'];
                                $ordinalLabel = match ((string) $ordinal) {
                                    '2' => $andNext ? __('Al doilea și următoarele') : __('Al doilea'),
                                    '3' => $andNext ? __('Al treilea și următoarele') : __('Al treilea'),
                                    '4' => $andNext ? __('Al patrulea și următoarele') : __('Al patrulea'),
                                    default => $andNext ? __('Al :number-lea și următoarele', ['number' => $ordinal]) : __('Al :number-lea', ['number' => $ordinal]),
                                };
                            @endphp
                            <tr><td>{{ $ordinalLabel }}</td>
                                <td>{{ __(':percent% reducere', ['percent' => $list->multi_pet_rules['same_tier_percent']]) }}</td><td>{{ __(':percent% reducere', ['percent' => $percent]) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="hint" style="margin-top:.75rem">{{ __('Reducerea se calculează automat pentru animalele din același cont de client.') }}</p>
        </div>
        <div>
            <h2 class="display h-md">{{ __('Ai nelămuriri?') }}</h2>
            <div class="prose" style="margin-top:1.25rem">{!! $b['closing'] ?? '' !!}</div>
            <p><a class="btn btn-dark" href="{{ site_url('/hikevet-contact/') }}">{{ __('Contactează-ne') }}</a></p>
        </div>
    </div>
</section>
@endsection
