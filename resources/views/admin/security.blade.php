@extends('layouts.panel')

@section('title', 'Sicurezza · KSM')
@section('role', 'Amministrazione')
@section('crumb', 'Sicurezza')
@section('nav')@include('admin.nav')@endsection

@section('content')
    <div class="ksm-panel__head">
        <h1>Sicurezza dell'accesso</h1>
        <span class="ksm-badge">{{ $user->hasTwoFactor() ? 'Codice a tempo attivo' : 'Codice a tempo non attivo' }}</span>
    </div>

    @if ($recoveryCodes)
        <section class="ksm-box">
            <div class="ksm-box__head"><h2>Codici di recupero</h2></div>
            <p class="ksm-box__hint">Salvali adesso in un posto sicuro (gestore di password, non un file sul desktop). Ogni codice vale una volta sola e non verranno mostrati di nuovo. Servono se perdi il telefono.</p>
            <pre style="font-size: 1.05rem; line-height: 1.8; user-select: all;">@foreach ($recoveryCodes as $recovery){{ $recovery }}
@endforeach</pre>
        </section>
    @endif

    @if ($user->hasTwoFactor())
        <form class="ksm-formpage" method="POST" action="{{ route('admin.two-factor.disable') }}">
            @csrf
            <section class="ksm-box">
                <div class="ksm-box__head"><h2>Disattiva il codice a tempo</h2></div>
                @if ($required)
                    <p class="ksm-box__hint">Il codice a tempo e' obbligatorio per chi amministra: non si puo' disattivare.</p>
                @else
                    <p class="ksm-box__hint">Per disattivarlo servono la password e un codice (dell'app o di recupero).</p>
                    <div class="ksm-formgrid">
                        <div class="ksm-field">
                            <label class="ksm-label" for="password">Password</label>
                            <input class="ksm-input" id="password" name="password" type="password" autocomplete="current-password" required>
                            @error('password')<span class="ksm-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="ksm-field">
                            <label class="ksm-label" for="code">Codice</label>
                            <input class="ksm-input" id="code" name="code" autocomplete="one-time-code" required>
                            @error('code')<span class="ksm-error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <button class="ksm-btn ksm-btn--ghost" type="submit">Disattiva</button>
                @endif
            </section>
        </form>
    @else
        <form class="ksm-formpage" method="POST" action="{{ route('admin.two-factor.enable') }}">
            @csrf
            <section class="ksm-box">
                <div class="ksm-box__head"><h2>Attiva il codice a tempo</h2></div>
                <p class="ksm-box__hint">
                    1. Apri un'app di autenticazione (Google Authenticator, Microsoft Authenticator, Aegis, 1Password).<br>
                    2. Aggiungi un account scegliendo "Inserisci una chiave" e scrivi la chiave qui sotto (tipo: basato sul tempo).<br>
                    3. Scrivi qui il codice a 6 cifre che l'app mostra.
                </p>

                <div class="ksm-field">
                    <span class="ksm-label">Chiave</span>
                    <code style="font-size: 1.15rem; letter-spacing: .08em; user-select: all;">{{ implode(' ', str_split($secret, 4)) }}</code>
                    <small class="ksm-muted"><a href="{{ $uri }}">Aprila direttamente nell'app</a> (dal telefono)</small>
                </div>

                <div class="ksm-formgrid">
                    <div class="ksm-field">
                        <label class="ksm-label" for="code">Codice dell'app</label>
                        <input class="ksm-input" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required>
                        @error('code')<span class="ksm-error">{{ $message }}</span>@enderror
                    </div>
                </div>
                <button class="ksm-btn ksm-btn--primary" type="submit">Attiva</button>
            </section>
        </form>
    @endif
@endsection
