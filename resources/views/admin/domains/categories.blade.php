@extends('layouts.panel')

@section('title', 'Assegna categorie ai domini · KSM')
@section('role', 'Amministrazione')
@section('nav')@include('admin.nav')@endsection

@section('content')
    <div class="ksm-listhead">
        <h1>Assegna categorie ai domini</h1>
        <span class="ksm-listhead__actions">
            <a class="ksm-btn ksm-btn--ghost ksm-btn--sm" href="{{ route('admin.domains.index') }}">Torna ai domini</a>
        </span>
    </div>

    <p class="ksm-muted">Scegli quali aziende e quali prodotti apre ogni dominio, senza aprire un modulo per volta. Le proposte si vedono in anteprima e si applicano solo dopo la tua conferma. I domini appena puntati da Nomi a dominio restano spenti finché non li accendi tu.</p>

    @if ($selection !== null)
        <form class="ksm-card" method="POST" action="{{ route('admin.domains.categories.chosen') }}" style="margin-bottom: 20px;" data-assign>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <h2 style="margin-top: 0;">Gli stessi valori a {{ number_format(count($selection), 0, ',', '.') }} {{ count($selection) === 1 ? 'dominio scelto' : 'domini scelti' }}</h2>
            <p class="ksm-muted">Quello che lasci vuoto non cambia sui domini. Le categorie scelte sostituiscono quelle di prima.</p>

            <div class="ksm-formgrid">
                <div class="ksm-field">
                    <span class="ksm-label">Categorie aziende</span>
                    <input class="ksm-input" type="search" placeholder="Cerca una categoria…" aria-label="Cerca tra le categorie aziende" data-check-search>
                    <div class="ksm-assign__checks">
                        @foreach ($companyCategories as $id => $label)
                            <label><input type="checkbox" name="company_category_ids[]" value="{{ $id }}" data-label="{{ $label }}" @checked(in_array($id, (array) old('company_category_ids', [])))> {{ $label }}</label>
                        @endforeach
                    </div>
                    @error('company_category_ids')<span class="ksm-error">{{ $message }}</span>@enderror
                </div>

                <div class="ksm-field">
                    <span class="ksm-label">Categorie prodotti</span>
                    <input class="ksm-input" type="search" placeholder="Cerca una categoria…" aria-label="Cerca tra le categorie prodotti" data-check-search>
                    <div class="ksm-assign__checks">
                        @foreach ($productCategories as $id => $label)
                            <label><input type="checkbox" name="product_category_ids[]" value="{{ $id }}" data-label="{{ $label }}" @checked(in_array($id, (array) old('product_category_ids', [])))> {{ $label }}</label>
                        @endforeach
                    </div>
                </div>

                <div class="ksm-field">
                    <label class="ksm-label" for="filter_place">Città o regione</label>
                    <input class="ksm-input" id="filter_place" name="filter_place" value="{{ old('filter_place') }}" placeholder="Lascia vuoto per non cambiarlo">
                    <label style="display: block; margin-top: 12px;">
                        <input type="checkbox" name="activate" value="1"> Accendi i domini che dopo questo hanno una categoria o un luogo
                    </label>
                </div>
            </div>

            <p><button class="ksm-btn ksm-btn--primary" type="submit">Assegna ai domini scelti</button>
                <a class="ksm-btn ksm-btn--ghost" href="{{ route('admin.domains.categories.suggest', ['s' => $token]) }}">Preferisco i suggerimenti dal nome</a></p>
        </form>
    @endif

    <section class="ksm-card" style="margin-bottom: 20px;">
        <h2 style="margin-top: 0;">Suggerimenti dal nome del dominio</h2>
        <p class="ksm-muted">KSM confronta il nome di ogni dominio con le categorie ("ristorantikosher.it" propone Ristoranti) e con regioni e città ("alberghipuglia.it" propone Puglia). Vedi le proposte in anteprima, le correggi e solo dopo si applicano.</p>
        <p>
            <a class="ksm-btn ksm-btn--primary" href="{{ route('admin.domains.categories.suggest', $token ? ['s' => $token] : []) }}">
                {{ $token ? 'Proponi per i domini scelti' : 'Proponi per i '.number_format($withoutCategory, 0, ',', '.').' domini senza categoria né luogo' }}
            </a>
        </p>
    </section>

    <form class="ksm-card" method="POST" action="{{ route('admin.domains.categories.csv') }}" enctype="multipart/form-data">
        @csrf
        <h2 style="margin-top: 0;">Da un CSV</h2>
        <p class="ksm-muted">Tre colonne separate da punto e virgola: <code>dominio;categoria;luogo</code>. La categoria è il nome (o il percorso "Madre › Figlia" se due si chiamano uguale) e vale per aziende e prodotti; più nomi si separano con "|", e <code>az:</code> o <code>pr:</code> davanti li limita a un lato. Il luogo è facoltativo. Il CSV delle proposte si scarica dall'anteprima, così lo correggi in un foglio e lo ricarichi qui.</p>

        <div class="ksm-formgrid">
            <div class="ksm-field ksm-field--wide">
                <label class="ksm-label" for="elenco">Righe</label>
                <textarea class="ksm-textarea" id="elenco" name="elenco" rows="8"
                          placeholder="pub.it;Pub&#10;alberghipuglia.it;Alberghi;Puglia&#10;pizzerie.it;az:Pizzerie|pr:Pizze;Roma">{{ old('elenco') }}</textarea>
                @error('elenco') <p class="ksm-error">{{ $message }}</p> @enderror
            </div>
            <div class="ksm-field">
                <label class="ksm-label" for="file">Oppure un file .csv o .txt</label>
                <input class="ksm-input" id="file" name="file" type="file" accept=".txt,.csv">
                @error('file') <p class="ksm-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <p><button class="ksm-btn ksm-btn--primary" type="submit">Vedi l'anteprima</button></p>
    </form>

    <style>
        .ksm-assign__checks { max-height: 260px; overflow: auto; border: 1px solid var(--ksm-border, #ddd); border-radius: 8px; padding: 8px 10px; margin-top: 6px; }
        .ksm-assign__checks label { display: block; padding: 2px 0; }
    </style>
    <script>
        (function () {
            Array.prototype.forEach.call(document.querySelectorAll('[data-check-search]'), function (search) {
                var labels = search.parentNode.querySelectorAll('.ksm-assign__checks label');
                search.addEventListener('input', function () {
                    var term = search.value.trim().toLowerCase();
                    Array.prototype.forEach.call(labels, function (label) {
                        var input = label.querySelector('input');
                        // Le categorie spuntate restano sempre in vista.
                        label.hidden = term !== '' && !input.checked && input.dataset.label.toLowerCase().indexOf(term) === -1;
                    });
                });
            });
        })();
    </script>
@endsection
