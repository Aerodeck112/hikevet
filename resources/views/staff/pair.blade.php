<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>HiKeVet Echipa – activare</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1f1638">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/flux.css'])
</head>
<body class="ec-body">
<main class="ec-pair">
    <img class="ec-pair-logo" src="{{ asset('media/brand/logo-alb.webp') }}" alt="Clinica HiKeVet">
    <h1>Activează telefonul</h1>
    <p>Telefonul devine telefon al echipei. În panoul de control, la <b>Flux clinic → Telefoane echipă</b>, apasă „Cod de activare” și scrie aici cele 6 cifre.</p>
    <form method="post" action="{{ url('/flux/activare') }}" class="ec-pair-form">
        @csrf
        <label for="code">Cod de activare</label>
        <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" required autofocus value="{{ old('code') }}"
               aria-describedby="{{ $errors->has('code') ? 'code-error' : '' }}" @if ($errors->has('code')) aria-invalid="true" @endif>
        @error('code')<p class="ec-error" id="code-error" role="alert">{{ $message }}</p>@enderror
        <label for="name">Numele telefonului (opțional)</label>
        <input id="name" name="name" maxlength="60" placeholder="ex. Telefon 1" value="{{ old('name') }}">
        <button class="ec-btn ec-btn--yellow" type="submit">Activează</button>
    </form>
</main>
</body>
</html>
