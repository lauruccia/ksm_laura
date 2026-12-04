@php
    $siteTemplates = \App\Support\SiteTemplate::choices();
    $blocks = old('site_sections', $company->site_sections ?: [['title' => '', 'content' => '']]);
@endphp
<section class="ksm-box ksm-formpage__wide ce-content" data-editor-section="contenuti">
    <div class="ksm-box__head"><h2>Contenuti della pagina</h2></div>
    <div class="ksm-field"><label class="ksm-label" for="site_headline">Titolo di apertura</label>
        <input class="ksm-input" id="site_headline" name="site_headline" maxlength="180" value="{{ old('site_headline', $company->site_headline) }}" placeholder="{{ $company->name }}">
        <small class="ksm-muted">La frase principale del sito. Se vuota, viene mostrato il nome dell’azienda.</small>
        @error('site_headline')<span class="ksm-error">{{ $message }}</span>@enderror
    </div>
    <div class="ksm-field"><label class="ksm-label" for="site_intro">Introduzione breve</label>
        <textarea class="ksm-textarea" id="site_intro" name="site_intro" rows="3" maxlength="600">{{ old('site_intro', $company->site_intro) }}</textarea>
        <small class="ksm-muted">Presenta in poche righe ciò che offri. Se vuota, viene usato l’inizio della descrizione.</small>
        @error('site_intro')<span class="ksm-error">{{ $message }}</span>@enderror
    </div>
    <div class="ksm-field"><label class="ksm-label" for="company_description">Presentazione completa</label>
        <textarea class="ksm-textarea" id="company_description" name="company_description" data-richtext rows="12">{{ old('company_description', $company->company_description) }}</textarea>
        @include('partials.richtext-assets')
        @error('company_description')<span class="ksm-error">{{ $message }}</span>@enderror
    </div>
    <div class="ce-blocks-head"><div><h3>Attività, servizi e proposte</h3><p>Ogni sezione ha un titolo e un testo. Il modello ne cura l’impaginazione; le immagini seguono l’ordine della galleria.</p></div><button class="ksm-btn ksm-btn--ghost" type="button" data-add-company-block>Aggiungi sezione</button></div>
    @error('site_sections')<p class="ksm-error">{{ $message }}</p>@enderror
    <div data-company-blocks data-max="{{ \App\Support\CompanyPageInput::MAX_SECTIONS }}">
        @foreach ($blocks as $index => $block)@include('partials.company-page-block', ['blockIndex' => $index, 'blockValue' => $block])@endforeach
    </div>
    <template data-company-block-template>@include('partials.company-page-block', ['blockIndex' => '__INDEX__', 'blockValue' => ['title' => '', 'content' => '']])</template>
</section>
@if ($canChooseLayout ?? false)
<section class="ksm-box ksm-formpage__wide" data-editor-section="modello">
    <div class="ksm-box__head"><h2>Modello e identità visiva</h2></div>
    <div class="ksm-field"><label class="ksm-label" for="site_template">Modello del sito</label>
        <select class="ksm-select" id="site_template" name="site_template"><option value="">Automatico dalla categoria</option>
            @foreach ($siteTemplates as $key => $label)<option value="{{ $key }}" @selected(old('site_template', $company->site_template) === $key)>{{ $label }}</option>@endforeach
        </select><small class="ksm-muted">Automatico usa il modello della categoria o della sua categoria superiore. Una scelta qui vale solo per questa azienda.</small>
        @error('site_template')<span class="ksm-error">{{ $message }}</span>@enderror
    </div>
    @php($hasColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) old('site_color', $company->site_color)) === 1)
    <div class="ksm-field"><label class="ksm-label" for="site_color">Colore principale</label><div class="ce-color-row">
        <input id="site_color" name="site_color" type="color" value="{{ $hasColor ? old('site_color', $company->site_color) : \App\Support\SiteTemplate::color($company, \App\Support\SiteTemplate::for($company)) }}">
        <label><input type="checkbox" name="site_color_default" value="1" @checked(old('site_color_default', ! $hasColor))> Usa il colore del modello</label>
    </div>@error('site_color')<span class="ksm-error">{{ $message }}</span>@enderror</div>
    <div class="ce-model-gallery">@foreach (config('company-templates') as $key => $model)
        <button type="button" class="ce-model" data-choose-company-model="{{ $key }}" style="--ce-model-color: {{ $model['color'] }}"><span class="ce-model__drawing ce-model__drawing--{{ $key }}" aria-hidden="true"><i></i><i></i><i></i></span><strong>{{ $model['name'] }}</strong><small>{{ $model['category'] }}</small></button>
    @endforeach</div>
</section>
@endif
