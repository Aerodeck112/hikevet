@extends('layouts.site')

@section('content')
@include('site._head', ['title' => $service->name, 'scene' => $service->slug])
<section style="padding-bottom: var(--section)">
    <div class="wrap with-aside">
        <article class="prose">
            @if ($service->image)
                <figure class="service-photo"><x-img :src="$service->image" :alt="$service->name" sizes="(max-width: 880px) 92vw, 46vw" /></figure>
            @endif
            {!! $service->body !!}
        </article>
        <aside class="aside-card">
            <h2 class="h-sm">{{ __('Programează :service', ['service' => mb_strtolower($service->name)]) }}</h2>
            <p style="margin:.75rem 0 1.25rem">{{ __('Alege ziua și ora online sau sună-ne și stabilim împreună.') }}</p>
            <p><a class="btn btn-primary" style="width:100%" href="{{ \App\Support\Booking::isExternal() ? ($service->booking_url ?: $clinic['booking_url']) : $clinic['booking_url'].'?serviciu='.urlencode($service->slug) }}" data-track="booking_click">{{ __('Cere o programare') }}</a></p>
            <p><a class="btn btn-ghost" style="width:100%" href="tel:{{ preg_replace('/[^0-9+]/', '', $clinic['phone']) }}" data-track="phone_click"><x-hv-icon name="phone" width="18" height="18" /> {{ $clinic['phone'] }}</a></p>
            @if ($related->isNotEmpty())
                <h3 class="label" style="margin:1.75rem 0 .6rem">{{ __('Servicii apropiate') }}</h3>
                <ul style="list-style:none;padding:0;margin:0;display:grid;gap:.4rem">
                    @foreach ($related as $item)
                        <li><a href="{{ site_url($item->path()) }}">{{ $item->name }}</a></li>
                    @endforeach
                </ul>
            @endif
        </aside>
    </div>
</section>
@include('partials.subscription-band')
@endsection
