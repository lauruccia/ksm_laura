@extends('layouts.panel')
@section('title', 'Pagina azienda · KSM')
@section('role', 'Area azienda')
@section('nav')@include('vendor.nav')@endsection
@section('content')
<div class="ksm-panel__head"><div><h1>Pagina azienda</h1><p class="ksm-muted">La tua identità sul dominio aziendale e nella rete KSM.</p></div>
    @if ($company->hasPage())<a class="ksm-btn ksm-btn--ghost" href="{{ route('companies.show', $company->slug) }}" target="_blank" rel="noopener">Vedi la pagina pubblica</a>@endif
</div>
@include('partials.company-editor-assets')
<form class="ksm-formpage" method="POST" action="{{ route('vendor.profile.update') }}" enctype="multipart/form-data" data-company-editor @if ($company->hasPage()) data-preview-url="{{ route('vendor.profile.preview') }}" @endif>
    @csrf @method('PUT')
    <section class="ksm-box ksm-formpage__wide" data-editor-section="identita"><div class="ksm-box__head"><h2>Identità azienda</h2></div>
        <div class="ksm-formgrid ksm-formgrid--2">
            <div class="ksm-field"><label class="ksm-label" for="name">Nome azienda</label><input class="ksm-input" id="name" name="name" required value="{{ old('name', $company->name) }}">@error('name')<span class="ksm-error">{{ $message }}</span>@enderror</div>
            <div class="ksm-field"><label class="ksm-label" for="category_id">Categoria</label><select class="ksm-select" id="category_id" name="category_id"><option value="">Nessuna</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) old('category_id', $company->category_id) === (string) $category->id)>{{ $category->name }}</option>@endforeach</select></div>
        </div>
    </section>
    @include('partials.company-page-fields')
    <section class="ksm-box ksm-formpage__wide" data-editor-section="contatti"><div class="ksm-box__head"><h2>Contatti e posizione</h2></div>
        <div class="ksm-formgrid ksm-formgrid--2">@foreach (['phone' => 'Telefono', 'email' => 'Email pubblica', 'website' => 'Sito web', 'address' => 'Indirizzo', 'city' => 'Città'] as $field => $label)
            <div class="ksm-field"><label class="ksm-label" for="{{ $field }}">{{ $label }}</label><input class="ksm-input" id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : ($field === 'website' ? 'url' : 'text') }}" value="{{ old($field, $company->$field) }}">@error($field)<span class="ksm-error">{{ $message }}</span>@enderror</div>
        @endforeach
            <div class="ksm-field"><label class="ksm-label" for="region">Regione</label><select class="ksm-select" id="region" name="region"><option value="">Nessuna</option>@foreach (config('ksm.regions') as $region)<option value="{{ $region }}" @selected(old('region', $company->region) === $region)>{{ $region }}</option>@endforeach</select></div>
        </div>@include('partials.location-picker')
    </section>
    <section class="ksm-box ksm-formpage__wide" data-editor-section="immagini"><div class="ksm-box__head"><h2>Immagini</h2></div>
        @include('partials.image-editor-assets')
        <div class="ksm-formgrid ksm-formgrid--2">@foreach (['logo' => 'Logo', 'banner' => 'Immagine di copertina'] as $field => $label)
            <div class="ksm-field"><label class="ksm-label" for="{{ $field }}">{{ $label }}</label>@if ($company->$field)<img class="ksm-image-current" src="{{ asset('storage/'.$company->$field) }}" alt="{{ $label }} attuale">@endif
                <input class="ksm-input" id="{{ $field }}" name="{{ $field }}" type="file" accept="image/jpeg,image/png,image/webp" data-image-editor data-ratios="{{ $field === 'logo' ? '1:1,free' : '4:3,16:9,4:1,free' }}" data-max="{{ $field === 'logo' ? '800x800' : '2000x1200' }}">@error($field)<span class="ksm-error">{{ $message }}</span>@enderror
            </div>
        @endforeach</div>
        <label class="ksm-label" for="gallery">Galleria e immagini delle sezioni</label><input class="ksm-input" id="gallery" name="gallery[]" type="file" multiple accept="image/jpeg,image/png,image/webp">
        <p class="ksm-muted">Fino a 10 immagini. Le sezioni usano le foto nello stesso ordine della galleria.</p>
        <div class="ce-gallery">@foreach ((array) $company->offer_gallery as $path)<label><img src="{{ asset('storage/'.\App\Support\Images\ImageStore::thumb($path)) }}" alt="Foto della galleria"><span><input type="checkbox" name="remove_gallery[]" value="{{ $path }}" @checked(in_array($path, (array) old('remove_gallery', []), true))> Rimuovi</span></label>@endforeach</div>
        @error('gallery')<p class="ksm-error">{{ $message }}</p>@enderror @error('gallery.*')<p class="ksm-error">{{ $message }}</p>@enderror
    </section>
    <section class="ksm-box ksm-formpage__wide" data-editor-section="orari"><div class="ksm-box__head"><h2>Orari di apertura</h2></div><div class="ksm-hours">
        @foreach (\App\Support\WorkingHours::DAYS as $day => $label)<span>{{ $label }}</span><input class="ksm-input" type="time" name="working_hours[{{ $day }}][start]" aria-label="{{ $label }}, apertura" value="{{ old("working_hours.$day.start", $company->working_hours[$day]['start'] ?? '') }}"><input class="ksm-input" type="time" name="working_hours[{{ $day }}][end]" aria-label="{{ $label }}, chiusura" value="{{ old("working_hours.$day.end", $company->working_hours[$day]['end'] ?? '') }}">@error("working_hours.$day.start")<span class="ksm-error">{{ $message }}</span>@enderror @error("working_hours.$day.end")<span class="ksm-error">{{ $message }}</span>@enderror @endforeach
    </div><p class="ksm-muted">Lascia vuoti entrambi gli orari dei giorni di chiusura.</p></section>
    <section class="ksm-box ksm-formpage__wide" data-editor-section="gestione"><div class="ksm-box__head"><h2>Spedizioni</h2></div><div class="ksm-formgrid ksm-formgrid--2">
        @foreach (['base_shipping_rate' => 'Spedizione base (€)', 'per_kg_rate' => 'Costo per kg (€)'] as $field => $label)<div class="ksm-field"><label class="ksm-label" for="{{ $field }}">{{ $label }}</label><input class="ksm-input" id="{{ $field }}" name="{{ $field }}" type="number" step="0.01" min="0" value="{{ old($field, $company->$field) }}">@error($field)<span class="ksm-error">{{ $message }}</span>@enderror</div>@endforeach
    </div></section>
    <div class="ksm-savebar"><button class="ksm-btn ksm-btn--primary" type="submit">Salva le modifiche</button><span data-editor-status role="status" aria-live="polite"></span></div>
</form>
@endsection
