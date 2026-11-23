<x-filament-panels::page>
<div wire:poll.20s.visible="$refresh" class="hv-flow-wrap">
    <div class="hv-flow-bar">
        <x-filament::button color="gray" size="sm" wire:click="shift(-1)" icon="heroicon-o-chevron-left">Ziua anterioară</x-filament::button>
        <x-filament::button color="gray" size="sm" wire:click="$set('day', null)">Azi</x-filament::button>
        <x-filament::button color="gray" size="sm" wire:click="shift(1)" icon="heroicon-o-chevron-right" icon-position="after">Ziua următoare</x-filament::button>
        <strong>{{ ucfirst($date->translatedFormat('l, j F Y')) }}</strong>
        <span class="hv-muted" style="margin-left:auto">Se actualizează singur la 20 de secunde.</span>
    </div>

    @php
        $card = function ($a, $status, $compact = false) use ($consultUrl, $petUrl) {
            return view('filament.pages.partials.flow-card', ['a' => $a, 'status' => $status, 'compact' => $compact, 'consultUrl' => $consultUrl($a), 'petUrl' => $petUrl($a)])->render();
        };
    @endphp

    <div class="hv-flow">
        @foreach ($columns as $col)
            <section class="hv-flow-col hv-flow-col--{{ $col->value }}" aria-labelledby="col-{{ $col->value }}">
                <header><h3 id="col-{{ $col->value }}">{{ $col->label() }} <span>{{ $board[$col->value]->count() }}</span></h3><p>{{ $col->hint() }}</p></header>
                <div class="hv-flow-list">
                    @forelse ($board[$col->value] as $a)
                        {!! $card($a, $col) !!}
                        @if ($historyFor === $a->id)
                            <ol class="hv-flow-history">
                                @forelse ($history as $h)
                                    <li>{{ $h->created_at->format('d.m H:i') }} · {{ \App\Enums\FlowStatus::tryFrom($h->from_status)?->label() ?? '–' }} → <strong>{{ \App\Enums\FlowStatus::tryFrom($h->to_status)?->label() }}</strong> · {{ $h->user_name ?? 'automat' }}{{ $h->note ? ' · '.$h->note : '' }}</li>
                                @empty
                                    <li>Nicio mutare încă.</li>
                                @endforelse
                            </ol>
                        @endif
                    @empty
                        <p class="hv-flow-empty">Nimic aici.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>

    <section class="hv-card">
        <h3>Finalizate ({{ $done->count() }})</h3>
        <div class="hv-flow-grid">
            @forelse ($done as $a){!! $card($a, \App\Enums\FlowStatus::Done, true) !!}@empty<p class="hv-flow-empty">Nimic încă.</p>@endforelse
        </div>
    </section>
    @if ($cancelled->isNotEmpty())
        <section class="hv-card">
            <h3>Anulate ({{ $cancelled->count() }})</h3>
            <div class="hv-flow-grid">@foreach ($cancelled as $a){!! $card($a, \App\Enums\FlowStatus::Cancelled, true) !!}@endforeach</div>
        </section>
    @endif
</div>
</x-filament-panels::page>
