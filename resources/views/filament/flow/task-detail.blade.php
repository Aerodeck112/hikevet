@php
    /** @var \App\Models\ClinicTask $task */
    $task = $getRecord()->loadMissing(['events.user', 'visit', 'assignee', 'validator', 'participants', 'service', 'room']);
    $t = $task->timings();
@endphp
<div class="hv-task-detail">
    <dl class="hv-task-grid">
        <div><dt>Pacient</dt><dd>{{ $task->subjectLabel() }}</dd></div>
        <div><dt>Stare</dt><dd>{{ $task->status->label() }}@if ($task->version > 1) · versiunea {{ $task->version }}@endif</dd></div>
        <div><dt>Responsabil</dt><dd>{{ $task->assignee?->name ?? 'nepreluată' }}@if ($task->participants->isNotEmpty()) · cu {{ $task->participants->pluck('name')->implode(', ') }}@endif</dd></div>
        <div><dt>Încăpere</dt><dd>{{ $task->room?->name ?? '–' }}</dd></div>
        @if ($task->service)<div><dt>Serviciu</dt><dd>{{ $task->service->name }}</dd></div>@endif
        @if ($task->validator)<div><dt>Validată de</dt><dd>{{ $task->validator->name }}, {{ $task->validated_at?->format('d.m H:i') }}</dd></div>@endif
    </dl>
    <dl class="hv-task-times">
        <div><dt>Până la preluare</dt><dd>{{ \App\Models\ClinicTask::duration($t['claim']) }}</dd></div>
        <div><dt>Preluare → începere</dt><dd>{{ \App\Models\ClinicTask::duration($t['wait']) }}</dd></div>
        <div><dt>Execuție</dt><dd>{{ \App\Models\ClinicTask::duration($t['work']) }}</dd></div>
        <div><dt>Total</dt><dd>{{ \App\Models\ClinicTask::duration($t['total']) }}</dd></div>
        <div><dt>Până la validare</dt><dd>{{ \App\Models\ClinicTask::duration($t['validation']) }}</dd></div>
    </dl>
    @if ($task->instructions)<p class="hv-task-instr">{{ $task->instructions }}</p>@endif
    @if (! empty($task->results))
        <h4>Rezultate (ultima versiune)</h4>
        <ul class="hv-task-results">
            @foreach ((array) $task->checklist as $item)
                @php $v = $task->results[$item['key']] ?? null; @endphp
                <li><span>{{ $item['label'] }}</span><b>{{ ($item['type'] ?? 'check') === 'check' ? ($v ? '✓' : '–') : (($v ?? '–').(! empty($item['unit']) ? ' '.$item['unit'] : '')) }}</b></li>
            @endforeach
        </ul>
    @endif
    @if ($task->notes)<p><b>Observații:</b> {{ $task->notes }}</p>@endif
    <h4>Istoric</h4>
    <ol class="hv-task-log">
        @foreach ($task->events as $e)
            <li>
                <time>{{ $e->created_at->format('d.m H:i:s') }}</time>
                <b>{{ $e->label() }}</b>
                @if ($e->user) · {{ $e->user->name }}@endif
                @if ($e->kind === 'done' && ! empty($e->data['version'])) · versiunea {{ $e->data['version'] }}@endif
                @if ($e->kind === 'transferred') · {{ $e->data['from'] ?? '–' }} → {{ $e->data['to'] ?? 'echipă' }}@endif
                @if (in_array($e->kind, ['alert', 'escalated', 'overdue'], true) && ! empty($e->data['users'])) · {{ count($e->data['users']) }} persoane@endif
                @if ($e->note)<div class="hv-task-note">{{ $e->note }}</div>@endif
            </li>
        @endforeach
    </ol>
</div>
