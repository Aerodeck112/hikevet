@extends('layouts.bare')

@section('content')
<section class="section--tight">
    <div class="wrap" style="max-width:560px">
        <div class="card">
            <h1 class="display h-md">Asociază tableta de recepție</h1>
            <p style="margin-top:1rem">În panoul de control, deschide <strong>CRM → Tableta de recepție</strong> și apasă <strong>Asociază o tabletă</strong>. Scrie aici codul de 6 cifre afișat acolo (e valabil 10 minute).</p>
            <form method="post" action="{{ url('/tableta/asociere') }}" novalidate>
                @csrf
                <div class="field">
                    <label for="p-code">Cod de asociere</label>
                    <input id="p-code" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off" required autofocus class="code-input" @error('code') aria-invalid="true" aria-describedby="p-code-e" @enderror>
                    @error('code')<span class="error" id="p-code-e">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="p-name">Numele tabletei <span class="hint">(opțional)</span></label>
                    <input id="p-name" name="name" maxlength="60" value="{{ old('name', 'Tableta recepție') }}">
                </div>
                <button class="btn btn-dark" type="submit" style="width:100%">Asociază tableta</button>
            </form>
            <p class="hint" style="margin-top:1rem">Tableta rămâne asociată până o deconectezi din panoul de control. Nu e nevoie de parolă pe tabletă.</p>
        </div>
    </div>
</section>
@endsection
