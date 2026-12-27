<x-filament-panels::page>
    <div class="hv-cf">
        <section class="hv-card">
            <p class="hv-muted">Cele mai noi erori sunt sus. Adresele de email, numerele lungi și parolele sunt ascunse, deci mesajul se poate trimite mai departe pentru depanare. Dacă o pagină dă „eroare 500”, deschideți-o o dată, apoi reveniți aici: eroarea apare prima.</p>
            @unless ($writable)
                <p class="hv-cf-err">Dosarul <code>storage/logs</code> nu poate fi scris de aplicație, deci erorile nu se salvează. Dați drept de scriere pe <code>storage</code> din panoul hostingului.</p>
            @endunless
        </section>
        @forelse ($entries as $e)
            <section class="hv-card">
                <p><b>{{ $e['time'] }}</b> <span class="hv-pill hv-pill--warn">{{ $e['level'] }}</span></p>
                <pre style="white-space: pre-wrap; word-break: break-word; margin: 0.5rem 0;">{{ $e['message'] }}</pre>
                @if ($e['where'])<p class="hv-muted">Locul: <code>{{ $e['where'] }}</code></p>@endif
                @if ($e['frame'] && $e['frame'] !== $e['where'])<p class="hv-muted">Din codul platformei: <code>{{ $e['frame'] }}</code></p>@endif
            </section>
        @empty
            <section class="hv-card"><p class="hv-muted">Nicio eroare în jurnal.</p></section>
        @endforelse
    </div>
</x-filament-panels::page>
