<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Consultație {{ $c->pet->name }} – {{ $c->occurred_at->format('d.m.Y') }}</title>
    <style>
        :root { --ink: #10231a; --muted: #5b6b63; --line: #cfe3d8; --turq: #0e7a50; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 1.5rem; font: 15px/1.5 "Segoe UI", system-ui, sans-serif; color: var(--ink); background: #fff; }
        .sheet { max-width: 820px; margin: 0 auto; }
        .bar { display: flex; gap: .75rem; flex-wrap: wrap; align-items: center; margin-bottom: 1.25rem; padding: .75rem 1rem; background: #eef8f2; border-radius: 12px; }
        .bar button { font: inherit; font-weight: 700; padding: .5rem 1rem; border-radius: 999px; border: 0; background: var(--turq); color: #fff; cursor: pointer; }
        .bar label { font-size: .85rem; display: inline-flex; gap: .3rem; align-items: center; }
        header { display: flex; justify-content: space-between; gap: 1rem; align-items: flex-start; border-bottom: 3px solid var(--turq); padding-bottom: .75rem; }
        header img { height: 56px; width: auto; }
        header .clinic { text-align: right; font-size: .85rem; color: var(--muted); }
        header .clinic strong { color: var(--ink); font-size: 1rem; }
        h1 { font-size: 1.35rem; margin: 1rem 0 .25rem; }
        .meta { color: var(--muted); margin: 0 0 1rem; }
        .cols { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem 1.5rem; padding: .75rem 1rem; border: 1px solid var(--line); border-radius: 12px; }
        .cols h2 { grid-column: 1 / -1; }
        dl { margin: 0; display: grid; grid-template-columns: auto 1fr; gap: .15rem .75rem; font-size: .9rem; }
        dt { color: var(--muted); }
        dd { margin: 0; font-weight: 600; }
        h2 { font-size: .8rem; letter-spacing: .02em; color: var(--turq); margin: 0 0 .35rem; }
        section { margin-top: 1rem; break-inside: avoid; }
        section p { margin: 0; white-space: pre-line; }
        .vitals { display: flex; flex-wrap: wrap; gap: .5rem; }
        .vitals span { border: 1px solid var(--line); border-radius: 8px; padding: .25rem .6rem; font-size: .9rem; }
        .sign { margin-top: 2.5rem; display: flex; justify-content: flex-end; }
        .sign div { min-width: 240px; border-top: 1px solid var(--ink); padding-top: .35rem; text-align: center; font-size: .85rem; }
        @media print { body { padding: 0; } .bar { display: none; } }
    </style>
</head>
<body>
<div class="sheet">
    <form class="bar" method="get">
        <button type="button" onclick="window.print()">Tipărește / salvează PDF</button>
        @foreach (\App\Models\Consultation::SECTIONS as $key => $label)
            @if (filled($c->{$key}))
                <label><input type="checkbox" name="s[]" value="{{ $key }}" @checked(in_array($key, $sections, true)) onchange="this.form.submit()"> {{ $label }}</label>
            @endif
        @endforeach
        <input type="hidden" name="owner" value="0">
        <label><input type="checkbox" name="owner" value="1" @checked($withOwner) onchange="this.form.submit()"> Date proprietar</label>
    </form>

    <header>
        <img src="{{ asset('media/brand/logo-negru.webp') }}" alt="{{ $clinic['name'] }}">
        <div class="clinic"><strong>{{ $clinic['name'] }}</strong><br>{{ $clinic['address'] }}<br>{{ $clinic['phone'] }}@if ($clinic['email']) · {{ $clinic['email'] }}@endif</div>
    </header>

    <h1>Fișă de consultație</h1>
    <p class="meta">{{ $c->occurred_at->format('d.m.Y, H:i') }} · Medic: {{ $c->doctorLabel() }} · Fișa {{ $c->pet->fileNumber() }}</p>

    <div class="cols">
        <div>
            <h2>Pacient</h2>
            <dl>
                <dt>Nume</dt><dd>{{ $c->pet->name }}</dd>
                <dt>Specie, rasă</dt><dd>{{ $c->pet->speciesLabel() }}{{ $c->pet->breed ? ', '.$c->pet->breed : '' }}</dd>
                @if ($c->pet->sex)<dt>Sex</dt><dd>{{ ['male' => 'Mascul', 'female' => 'Femelă'][$c->pet->sex] ?? $c->pet->sex }}{{ $c->pet->sterilized === 'da' ? ', sterilizat' : '' }}</dd>@endif
                @if ($c->pet->ageLabel())<dt>Vârstă</dt><dd>{{ $c->pet->ageLabel() }}</dd>@endif
                @if ($c->pet->microchip)<dt>Microcip</dt><dd>{{ $c->pet->microchip }}</dd>@endif
            </dl>
        </div>
        @if ($withOwner && $c->pet->owner)
        <div>
            <h2>Proprietar</h2>
            <dl>
                <dt>Nume</dt><dd>{{ $c->pet->owner->name }}</dd>
                @if ($c->pet->owner->phone)<dt>Telefon</dt><dd>{{ $c->pet->owner->phone }}</dd>@endif
                @if ($c->pet->owner->city)<dt>Localitate</dt><dd>{{ $c->pet->owner->city }}</dd>@endif
            </dl>
        </div>
        @endif
    </div>

    @php($vitals = collect(\App\Models\Consultation::VITALS)->filter(fn ($v, $k) => filled($c->{$k}) && (string) $c->{$k} !== '0.0'))
    @if ($vitals->isNotEmpty())
        <section>
            <h2>Parametri</h2>
            <div class="vitals">
                @foreach ($vitals as $key => [$label, $unit])
                    <span>{{ $label }}: <strong>{{ is_numeric($c->{$key}) ? rtrim(rtrim(number_format((float) $c->{$key}, 2, ',', ''), '0'), ',') : $c->{$key} }}</strong>{{ $unit ? ' '.$unit : '' }}</span>
                @endforeach
            </div>
        </section>
    @endif

    @foreach ($sections as $key)
        @if (filled($c->{$key}))
            <section><h2>{{ \App\Models\Consultation::SECTIONS[$key] }}</h2><p>{{ $c->{$key} }}</p></section>
        @endif
    @endforeach

    <div class="sign"><div>Medic veterinar<br><strong>{{ $c->doctorLabel() }}</strong></div></div>
</div>
</body>
</html>
