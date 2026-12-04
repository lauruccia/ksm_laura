<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @unless ($isPreview ?? false)
        @include('partials.google-tag')
    @endunless
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Statistiche visite: sigla della pagina vista, rimandata da analytics.js con la durata. --}}
    @if ($analyticsUid = request()->attributes->get(\App\Http\Middleware\TrackPageView::ATTRIBUTE))
        <meta name="ksm-pv" content="{{ $analyticsUid }}" data-url="{{ route('analytics.duration', [], false) }}">
    @endif

    @php
        // Sull'indirizzo principale di un dominio titolo e descrizione li decide il dominio.
        $seo = $tenant->content()->seo();
        $onEntry = request()->routeIs('home');
        // yieldContent restituisce testo gia' protetto: lo stesso si fa con i valori del dominio.
        $pageTitle = $onEntry && $seo['title'] ? e($seo['title']) : trim($__env->yieldContent('title', $tenant->brandName()));
        $pageDescription = $onEntry && $seo['description']
            ? e($seo['description'])
            : trim($__env->yieldContent('meta_description', match (true) {
                $tenant->isNetworkSite() => $seo['description'] ?? '',
                // Sul dominio di un'azienda la sua descrizione, mai quella di KSM.
                $tenant->isCompanySite() => \Illuminate\Support\Str::limit(trim(html_entity_decode(strip_tags((string) $tenant->company()->company_description))), 160),
                default => $settings->about ?? '',
            }));
    @endphp
    <title>{!! $pageTitle !!}</title>
    <meta name="description" content="{!! $pageDescription !!}">
    {{-- Indirizzo di riferimento: senza www (lo toglie RedirectWww), senza filtri e ordinamenti, con categoria e pagina. --}}
    <link rel="canonical" href="@yield('canonical', rtrim(url()->current().'?'.http_build_query(request()->only(['categoria', 'page'])), '?'))">
    @hasSection('robots')
        <meta name="robots" content="@yield('robots')">
    @endif

    @if ($tenant->isNetworkSite())
        <meta property="og:site_name" content="{{ $tenant->brandName() }}">
        <meta property="og:title" content="{!! $pageTitle !!}">
        <meta property="og:description" content="{!! $pageDescription !!}">
        <meta property="og:url" content="{{ url()->current() }}">
        @if ($seo['image'])
            <meta property="og:image" content="{{ $seo['image'] }}">
        @endif
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    {{-- Caveat serve solo alla scritta a mano delle aperture: la aggiungono home e vetrina (font-caveat). --}}
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('css/tokens.css') }}?v={{ filemtime(public_path('css/tokens.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/base.css') }}?v={{ filemtime(public_path('css/base.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/components.css') }}?v={{ filemtime(public_path('css/components.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/header.css') }}?v={{ filemtime(public_path('css/header.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sections.css') }}?v={{ filemtime(public_path('css/sections.css')) }}">
    @stack('styles')
    @include('partials.site-head')
</head>
<body>
    @unless (($companyPageLayout ?? false) && $tenant->isCompanySite())
        @include('partials.header')
    @endunless

    <main>
        @include('partials.flash')
        @yield('content')
    </main>

    @include('partials.footer')

    <script src="{{ asset('js/ksm.js') }}?v={{ filemtime(public_path('js/ksm.js')) }}" defer></script>
    <script src="{{ asset('js/ads.js') }}?v={{ filemtime(public_path('js/ads.js')) }}" defer></script>
    @if ($analyticsUid)
        <script src="{{ asset('js/analytics.js') }}?v={{ filemtime(public_path('js/analytics.js')) }}" defer></script>
    @endif
    @unless ($isPreview ?? false)
        @include('partials.consent-banner')
    @endunless
    @stack('scripts')
</body>
</html>
