@php
    $pill = fn ($color) => ['success' => 'hv-pill--ok', 'info' => 'hv-pill--warn', 'danger' => 'hv-pill--bad'][$color] ?? 'hv-pill--off';
    $lei = fn ($v) => \App\Filament\Resources\GiftCards\GiftCardResource::lei($v);
@endphp
<x-filament-panels::page>
    <div class="hv-client">
        <section class="hv-card">
            <h3>{{ $card->serial }} <span class="hv-pill {{ $pill($card->status->color()) }}">{{ $card->status->label() }}</span></h3>
            @if ($card->status === \App\Enums\GiftCardStatus::Available)
                <p>Cardul nu a fost vândut încă. Când îl dai clientului, apasă „Activează cardul” și scrie valoarea.</p>
            @else
                <div class="hv-scroll"><table class="hv-table">
                    <tr><th>Valoare inițială</th><td>{{ $lei($card->value) }}</td></tr>
                    <tr><th>Sold rămas</th><td><strong>{{ $lei($card->balance) }}</strong></td></tr>
                    <tr><th>Client</th><td>
                        @if ($card->client)
                            <a href="{{ \App\Filament\Resources\Clients\ClientResource::getUrl('view', ['record' => $card->client]) }}">{{ $card->client->name }}</a>
                        @else – @endif
                    </td></tr>
                    <tr><th>Activat</th><td>{{ $card->activated_at?->format('d.m.Y H:i') ?? '–' }}{{ $card->activator ? ', de '.$card->activator->name : '' }}</td></tr>
                    @if ($card->notes)<tr><th>Observații</th><td>{{ $card->notes }}</td></tr>@endif
                </table></div>
            @endif
        </section>
        <section class="hv-card">
            <h3>Mișcări pe card</h3>
            @if ($card->movements->isEmpty())
                <p>Nicio mișcare încă.</p>
            @else
                <div class="hv-scroll"><table class="hv-table">
                    <thead><tr><th>Data</th><th>Operațiune</th><th>Sumă</th><th>Sold după</th><th>Detalii</th><th>Operat de</th></tr></thead>
                    @foreach ($card->movements as $m)
                        <tr><td>{{ $m->created_at?->format('d.m.Y H:i') }}</td><td>{{ $m->typeLabel() }}</td>
                            <td>{{ ((float) $m->amount > 0 ? '+' : '').$lei($m->amount) }}</td><td>{{ $lei($m->balance_after) }}</td>
                            <td>{{ $m->note ?? '–' }}</td><td>{{ $m->actor?->name ?? '–' }}</td></tr>
                    @endforeach
                </table></div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
