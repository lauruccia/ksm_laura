@extends('layouts.app')
@php
    use App\Support\CompanyPagePresentation;
    use App\Support\RichText;
    use App\Support\SiteTemplate;
    use App\Support\WorkingHours;
    extract(CompanyPagePresentation::make($company, $tenant, $template), EXTR_SKIP);
    $companyPageLayout = true;
    $isPreview = $isPreview ?? false;
    $hasProducts = $products && $products->total() > 0;
    $contactTarget = $email ? '#contatti' : ($phone ? 'tel:'.preg_replace('/[^\d+]/', '', $phone) : null);
    $primaryTarget = $hasProducts ? '#prodotti' : ($contactTarget ?: ($pageSections ? '#attivita' : ($showDescription ? '#chi-siamo' : null)));
    $primaryLabel = $hasProducts ? 'Esplora i prodotti' : ($contactTarget ? $definition['action'] : ($pageSections ? 'Scopri le nostre attività' : 'Conosci '.$company->name));
    $navigation = array_filter([
        'chi-siamo' => $showDescription ? 'Chi siamo' : null,
        'attivita' => $pageSections ? $definition['sections'] : null,
        'prodotti' => $hasProducts ? 'Prodotti' : null,
        'galleria' => $gallery ? 'Galleria' : null,
        'orari' => $hours ? 'Orari' : null,
        'dove-siamo' => $hasMap ? 'Dove siamo' : null,
        'recensioni' => $canReview ? 'Recensioni' : null,
        'contatti' => $email ? 'Contatti' : null,
    ]);
    $seoCategory = $company->category?->name;
    $seoCity = trim((string) $company->city);
    $seoTitle = $company->name.($seoCategory ? ' · '.$seoCategory : '').($seoCity ? ' a '.$seoCity : '');
    $schema = array_filter([
        '@context' => 'https://schema.org', '@type' => $schemaType, 'name' => $company->name,
        'url' => $pageUrl, 'description' => $showDescription && $seoText !== '' ? \Illuminate\Support\Str::limit($seoText, 300) : null,
        'image' => $heroImage ?: $companyLogoUrl, 'telephone' => $phone, 'email' => $email,
        'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $address, 'addressLocality' => $company->city, 'addressRegion' => $company->region, 'addressCountry' => 'IT']),
        'geo' => $hasMap ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $company->latitude, 'longitude' => (float) $company->longitude] : null,
        'openingHoursSpecification' => collect($hours)->map(fn ($slot, $day) => ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => "https://schema.org/$day", 'opens' => $slot['start'], 'closes' => $slot['end']])->values()->all() ?: null,
        'aggregateRating' => $canReview && $company->reviews_count ? ['@type' => 'AggregateRating', 'ratingValue' => round((float) $company->reviews_avg_rating, 1), 'reviewCount' => $company->reviews_count] : null,
    ]);
@endphp
@section('title', $seoTitle)
@section('canonical', $pageUrl)
@section('meta_description', \Illuminate\Support\Str::limit($seoText ?: $seoTitle, 155))
@if ($noindex || $isPreview)
    @section('robots', 'noindex,follow')
@endif
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/company-templates.css') }}?v={{ filemtime(public_path('css/company-templates.css')) }}">
    @if ($hasProducts)<link rel="stylesheet" href="{{ asset('css/shop.css') }}?v={{ filemtime(public_path('css/shop.css')) }}">@endif
    @if ($hasMap)<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}?v=1.9.4">@endif
@endpush
@push('scripts')
    <script src="{{ asset('js/company.js') }}?v={{ filemtime(public_path('js/company.js')) }}" defer></script>
    <script src="{{ asset('js/company-page.js') }}?v={{ filemtime(public_path('js/company-page.js')) }}" defer></script>
    @if ($hasMap)
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}?v=1.9.4" defer></script>
        <script src="{{ asset('js/maps.js') }}?v={{ filemtime(public_path('js/maps.js')) }}" defer></script>
    @endif
