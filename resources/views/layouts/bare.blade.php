<!doctype html>
<html lang="{{ \App\Support\Locales::current() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $seo->title }}</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body class="bare{{ ! empty($kiosk) ? ' kiosk' : '' }}">
<header class="bare-head no-print"><div class="wrap"><img src="{{ asset('media/brand/logo-negru.webp') }}" alt="Clinica HiKeVet" width="900" height="654"></div></header>
<main id="continut">@yield('content')</main>
@if (! empty($kiosk))
    {{-- Tableta de receptie: documentele legale se deschid peste formular, nu in alt tab; dupa 10 minute fara atingere,
         documentul se inchide si tableta revine la pauza; serverul afla ce se afiseaza. --}}
    <div class="kiosk-doc" hidden><div class="kiosk-doc-box"><button type="button" class="btn btn-dark kiosk-doc-close">Închide documentul</button><iframe title="Document"></iframe></div></div>
    <form id="kiosk-close" method="post" action="{{ site_url('/consimtamant-tableta/inchide') }}" hidden>@csrf</form>
    <script>
    (function () {
        var screen = document.querySelector('.tb-contract') ? 'contract' : 'document';
        var last = Date.now();
        ['pointerdown', 'keydown', 'input'].forEach(function (e) { window.addEventListener(e, function () { last = Date.now(); }, { passive: true }); });
        setInterval(function () {
            fetch(@js(url('/tableta/stare')) + '?passive=1&screen=' + screen, { cache: 'no-store', credentials: 'same-origin' }).catch(function () {});
            if (Date.now() - last > 600000) {
                if (screen === 'document') document.getElementById('kiosk-close').submit(); else window.location.href = @js(url('/tableta/'));
            }
        }, 5000);
        var box = document.querySelector('.kiosk-doc'), frame = box.querySelector('iframe');
        document.addEventListener('click', function (e) {
            var a = e.target.closest('a[target="_blank"]');
            if (!a) return;
            e.preventDefault();
            frame.src = a.href;
            box.hidden = false;
        });
        box.querySelector('.kiosk-doc-close').addEventListener('click', function () { box.hidden = true; frame.src = 'about:blank'; });
        document.addEventListener('contextmenu', function (e) { e.preventDefault(); });
        // Dupa trimiterea abonamentului, tableta revine singura la pauza.
        if (screen === 'contract') {
            var watch = setInterval(function () {
                var done = document.querySelector('[data-kiosk-hide]');
                if (done && done.offsetParent !== null) { clearInterval(watch); setTimeout(function () { window.location.href = @js(url('/tableta/')); }, 25000); }
            }, 1000);
        }
    })();
    </script>
@endif
</body>
</html>
