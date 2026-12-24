{{-- Randurile programului de sarbatori (pop-up si pagina Contact). $notice = ClinicHours::notice() --}}
<ul class="notice-rows">
    @foreach ($notice['rows'] as $row)
        <li class="notice-row notice-row--{{ $row['status'] }}" @if ($row['today']) aria-current="date" @endif>
            <span class="notice-row-when">
                @if ($row['days'] !== '')<small>{{ $row['days'] }}@if ($row['today']) <em>{{ __('azi') }}</em>@endif</small>@endif
                <b>{{ $row['dates'] }}</b>
            </span>
            <span class="notice-row-hours">{{ $row['label'] }}</span>
        </li>
    @endforeach
</ul>
