@extends('layouts.site')

@section('content')
@include('site._head', ['title' => __('Contact'), 'lead' => __('Ne poți găsi la adresa de mai jos, la telefon sau prin formular.')])
<section style="padding-bottom: var(--section)">
    <div class="wrap split" style="align-items:start">
        <div>
            <ul class="ticks" style="margin-top:0">
                <li><x-hv-icon name="pin" /> <span>{{ $clinic['address'] }}, {{ $clinic['city'] }}, {{ __('România') }}</span></li>
                <li><x-hv-icon name="phone" /> <a href="tel:{{ preg_replace('/[^0-9+]/', '', $clinic['phone']) }}" data-track="phone_click">{{ $clinic['phone'] }}</a></li>
                <li><x-hv-icon name="mail" /> <a href="mailto:{{ $clinic['email'] }}">{{ $clinic['email'] }}</a></li>
                @if ($clinic['instagram'])<li><x-hv-icon name="heart" /> <a href="{{ $clinic['instagram'] }}" rel="noopener">{{ __(':account pe Instagram', ['account' => 'clinica_veterinara_hikevet']) }}</a></li>@endif
            </ul>
            @if ($hoursLines = \App\Support\ClinicHours::lines())
                <div class="hours-box" id="program">
                    <h2 class="h-sm">{{ __('Program') }}</h2>
                    <dl class="hours-list">
                        @foreach ($hoursLines as $line)<div><dt>{{ $line['days'] }}</dt><dd>{{ $line['time'] }}</dd></div>@endforeach
                    </dl>
                    @if (\App\Support\Settings::get('clinic.closed_on_holidays'))<p class="hint">{{ __('În zilele libere legale clinica este închisă.') }}</p>@endif
                </div>
            @endif
            @if ($notice = \App\Support\ClinicHours::notice())
                <div class="hours-box hours-box--special" id="program-sarbatori">
                    <h2 class="h-sm">{{ $notice['title'] }}</h2>
                    <p class="hint">{{ $notice['period'] }}</p>
                    @if ($notice['image'])
                        <img class="hours-box-img" src="{{ $notice['image'] }}" alt="" width="1080" height="1350" loading="lazy">
                        <div class="sr-only">@include('partials.notice-rows', ['notice' => $notice])</div>
                    @else
                        @include('partials.notice-rows', ['notice' => $notice])
                    @endif
                </div>
            @endif
            <x-clinic-facts />
            <p><a class="btn btn-primary" href="{{ $clinic['booking_url'] }}" data-track="booking_click">{{ __('Programează-te') }}</a></p>
            <div class="split-media" style="margin-top:2rem;aspect-ratio:4/3">
                <iframe src="https://maps.google.com/maps?q={{ urlencode(\App\Support\Settings::get('clinic.maps_query')) }}&t=m&z=15&output=embed" title="{{ __('Harta: :address', ['address' => $clinic['address'].', '.$clinic['city']]) }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" style="width:100%;height:100%;border:0"></iframe>
            </div>
        </div>
        <div class="card" id="formular">
            <h2 class="h-sm" style="margin-bottom:1.25rem">{{ __('Scrie-ne') }}</h2>
            @if (session('contact_sent'))
                <p class="notice notice--ok" role="status">{{ __('Mesajul a fost trimis. Îți răspundem cât mai curând.') }}</p>
            @endif
            <form method="post" action="{{ site_url('/hikevet-contact/') }}" novalidate>
                @csrf
                <input type="hidden" name="ts" value="{{ \App\Http\Controllers\Site\ContactController::stamp() }}">
                <div class="hp" aria-hidden="true"><label>{{ __('Nu completa acest câmp') }} <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <div class="grid-2">
                    <div class="field">
                        <label for="c-name">{{ __('Nume') }}</label>
                        <input id="c-name" name="name" value="{{ old('name') }}" autocomplete="name" required @error('name') aria-invalid="true" aria-describedby="c-name-e" @enderror>
                        @error('name')<span class="error" id="c-name-e">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="c-phone">{{ __('Telefon (opțional)') }}</label>
                        <input id="c-phone" name="phone" value="{{ old('phone') }}" type="tel" autocomplete="tel">
                    </div>
                </div>
                <div class="field">
                    <label for="c-email">{{ __('Email') }}</label>
                    <input id="c-email" name="email" value="{{ old('email') }}" type="email" autocomplete="email" required @error('email') aria-invalid="true" aria-describedby="c-email-e" @enderror>
                    @error('email')<span class="error" id="c-email-e">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="c-message">{{ __('Mesaj') }}</label>
                    <textarea id="c-message" name="message" required @error('message') aria-invalid="true" aria-describedby="c-message-e" @enderror>{{ old('message') }}</textarea>
                    @error('message')<span class="error" id="c-message-e">{{ $message }}</span>@enderror
                </div>
                <label class="check">
                    <input type="checkbox" name="consent" value="1" @checked(old('consent')) required>
                    <span>{!! __('Sunt de acord ca HiKeVet să folosească aceste date pentru a-mi răspunde. Detalii în <a href=":url">politica de confidențialitate</a>.', ['url' => e(site_url('/politica-de-confidentialitate/'))]) !!}</span>
                </label>
                @error('consent')<p class="form-error">{{ $message }}</p>@enderror
                <p style="margin-top:1.25rem"><button class="btn btn-dark" type="submit" data-track="contact_submit">{{ __('Trimite mesajul') }}</button></p>
            </form>
        </div>
    </div>
</section>
@include('partials.subscription-band')
@endsection
