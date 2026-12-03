@extends('layouts.app')

@section('title', 'Codice di sicurezza')

@section('content')
    <section class="ksm-section">
        <div class="ksm-container" style="max-width: 440px;">
            <form class="ksm-card" style="padding: 28px;" method="POST" action="{{ route('admin.two-factor.verify') }}">
                @csrf
                <h1 style="font-size: 1.4rem;">Codice di sicurezza</h1>
                <p class="ksm-muted">Inserisci il codice a 6 cifre della tua app di autenticazione, oppure un codice di recupero.</p>

                <div class="ksm-field">
                    <label class="ksm-label" for="code">Codice</label>
                    <input class="ksm-input" id="code" name="code" required autofocus autocomplete="one-time-code" inputmode="text">
                    @error('code')<span class="ksm-error">{{ $message }}</span>@enderror
                </div>

                <button class="ksm-btn ksm-btn--primary ksm-btn--block" type="submit">Conferma</button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="ksm-center" style="margin-top: 14px;">
                @csrf
                <button class="ksm-btn ksm-btn--ghost" type="submit">Esci</button>
            </form>
        </div>
    </section>
@endsection
