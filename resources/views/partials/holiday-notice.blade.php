{{-- Pop-up cu programul de sarbatori, din Setari clinica. Apare o data pe vizitator pentru fiecare versiune a programului. --}}
@if ($notice = \App\Support\ClinicHours::notice())
<div class="hv-notice no-print" x-data="hvNotice(@js($notice['key']))" x-show="open" x-cloak @keydown.escape.window="close()">
    <div class="hv-notice-backdrop" @click="close()" x-show="open" x-transition.opacity></div>
    <div @class(['hv-notice-box', 'hv-notice-box--image' => $notice['image']]) role="dialog" aria-modal="true" aria-labelledby="hv-notice-title" x-show="open" x-transition x-trap.noscroll="open">
        <button class="hv-notice-close" type="button" @click="close()" aria-label="{{ __('Închide') }}"><x-hv-icon name="close" width="20" height="20" /></button>
        @if ($notice['image'])
            <img class="hv-notice-img" src="{{ $notice['image'] }}" alt="" width="1080" height="1350">
            <div class="sr-only">
                <h2 id="hv-notice-title">{{ $notice['title'] }}</h2>
                <p>{{ $notice['period'] }}</p>
                @include('partials.notice-rows', ['notice' => $notice])
            </div>
        @else
            <div class="hv-notice-dog" aria-hidden="true">@include('partials.mascot-dog')</div>
            <p class="hv-notice-say" aria-hidden="true">{{ __('Sărbători fericite!') }}</p>
            <h2 id="hv-notice-title">{{ $notice['title'] }}</h2>
            <p class="hv-notice-period">{{ $notice['period'] }}</p>
            @include('partials.notice-rows', ['notice' => $notice])
            @if ($notice['usual'])
                <p class="hv-notice-usual">{{ __('Programul normal') }}: {{ collect($notice['usual'])->map(fn ($l) => $l['days'].' '.$l['time'])->implode(' · ') }}</p>
            @endif
        @endif
        <div class="hv-notice-actions">
            <button class="btn btn-primary" type="button" @click="close()">{{ __('Am înțeles') }}</button>
            <a class="btn btn-ghost" href="{{ $clinic['booking_url'] }}" @if (\App\Support\Booking::isExternal()) rel="noopener" @endif data-track="booking_click" @click="close()">{{ __('Programează-te') }}</a>
            @unless ($notice['image'])<div class="hv-notice-cat" aria-hidden="true">@include('partials.mascot-cat')</div>@endunless
        </div>
    </div>
</div>
@endif
