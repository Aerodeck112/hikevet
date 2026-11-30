<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <title>{{ $seo->title }}</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#21b073">
    <link rel="manifest" href="{{ url('/tableta/manifest.webmanifest') }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body class="tb-body">
@php
    $codeError = $errors->first('code') ?: (request()->query('cod') === 'invalid' ? 'Codul nu este valid sau a expirat. Cereți un cod nou la recepție.' : '');
@endphp
<div class="tb" x-data="receptionTablet(@js([
        'slides' => $slides, 'version' => $version, 'idleSeconds' => $idleSeconds, 'videoSound' => $videoSound,
        'stateUrl' => url('/tableta/stare'), 'signed' => (bool) session('signed') || request()->boolean('semnat'), 'codeError' => $codeError,
    ]))" x-cloak>

    {{-- ===================== PAUZA: slide-uri ===================== --}}
    <section class="tb-idle" x-show="screen === 'idle'" @pointerdown="wake()" aria-label="Informații despre clinică">
        <template x-for="(s, i) in slides" :key="i">
            <div class="tb-slide" :class="['tb-slide--' + s.type, i === index ? 'is-on' : '']" :aria-hidden="i !== index">

                <template x-if="s.type === 'welcome'">
                    <div class="tb-welcome">
                        <img class="tb-logo" src="{{ asset('media/brand/logo-negru.webp') }}" alt="Clinica HiKeVet">
                        <h1 class="tb-h1" x-text="s.title"></h1>
                        <p class="tb-lead">Clinică veterinară, Târgu Mureș</p>
                        <div class="tb-mascots" aria-hidden="true">
                            <div class="tb-cat">@include('partials.mascot-cat')</div>
                            <div class="tb-dog">@include('partials.mascot-dog')</div>
                        </div>
                    </div>
                </template>

                <template x-if="s.type === 'hours'">
                    <div class="tb-card-slide">
                        <h2 class="tb-h2" x-text="s.title"></h2>
                        <ul class="tb-hours">
                            <template x-for="h in s.lines"><li><span x-text="h.days"></span><strong x-text="h.time"></strong></li></template>
                        </ul>
                        <p class="tb-note">Programările se fac la recepție, la telefon sau pe hikevet.ro.</p>
                    </div>
                </template>

                <template x-if="s.type === 'emergency'">
                    <div class="tb-emergency">
                        <p class="tb-pill">Urgență?</p>
                        <h2 class="tb-h2" x-text="s.title"></h2>
                        <p class="tb-phone" x-text="s.phone"></p>
                        <p class="tb-lead" x-text="s.note"></p>
                    </div>
                </template>

                <template x-if="s.type === 'certs'">
                    <div class="tb-certs">
                        <h2 class="tb-h2" x-text="s.title"></h2>
                        <div class="tb-cert-grid" :style="'--n:' + Math.min(s.items.length, 4)">
                            <template x-for="c in s.items">
                                <figure class="tb-cert"><img :src="c.src" :alt="c.title"><figcaption><strong x-text="c.title"></strong><span x-text="c.caption" x-show="c.caption"></span></figcaption></figure>
                            </template>
                        </div>
                    </div>
                </template>

                <template x-if="s.type === 'image'">
                    <div class="tb-media">
                        <img class="tb-media-bg" :src="s.src" alt="" aria-hidden="true">
                        <img class="tb-media-fg" :src="s.src" :alt="s.title">
                        <div class="tb-caption" x-show="s.caption"><strong x-text="s.title"></strong><span x-text="s.caption"></span></div>
                    </div>
                </template>

                <template x-if="s.type === 'video'">
                    <div class="tb-media">
                        <video class="tb-media-fg" :src="s.src" playsinline preload="auto" @ended="videoEnded()"></video>
                    </div>
                </template>

                <template x-if="s.type === 'text'">
                    <div class="tb-card-slide tb-announce">
                        <p class="tb-pill" x-text="s.kind === 'reclama' ? 'Recomandare' : 'Anunț'"></p>
                        <h2 class="tb-h2" x-text="s.title"></h2>
                        <p class="tb-lead" x-text="s.caption"></p>
                    </div>
                </template>
            </div>
        </template>

        <div class="tb-touch" aria-hidden="true"><span class="tb-touch-dot"></span> Atingeți ecranul pentru a semna un document</div>
        <div class="tb-dots" aria-hidden="true"><template x-for="(s, i) in slides"><span :class="i === index ? 'on' : ''"></span></template></div>
    </section>

    {{-- ===================== START ===================== --}}
    <section class="tb-home" x-show="screen === 'home'" x-cloak>
        <header class="tb-bar"><img src="{{ asset('media/brand/logo-negru.webp') }}" alt="Clinica HiKeVet"><span class="tb-clock" x-text="clock"></span></header>
        <div class="tb-home-body">
            <div class="tb-home-say">
                <div class="tb-bubble">Bună! Cu ce vă putem ajuta?</div>
                <div class="tb-dog tb-dog--sm" aria-hidden="true">@include('partials.mascot-dog')</div>
            </div>
            <div class="tb-choices">
                <button type="button" class="tb-choice tb-choice--sun" @click="go('code')">
                    <strong>Am un cod de la recepție</strong><span>Semnez consimțământul primit</span>
                </button>
                @if ($allowContract)
                    <a class="tb-choice tb-choice--white" href="{{ url('/tableta/abonament') }}">
                        <strong>Vreau un abonament</strong><span>Îl completez și îl semnez aici</span>
                    </a>
                @endif
            </div>
        </div>
        <button type="button" class="tb-back" @click="go('idle')">Înapoi</button>
    </section>

    {{-- ===================== COD DE 6 CIFRE ===================== --}}
    <section class="tb-code" x-show="screen === 'code'" x-cloak>
        <header class="tb-bar"><img src="{{ asset('media/brand/logo-negru.webp') }}" alt="Clinica HiKeVet"><span class="tb-clock" x-text="clock"></span></header>
        <div class="tb-code-body">
            <h2 class="tb-h2">Scrieți codul de 6 cifre</h2>
            <p class="tb-lead">L-ați primit de la recepție.</p>
            <div class="tb-digits" aria-live="polite" :aria-label="'Cod: ' + code.length + ' din 6 cifre'">
                <template x-for="i in 6"><span :class="code.length >= i ? 'on' : ''" x-text="code[i - 1] || ''"></span></template>
            </div>
            <p class="tb-error" role="alert" x-show="codeError" x-text="codeError"></p>
            <form x-ref="codeForm" method="post" action="{{ site_url('/consimtamant-tableta/cod') }}">
                @csrf
                <input type="hidden" name="code" :value="code">
            </form>
            <div class="tb-keypad">
                <template x-for="d in ['1','2','3','4','5','6','7','8','9']"><button type="button" @click="press(d)" x-text="d"></button></template>
                <button type="button" class="tb-key-soft" @click="go('home')">Înapoi</button>
                <button type="button" @click="press('0')">0</button>
                <button type="button" class="tb-key-soft" @click="erase()" aria-label="Șterge ultima cifră">⌫</button>
            </div>
        </div>
    </section>

    {{-- ===================== MULTUMIRE ===================== --}}
    <section class="tb-done" x-show="screen === 'done'" x-cloak @pointerdown="go('idle')">
        <div class="tb-mascots" aria-hidden="true">
            <div class="tb-cat">@include('partials.mascot-cat')</div>
            <div class="tb-dog">@include('partials.mascot-dog')</div>
        </div>
        <h1 class="tb-h1">Mulțumim!</h1>
        <p class="tb-lead">Documentul a fost semnat și salvat. Puteți înapoia tableta la recepție.</p>
    </section>

    <p class="tb-offline" x-show="!online" x-cloak>Fără internet. Verificați conexiunea Wi-Fi a tabletei.</p>
</div>
</body>
</html>
