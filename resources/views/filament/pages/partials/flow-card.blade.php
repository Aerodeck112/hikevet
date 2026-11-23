<article @class(['hv-flow-card', 'hv-flow-card--compact' => $compact])>
    <p class="hv-flow-top">
        <strong class="hv-flow-time">{{ $a->starts_at->format('H:i') }}</strong>
        @if ($a->doctor)<span class="hv-flow-doc">{{ $a->doctor->name }}</span>@endif
    </p>
    <p class="hv-flow-pet">
        @if ($petUrl)<a href="{{ $petUrl }}" class="hv-link">{{ $a->pet_name ?: $a->pet?->name ?: 'Pacient' }}</a>@else{{ $a->pet_name ?: 'Pacient nespecificat' }}@endif
        @if ($a->pet_species)<span class="hv-muted">({{ mb_strtolower($a->pet_species) }})</span>@endif
    </p>
    <p class="hv-flow-owner">{{ $a->client_name }}@if ($a->client_phone && $a->client_phone !== '-') · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $a->client_phone) }}" class="hv-link">{{ $a->client_phone }}</a>@endif</p>
    @if (! $compact && $a->notes)<p class="hv-flow-notes">{{ \Illuminate\Support\Str::limit($a->notes, 140) }}</p>@endif
    <div class="hv-flow-actions">
        @if ($consultUrl && $status !== \App\Enums\FlowStatus::Cancelled)
            <a href="{{ $consultUrl }}" class="hv-flow-btn hv-flow-btn--main">{{ $a->consultation ? 'Vezi consultația' : 'Începe consultația' }}</a>
        @endif
        @foreach ($status->nextSteps() as $next)
            <button type="button" wire:click="move({{ $a->id }}, '{{ $next->value }}')" class="hv-flow-btn hv-flow-btn--{{ $next->value }}">{{ match ($next) { \App\Enums\FlowStatus::Scheduled => 'Programat', \App\Enums\FlowStatus::Waiting => 'A sosit', \App\Enums\FlowStatus::InRoom => 'În cabinet', \App\Enums\FlowStatus::ToCollect => 'De încasat', \App\Enums\FlowStatus::Done => $status === \App\Enums\FlowStatus::InRoom ? 'Finalizat fără încasare' : 'Încasat', \App\Enums\FlowStatus::Cancelled => 'Anulat' } }}</button>
        @endforeach
        @if ($status !== \App\Enums\FlowStatus::Scheduled)
            <button type="button" wire:click="resetFlow({{ $a->id }})" class="hv-flow-btn" title="Înapoi la Programări">Reset</button>
        @endif
        <button type="button" wire:click="toggleHistory({{ $a->id }})" class="hv-flow-btn hv-flow-btn--ghost">Istoric</button>
    </div>
</article>
