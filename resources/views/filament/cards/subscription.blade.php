@php
    $pill = fn ($color) => ['success' => 'hv-pill--ok', 'warning' => 'hv-pill--warn', 'info' => 'hv-pill--warn', 'danger' => 'hv-pill--bad'][$color] ?? 'hv-pill--off';
    $contract = $card->contract;
@endphp
<x-filament-panels::page>
    <div class="hv-client">
        <section class="hv-card">
            <h3>{{ $card->serial }} <span class="hv-pill {{ $pill($card->status->color()) }}">{{ $card->status->label() }}</span></h3>
            @if (! $contract)
                <p>Cardul nu este legat de niciun abonament. Când îl dai clientului, apasă „Dă cardul unui abonament”.</p>
            @else
                <div class="hv-scroll"><table class="hv-table">
                    <tr><th>Abonament</th><td><strong>{{ $contract->number }}</strong> <span class="hv-pill {{ $pill($contract->status->color()) }}">{{ $contract->status->label() }}</span></td></tr>
                    <tr><th>Client</th><td>
                        @if ($contract->client)
                            <a href="{{ \App\Filament\Resources\Clients\ClientResource::getUrl('view', ['record' => $contract->client]) }}">{{ $contract->client->name }}</a>{{ $contract->client->phone ? ' · '.$contract->client->phone : '' }}
                        @else – @endif
                    </td></tr>
                    <tr><th>Animal</th><td>{{ $contract->pet_name }}{{ $contract->tier_label ? ' · '.$contract->tier_label : '' }}</td></tr>
                    <tr><th>Valabil până la</th><td>{{ $contract->expires_at?->format('d.m.Y') ?? '–' }}</td></tr>
                    <tr><th>Card dat</th><td>{{ $card->assigned_at?->format('d.m.Y H:i') ?? '–' }}{{ $card->assigner ? ', de '.$card->assigner->name : '' }}</td></tr>
                </table></div>
            @endif
        </section>
        <section class="hv-card">
            <h3>Istoric</h3>
            @if ($history->isEmpty())
                <p>Nicio operațiune încă.</p>
            @else
                <div class="hv-scroll"><table class="hv-table">
                    <thead><tr><th>Data</th><th>Operațiune</th><th>Operat de</th></tr></thead>
                    @foreach ($history as $h)
                        <tr><td>{{ $h->created_at?->format('d.m.Y H:i') }}</td><td>{{ $h->summary }}</td><td>{{ $h->actor_name ?? '–' }}</td></tr>
                    @endforeach
                </table></div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
