{{-- Ce verifica un client nou inainte sa se programeze: deschis azi, nota Google, parcare, in cat timp il sunam.
     Apare doar ce a completat clinica in Setari clinica. --}}
@php
    $items = [];
    if ($today = \App\Support\ClinicHours::todayLabel()) {
        $items[] = ['icon' => 'calendar', 'text' => $today, 'href' => site_url('/hikevet-contact/').'#program'];
    }
    if ($rating = trim((string) \App\Support\Settings::get('clinic.google_rating'))) {
        $items[] = ['star' => true, 'text' => __(':rating pe Google', ['rating' => str_replace('.', ',', $rating)]),
            'href' => 'https://www.google.com/maps/search/?api=1&query='.urlencode((string) \App\Support\Settings::get('clinic.maps_query'))];
    }
    if ($parking = trim((string) \App\Support\Settings::get('clinic.parking'))) {
        $items[] = ['icon' => 'car', 'text' => $parking];
    }
    if (($promise = trim((string) \App\Support\Settings::get('booking.callback_promise'))) && ! \App\Support\Booking::isExternal()) {
        $items[] = ['icon' => 'phone', 'text' => $promise];
    }
@endphp
@if ($items)
    <ul {{ $attributes->merge(['class' => 'clinic-facts']) }}>
        @foreach ($items as $item)
            <li>
                @if (! empty($item['star']))<span class="clinic-facts-star" aria-hidden="true">★</span>@else<x-hv-icon :name="$item['icon']" width="18" height="18" />@endif
                @if (! empty($item['href']))<a href="{{ $item['href'] }}" @if (str_starts_with($item['href'], 'https://www.google')) rel="noopener" @endif>{{ $item['text'] }}</a>@else<span>{{ $item['text'] }}</span>@endif
            </li>
        @endforeach
    </ul>
@endif