@endpush
@section('content')
<article class="cp cp--{{ $template }}" data-minisite data-company-page @if ($isPreview) data-preview @endif style="--cp-accent: {{ $accent }}; --cp-on-accent: {{ SiteTemplate::onColor($accent) }};">
    @if ($isPreview)<p class="cp-preview-notice">Anteprima non salvata · i moduli non inviano messaggi.</p>@endif
    @unless ($tenant->isCompanySite())
        <div class="cp-breadcrumbs ksm-container"><a href="{{ route('companies.index') }}">Aziende</a>
            @if ($landingUrls)<span>/</span><a href="{{ $landingUrls['category'] }}">{{ $seoCategory }}</a>@endif
            <span>/</span><span>{{ $company->name }}</span>
        </div>
    @endunless
    <header class="cp-header">
        <div class="ksm-container cp-header__inner">
            <a class="cp-brand" href="{{ $pageUrl }}">
                @if ($companyLogoUrl)<img src="{{ $companyLogoUrl }}" alt="Logo {{ $company->name }}">@endif
                <span><strong>{{ $company->name }}</strong>@if ($seoCategory)<small>{{ $seoCategory }}</small>@endif</span>
            </a>
            @if ($navigation)
                <nav aria-label="Sezioni di {{ $company->name }}" data-minisite-nav>
                    @foreach ($navigation as $id => $label)<a href="#{{ $id }}">{{ $label }}</a>@endforeach
                </nav>
            @endif
            @if ($company->allows(\App\Support\PlanCapabilities::SHOP) && ! $isPreview)<a class="cp-button" href="{{ route('cart.index') }}" aria-label="{{ __('site.cart') }} ({{ $cartCount ?? 0 }})">{{ __('site.cart') }} ({{ $cartCount ?? 0 }})</a>@endif
            @if ($contactTarget)<a class="cp-button cp-button--primary" href="{{ $contactTarget }}">Contattaci</a>@endif
        </div>
    </header>
    <div class="cp-hero @unless ($heroImage) cp-hero--plain @endunless">
        <div class="cp-hero__copy">
            @if ($seoCategory || $place)<p class="cp-eyebrow">{{ collect([$seoCategory, $place])->filter()->implode(' · ') }}</p>@endif
            <h1>{{ $headline }}</h1>
            @if ($lead)<p class="cp-hero__lead">{{ $lead }}</p>@endif
            <div class="cp-actions">
                @if ($primaryTarget)<a class="cp-button cp-button--primary" href="{{ $primaryTarget }}">{{ $primaryLabel }}</a>@endif
                @if ($showDescription && $primaryTarget !== '#chi-siamo')<a class="cp-text-link" href="#chi-siamo">Conosci {{ $company->name }}</a>@endif
            </div>
            @if ($hours)<p class="cp-opening">{{ $status['open'] ? 'Aperto adesso' : 'Chiuso adesso' }} · <a href="#orari">Consulta gli orari</a></p>@endif
        </div>
        @if ($template === 'metodo' && $contactTarget)
            <aside class="cp-consultation"><p class="cp-eyebrow">Un primo confronto</p><h2>Partiamo dalle tue esigenze.</h2>
                @if ($lead)<p>{{ $lead }}</p>@endif
                <a class="cp-button cp-button--primary" href="{{ $contactTarget }}">{{ $definition['action'] }}</a>
            </aside>
        @elseif ($heroImage)
            <figure class="cp-hero__image"><img src="{{ $heroImage }}" alt="{{ $company->name }}" fetchpriority="high"></figure>
        @else
            <div class="cp-hero__identity" aria-hidden="true"><span>{{ mb_strtoupper(mb_substr($company->name, 0, 2)) }}</span></div>
        @endif
    </div>
    <div class="ksm-container cp-body">
        @if ($pageSections)
            <section class="cp-section cp-offer" id="attivita" aria-labelledby="attivita-titolo">
                <p class="cp-eyebrow">{{ $company->name }}</p><h2 id="attivita-titolo">{{ $definition['sections'] }}</h2>
                @include('pages.companies.templates.partials.blocks')
            </section>
        @endif
        @if ($hasProducts)
            <section class="cp-section cp-products" id="prodotti" aria-labelledby="prodotti-titolo">
                <header class="cp-section-head"><div><p class="cp-eyebrow">Da scegliere e conoscere</p><h2 id="prodotti-titolo">I nostri prodotti</h2></div></header>
                <div class="ksm-shop__grid" data-cols="3">
                    @foreach ($products as $product)<x-product-card :product="$product" :storefront="true" />@endforeach
                </div>
                @if ($products->hasPages())<div class="cp-pagination">{{ $products->links() }}</div>@endif
            </section>
        @endif
        @if ($showDescription)
            <section class="cp-section cp-story" id="chi-siamo" aria-labelledby="chi-siamo-titolo">
                <div><p class="cp-eyebrow">Conosci {{ $company->name }}</p><h2 id="chi-siamo-titolo">Chi siamo</h2></div>
                <div class="ksm-richtext">{{ RichText::render($company->company_description) }}</div>
            </section>
        @endif
        @if ($gallery)
            <section class="cp-section cp-gallery" id="galleria" aria-labelledby="galleria-titolo">
                <p class="cp-eyebrow">La nostra attività, da vicino</p><h2 id="galleria-titolo">{{ $definition['gallery'] }}</h2>
                <ul data-gallery>
                    @foreach ($gallery as $path)
                        <li><a href="{{ asset('storage/'.$path) }}" target="_blank" rel="noopener"><img loading="lazy" src="{{ asset('storage/'.\App\Support\Images\ImageStore::thumb($path)) }}" alt="{{ $company->name }}, foto {{ $loop->iteration }}"></a></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($phone || $email || $address || $websiteUrl || $hours || $hasMap)
            @include('pages.companies.templates.partials.contacts')
        @endif
        @if ($canReview)
            @include('pages.companies.templates.partials.reviews')
        @endif
        @if (! $tenant->isCompanySite() && $related->isNotEmpty())
            <section class="cp-section cp-related" aria-labelledby="aziende-simili"><h2 id="aziende-simili">Altre aziende del territorio</h2>
                <ul>@foreach ($related as $other)<li><a href="{{ route('companies.show', $other->slug) }}">{{ $other->name }}</a></li>@endforeach</ul>
                @if ($landingUrls)<a href="{{ $landingUrls['place'] ?? $landingUrls['category'] }}">Esplora {{ $seoCategory }}@if ($seoCity) a {{ $seoCity }}@endif</a>@endif
            </section>
        @endif
    </div>
</article>
<script type="application/ld+json">@json($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
@php
    $crumbs = [['name' => $tenant->brandName(), 'url' => route('home')]];
    if (! $tenant->isCompanySite()) {
        $crumbs[] = ['name' => 'Aziende', 'url' => route('companies.index')];
        $crumbs[] = ['name' => $company->name, 'url' => $pageUrl];
    }
    $breadcrumbSchema = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => collect($crumbs)->map(fn ($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['name'], 'item' => $c['url']])->all()];
@endphp
<script type="application/ld+json">@json($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
@endsection
