@extends('layouts.bare')

@section('content')
<section class="section--tight tb-contract">
    <div class="wrap" style="max-width:980px">
        <p class="tb-contract-top"><a class="btn btn-ghost btn-sm" href="{{ url('/tableta/') }}">Renunț și închid</a></p>
        @include('partials.configurator')
    </div>
</section>
@endsection
