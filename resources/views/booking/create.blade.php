@extends('layouts.site')

@section('content')
@include('site._head', ['title' => __('Cerere de programare'), 'lead' => __('Spune-ne cine vine, pentru ce și când îți convine. Te sunăm sau îți scriem ca să confirmăm ora exactă.')])
@php
    $promise = trim((string) \App\Support\Settings::get('booking.callback_promise'));
    $doctorList = $doctors->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'exact' => $d->schedules_count > 0])->values();
    $serviceList = $services->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()->push(['id' => 'video', 'name' => __('Consult video (Video Vet)')]);
    $periodList = collect($periods)->map(fn ($p, $k) => ['key' => $k, 'label' => __($p[0]), 'from' => $p[1], 'to' => $p[2]])->values();
@endphp
<section style="padding-bottom: var(--section)">
    <div class="wrap">
        @if ($preview)<p class="notice notice--warn">{{ __('Previzualizare pentru personal: în Setări, programările sunt trimise momentan la Digitail.') }}</p>@endif
        @if (session('error'))<p class="notice notice--error" role="alert">{{ session('error') }}</p>@endif
        <x-clinic-facts class="clinic-facts--booking" />

        <form class="bk" method="post" action="{{ site_url('/programare') }}" novalidate @submit="sending = true"
              x-data="bookingForm({ services: @js($serviceList), doctors: @js($doctorList), periods: @js($periodList), calendar: @js($calendar), slotsUrl: @js(site_url('/programare/intervale')),
                                    old: @js(['service' => old('service_id', $video ? 'video' : $preselect), 'doctor' => old('team_member_id'), 'date' => old('date'), 'time' => old('time'), 'period' => old('preferred_period'), 'pet' => old('pet_name', request()->string('animal')->limit(60)->toString() ?: null), 'species' => old('pet_species', in_array(request('specie'), ['Câine', 'Pisică', 'Altă specie'], true) ? request('specie') : null)]) })">
            @csrf
            <div class="hp" aria-hidden="true"><label>{{ __('Nu completa') }} <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

            <div class="bk-steps">
                {{-- 1. Pacientul --}}
                <fieldset class="bk-step">
                    <legend><span class="bk-no">1</span> {{ __('Cine vine la noi?') }}</legend>
                    <div class="grid-2">
                        <div class="field">
                            <label for="b-pet">{{ __('Numele animalului') }}</label>
                            <input id="b-pet" name="pet_name" x-model="pet" @change="greetPet()" autocomplete="off" required @error('pet_name') aria-invalid="true" @enderror>
                            @error('pet_name')<span class="error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <span class="label" id="b-species-l">{{ __('Specie') }}</span>
                            <div class="bk-chips" role="radiogroup" aria-labelledby="b-species-l">
                                @foreach (['Câine' => 'dog', 'Pisică' => 'cat', 'Altă specie' => 'other'] as $sp => $icon)
                                    <label class="bk-chip" :class="{ on: species === @js($sp) }"><input type="radio" name="pet_species" value="{{ $sp }}" x-model="species" @change="speciesChanged()" required><span>{{ __($sp) }}</span></label>
                                @endforeach
                            </div>
                            @error('pet_species')<span class="error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                </fieldset>

                {{-- 2. Motivul --}}
                <fieldset class="bk-step">
                    <legend><span class="bk-no">2</span> {{ __('Pentru ce?') }}</legend>
                    <div class="field">
                        <label for="b-service">{{ __('Serviciu') }}</label>
                        <select id="b-service" name="service_id" x-model="service" @change="serviceChanged()">
                            <option value="">{{ __('Consultație / nu știu încă') }}</option>
                            <option value="video">{{ __('Consult video (Video Vet)') }}</option>
                            @foreach ($services->groupBy(fn ($s) => $s->category?->name ?? __('Alte servicii')) as $group => $items)
                                <optgroup label="{{ $group }}">
                                    @foreach ($items as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @error('service_id')<span class="error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="b-notes">{{ __('Ce s-a întâmplat? (opțional)') }}</label>
                        <textarea id="b-notes" name="notes" maxlength="1000" rows="3" placeholder="{{ __('De exemplu: nu mănâncă de ieri, vaccinul anual, control după operație…') }}">{{ old('notes') }}</textarea>
                    </div>
                    <p class="bk-urgent">{!! __('Urgență? Nu aștepta confirmarea: sună-ne la :phone.', ['phone' => '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', $clinic['phone'])).'" data-track="phone_click">'.e($clinic['phone']).'</a>']) !!}</p>
                </fieldset>

                {{-- 3. Cand --}}
                <fieldset class="bk-step">
                    <legend><span class="bk-no">3</span> {{ __('Când îți convine?') }}</legend>
                    <span class="label" id="b-day-l">{{ __('Ziua') }}</span>
                    <div class="bk-days" role="radiogroup" aria-labelledby="b-day-l">
                        <template x-for="d in days" :key="d.value">
                            <label class="bk-day" :class="{ on: date === d.value, off: d.closed }" :title="d.closed || ''">
                                <input type="radio" name="date_pick" :value="d.value" x-model="date" @change="dateChanged()" :disabled="!!d.closed">
                                <small x-text="d.top"></small><strong x-text="d.num"></strong><small x-text="d.closed ? @js(__('închis')) : d.month"></small>
                            </label>
                        </template>
                        <label class="bk-day bk-day--other" :class="{ on: date && !days.some(d => d.value === date) }">
                            <small>{{ __('Altă zi') }}</small>
                            <strong x-text="date && !days.some(d => d.value === date) ? dayShort : '📅'"></strong>
                            <input type="date" x-model="date" @change="dateChanged()" @click="$event.target.showPicker?.()" min="{{ now()->toDateString() }}" max="{{ now()->addDays(60)->toDateString() }}" aria-label="{{ __('Alege altă zi') }}">
                        </label>
                    </div>
                    <input type="hidden" name="date" :value="date">
                    <p class="error" x-show="closedPick" x-cloak x-text="closedPick" role="alert"></p>
                    @error('date')<span class="error">{{ $message }}</span>@enderror

                    <span class="label" id="b-period-l" style="margin-top:1.25rem">{{ __('Intervalul') }}</span>
                    <div class="bk-periods" role="radiogroup" aria-labelledby="b-period-l">
                        <template x-for="p in dayPeriods" :key="p.key">
                            <label class="bk-period" :class="{ on: period === p.key, off: periodPassed(p) }">
                                <input type="radio" name="preferred_period" :value="p.key" x-model="period" @change="periodChanged(p)" :disabled="periodPassed(p)">
                                <strong x-text="p.label"></strong><small x-text="p.from + '–' + p.to"></small>
                            </label>
                        </template>
                    </div>
                    @error('preferred_period')<span class="error">{{ $message }}</span>@enderror

                    <div class="field" style="margin-top:1.25rem">
                        <label for="b-doctor">{{ __('Medic') }}</label>
                        <select id="b-doctor" name="team_member_id" x-model="doctor" @change="loadSlots()">
                            <option value="">{{ __('Oricare medic disponibil') }}</option>
                            @foreach ($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                        </select>
                    </div>
                    <div x-show="slots.length" x-cloak aria-live="polite">
                        <span class="label">{{ __('Sau alege direct o oră liberă la medicul ales') }}</span>
                        <div class="slot-grid">
                            <template x-for="slot in slots" :key="slot">
                                <label class="slot" :class="{ on: time === slot }"><input type="radio" name="time" :value="slot" x-model="time" @change="period = ''"><span x-text="slot"></span></label>
                            </template>
                        </div>
                    </div>
                    @error('time')<span class="error">{{ $message }}</span>@enderror
                </fieldset>

                {{-- 4. Contact --}}
                <fieldset class="bk-step">
                    <legend><span class="bk-no">4</span> {{ __('Cum te găsim?') }}</legend>
                    <div class="grid-2">
                        <div class="field"><label for="b-name">{{ __('Nume și prenume') }}</label><input id="b-name" name="client_name" value="{{ old('client_name', auth()->user()?->name) }}" autocomplete="name" required>@error('client_name')<span class="error">{{ $message }}</span>@enderror</div>
                        <div class="field"><label for="b-phone">{{ __('Telefon') }}</label><input id="b-phone" type="tel" name="client_phone" value="{{ old('client_phone', auth()->user()?->phone) }}" autocomplete="tel" required>@error('client_phone')<span class="error">{{ $message }}</span>@enderror</div>
                    </div>
                    <div class="field"><label for="b-email">{{ __('Email (opțional)') }}</label><input id="b-email" type="email" name="client_email" value="{{ old('client_email', auth()->user()?->email) }}" autocomplete="email" aria-describedby="b-email-h"><span class="hint" id="b-email-h">{{ __('Pentru confirmare ajunge telefonul. Cu email primești și detaliile în scris.') }}</span>@error('client_email')<span class="error">{{ $message }}</span>@enderror</div>
                    <label class="check"><input type="checkbox" name="consent" value="1" required><span>{!! __('Sunt de acord ca HiKeVet să folosească aceste date pentru programare. Detalii în <a href=":url">politica de confidențialitate</a>.', ['url' => e(site_url('/politica-de-confidentialitate/'))]) !!}</span></label>
                    @error('consent')<p class="form-error">{{ $message }}</p>@enderror
                </fieldset>
            </div>

            {{-- Rezumatul cererii, cu personajul care urmareste ce completezi --}}
            <aside class="bk-summary" aria-label="{{ __('Rezumatul cererii') }}">
                <div class="bk-buddy">
                    <div x-show="species !== 'Pisică'"><x-buddy kind="dog" pose="peek" x-ref="dog" :say="[__('Ham! Hai să facem programarea împreună.'), __('Completează pe rând, eu păzesc formularul.')]" /></div>
                    <div x-show="species === 'Pisică'" x-cloak><x-buddy kind="cat" x-ref="cat" :greet="false" :say="[__('Miau! O colegă de-a mea, ce bine.'), __('Eu țin locul cald până veniți.')]" /></div>
                </div>
                <div class="bk-card">
                    <h2>{{ __('Cererea ta') }}</h2>
                    <dl>
                        <div><dt>{{ __('Pacient') }}</dt><dd x-text="(pet || '–') + (species ? ', ' + (@js(['Câine' => __('Câine'), 'Pisică' => __('Pisică'), 'Altă specie' => __('Altă specie')])[species] || species).toLowerCase() : '')"></dd></div>
                        <div><dt>{{ __('Pentru') }}</dt><dd x-text="serviceName"></dd></div>
                        <div><dt>{{ __('Ziua') }}</dt><dd x-text="dayLabel"></dd></div>
                        <div><dt>{{ __('Ora') }}</dt><dd x-text="timeLabel"></dd></div>
                        <div><dt>{{ __('Medic') }}</dt><dd x-text="doctorName"></dd></div>
                    </dl>
                    @if ($promise)<p class="bk-promise">{{ $promise }}.</p>@endif
                    <button class="btn btn-primary bk-send" type="submit" data-track="booking_complete" :disabled="sending">{{ __('Trimite cererea') }}</button>
                    <p class="bk-fine">{{ __('Nu este încă o programare confirmată. Te contactăm în programul clinicii ca să stabilim ora exactă.') }}</p>
                </div>
            </aside>
        </form>
    </div>
</section>
@endsection
