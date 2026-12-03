@extends('layouts.app')

{{--
    Modello "Vetrina prodotti": per chi vende. Stessi dati e stessi permessi del modello Essenziale
    (pages/companies/show), disegnati in altro modo. Gli stili stanno in css/tpl-vetrina.css,
    tutti dentro .tv, e il colore principale arriva dalla variabile --tv-accent.
--}}

@php
    use App\Support\PlanCapabilities;
    use App\Support\RichText;
    use App\Support\SiteTemplate;
    use App\Support\WorkingHours;

    $showBanner = $company->banner && $company->allows(PlanCapabilities::BANNER);
    $showLogo = $company->logo && $company->allows(PlanCapabilities::LOGO);
    $showcase = $company->allows(PlanCapabilities::SHOWCASE);
    $showContacts = $company->allows(PlanCapabilities::CONTACT_CARD);
    $canSell = $company->allows(PlanCapabilities::SHOP);
    $canReview = $company->allows(PlanCapabilities::REVIEWS);

    $showDescription = $company->company_description
        && ($company->allows(PlanCapabilities::DESCRIPTION) || $showcase);
    $hours = $showcase ? WorkingHours::normalize((array) $company->working_hours) : [];
    $status = WorkingHours::status($hours);
    $gallery = $company->allows(PlanCapabilities::GALLERY)
        ? array_values(array_filter((array) $company->offer_gallery))
        : [];

    // Nei dati importati i campi vuoti a volte valgono "-": si trattano come assenti.
    $filled = fn ($value) => trim((string) $value, " \t-–—./") === '' ? null : trim((string) $value);

    $address = $showContacts ? $filled($company->address) : null;
    $phone = $showContacts ? $filled($company->phone) : null;
    $email = $showContacts ? $filled($company->email) : null;
    $website = $showContacts ? $filled($company->website) : null;
    $websiteUrl = $website && ! preg_match('#^https?://#i', $website) ? 'https://'.$website : $website;
    $place = collect([$filled($company->city), $filled($company->region)])->filter()->unique()->implode(', ');

    $hasMap = $company->latitude !== null && $company->longitude !== null && $showContacts;
    $point = $hasMap ? (float) $company->latitude.','.(float) $company->longitude : null;

    $reviewsCount = (int) ($company->reviews_count ?? 0);
    $rating = round((float) $company->reviews_avg_rating, 1);
    $canWrite = (bool) $email;
    $hasProducts = $canSell && $products && $products->total();

    // Dalla descrizione: il testo semplice, per l'introduzione sotto il nome e per i motori di ricerca.
    $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $company->company_description), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $lead = $showDescription && $plain !== '' ? \Illuminate\Support\Str::limit($plain, 170) : null;

    // La recensione piu' recente con almeno quattro stelle e un commento vero, per la fascia scura.
    $quote = $canReview ? $reviews->first(fn ($review) => $review->rating >= 4 && mb_strlen(trim((string) $review->comment)) >= 20) : null;

    $accentText = SiteTemplate::onColor($accent);
    $firstImage = $showBanner ? asset('storage/'.$company->banner) : ($gallery ? asset('storage/'.\App\Support\Images\ImageStore::thumb($gallery[0])) : null);
    $storyImage = $gallery ? asset('storage/'.\App\Support\Images\ImageStore::thumb($gallery[count($gallery) > 1 ? 1 : 0])) : null;

    $seoCity = $filled($company->city);
    $seoCategory = $company->category?->name;
    $seoWhere = $seoCity ? ' a '.$seoCity : '';
    $seoTitle = $company->name.($seoCategory ? ' · '.$seoCategory.$seoWhere : ($seoCity ? ' · '.$seoCity : ''));
    $seoTitle = \Illuminate\Support\Str::limit($seoTitle, 52, '').' | '.$tenant->brandName();
    $seoDescription = \Illuminate\Support\Str::limit(
        $plain !== ''
            ? $plain
            : $company->name.($seoCategory ? ', '.mb_strtolower($seoCategory) : '').$seoWhere.'. Indirizzo, contatti e informazioni su '.$tenant->brandName().'.',
        155
    );

    $schema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => $schemaType,
        'name' => $company->name,
        'description' => $plain !== '' ? \Illuminate\Support\Str::limit($plain, 300) : null,
        'url' => route('companies.show', $company->slug),
        'image' => $showLogo ? asset('storage/'.$company->logo) : null,
        'telephone' => $phone,
        'email' => $email,
        'address' => array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $address,
            'addressLocality' => $filled($company->city),
            'addressRegion' => $filled($company->region),
            'addressCountry' => 'IT',
        ]),
        'geo' => $hasMap ? [
            '@type' => 'GeoCoordinates',
            'latitude' => (float) $company->latitude,
            'longitude' => (float) $company->longitude,
        ] : null,
        'openingHoursSpecification' => collect($hours)->map(fn ($slot, $day) => [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => "https://schema.org/$day",
            'opens' => $slot['start'],
            'closes' => $slot['end'],
        ])->values()->all() ?: null,
        'aggregateRating' => $canReview && $reviewsCount ? [
            '@type' => 'AggregateRating',
            'ratingValue' => $rating,
            'reviewCount' => $reviewsCount,
        ] : null,
    ]);
@endphp

@section('title', $seoTitle)
@section('meta_description', $seoDescription)
@if ($noindex)
    @section('robots', 'noindex,follow')
@endif

@push('styles')
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,500;0,9..144,700;1,9..144,500&display=swap" rel="stylesheet">
    @if ($hasProducts)
        <link rel="stylesheet" href="{{ asset('css/shop.css') }}?v={{ filemtime(public_path('css/shop.css')) }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/tpl-vetrina.css') }}?v={{ filemtime(public_path('css/tpl-vetrina.css')) }}">
    @if ($hasMap)
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}?v=1.9.4">
    @endif
@endpush

@push('scripts')
    @if ($hasMap)
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}?v=1.9.4" defer></script>
        <script src="{{ asset('js/maps.js') }}?v={{ filemtime(public_path('js/maps.js')) }}" defer></script>
    @endif
@endpush

@section('content')
    <article class="tv" style="--tv-accent: {{ $accent }}; --tv-on-accent: {{ $accentText }};">

        {{-- Apertura ------------------------------------------------------ --}}
        <header class="tv-hero">
            <div class="tv-hero__text">
                @if ($eyebrow = collect([$seoCategory, $place])->filter()->implode(' · '))
                    <p class="tv-eyebrow">{{ $eyebrow }}</p>
                @endif

                <h1 class="tv-hero__title">{{ $company->name }}</h1>

                @if ($lead)
                    <p class="tv-hero__lead">{{ $lead }}</p>
                @endif

                <div class="tv-hero__actions">
                    @if ($hasProducts)
                        <a class="tv-btn tv-btn--solid" href="#prodotti">Scopri i prodotti</a>
                    @elseif ($canWrite)
                        <a class="tv-btn tv-btn--solid" href="#contatti">Contattaci</a>
                    @endif
                    @if ($phone)
                        <a class="tv-link" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a>
                    @elseif ($hasProducts && $canWrite)
                        <a class="tv-link" href="#contatti">Scrivici →</a>
                    @endif
                </div>

                @if ($canReview && $reviewsCount || $hours)
                    <p class="tv-hero__meta">
                        @if ($canReview && $reviewsCount)
                            <span><x-rating :value="$rating" /> {{ trans_choice(':count recensione|:count recensioni', $reviewsCount, ['count' => $reviewsCount]) }}</span>
                        @endif
                        @if ($hours)
                            <span class="tv-open @unless ($status['open']) tv-open--closed @endunless">{{ $status['open'] ? 'Aperto adesso' : 'Chiuso adesso' }}</span>
                        @endif
                    </p>
                @endif
            </div>

            <div class="tv-hero__media">
                <div class="tv-arch @unless ($firstImage) tv-arch--plain @endunless"
                     @if ($firstImage) style="background-image: url('{{ $firstImage }}')" @endif>
                    @unless ($firstImage)
                        <span aria-hidden="true">{{ mb_strtoupper(mb_substr($company->name, 0, 1)) }}</span>
                    @endunless
                </div>
                @if ($showLogo)
                    <span class="tv-hero__logo" style="background-image: url('{{ asset('storage/'.\App\Support\Images\ImageStore::thumb($company->logo)) }}')"
                          role="img" aria-label="{{ $company->name }}"></span>
                @endif
            </div>
        </header>

        {{-- Prodotti ------------------------------------------------------ --}}
        @if ($hasProducts)
            <section class="tv-section" id="prodotti" aria-labelledby="prodotti-titolo">
                <div class="tv-wrap">
                    <div class="tv-section__head">
                        <div>
                            <p class="tv-eyebrow">Il catalogo</p>
                            <h2 id="prodotti-titolo">{{ __('site.nav_products') }}</h2>
                        </div>
                        <a class="tv-link" href="{{ route('products.index') }}">Vedi tutto →</a>
                    </div>

                    <div class="ksm-shop__grid tv-grid" data-cols="4">
                        @foreach ($products as $product)
                            <x-product-card :product="$product" :storefront="true" />
                        @endforeach
                    </div>

                    @if ($products->hasPages())
                        <div class="tv-pages">{{ $products->links() }}</div>
                    @endif
                </div>
            </section>
        @endif

        {{-- Chi siamo ----------------------------------------------------- --}}
        @if ($showDescription)
            <section class="tv-section tv-section--sand" id="chi-siamo" aria-labelledby="chi-siamo-titolo">
                <div class="tv-wrap tv-story @unless ($storyImage) tv-story--solo @endunless">
                    @if ($storyImage)
                        <div class="tv-arch tv-arch--story" style="background-image: url('{{ $storyImage }}')" role="img" aria-label="{{ $company->name }}"></div>
                    @endif
                    <div>
                        <p class="tv-eyebrow">Chi siamo</p>
                        <h2 id="chi-siamo-titolo">{{ $company->name }}</h2>
                        <div class="ksm-richtext tv-richtext">{{ RichText::render($company->company_description) }}</div>
                    </div>
                </div>
            </section>
        @endif

        {{-- Galleria ------------------------------------------------------ --}}
        @if (count($gallery) > 1)
            <section class="tv-section" id="galleria" aria-labelledby="galleria-titolo">
                <div class="tv-wrap">
                    <h2 id="galleria-titolo">Galleria</h2>
                    <ul class="tv-gallery">
                        @foreach ($gallery as $path)
                            <li>
                                <a href="{{ asset('storage/'.$path) }}" target="_blank" rel="noopener">
                                    <img src="{{ asset('storage/'.\App\Support\Images\ImageStore::thumb($path)) }}" loading="lazy"
                                         alt="{{ $company->name }}, foto {{ $loop->iteration }}">
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        {{-- Recensioni ---------------------------------------------------- --}}
        @if ($canReview)
            <section class="tv-section tv-section--dark" id="recensioni" aria-labelledby="recensioni-titolo">
                <div class="tv-wrap">
                    @if ($quote)
                        <figure class="tv-quote">
                            <x-rating :value="$quote->rating" />
                            <blockquote>«{{ trim($quote->comment) }}»</blockquote>
                            <figcaption>{{ $quote->name }}</figcaption>
                        </figure>
                    @endif

                    <h2 id="recensioni-titolo">Recensioni</h2>

                    <div class="tv-score">
                        <span class="tv-score__num">{{ number_format($rating, 1, ',', '') }}</span>
                        <span>
                            <x-rating :value="$rating" />
                            <span>{{ trans_choice('su :count recensione|su :count recensioni', $reviewsCount, ['count' => $reviewsCount]) }}</span>
                        </span>
                    </div>

                    @if ($reviews->isNotEmpty())
                        <div class="tv-reviews">
                            @foreach ($reviews as $review)
                                <article class="tv-review">
                                    <header>
                                        <strong>{{ $review->name }}</strong>
                                        <time datetime="{{ $review->created_at?->toDateString() }}">{{ $review->created_at?->format('d/m/Y') }}</time>
                                    </header>
                                    <x-rating :value="$review->rating" />
                                    <p>{{ $review->comment }}</p>
                                </article>
                            @endforeach
                        </div>
                    @else
                        <p class="tv-muted">Nessuna recensione: puoi essere il primo.</p>
                    @endif

                    <form class="tv-form tv-form--inline" method="POST" action="{{ route('companies.reviews.store', $company->slug) }}">
                        @csrf
                        <div class="tv-field">
                            <label for="name">Nome</label>
                            <input id="name" name="name" required value="{{ old('name') }}">
                        </div>
                        <div class="tv-field">
                            <label for="rating">Voto</label>
                            <select id="rating" name="rating" required>
                                @for ($i = 5; $i >= 1; $i--)
                                    <option value="{{ $i }}" @selected(old('rating') == $i)>{{ $i }}</option>
                                @endfor
                            </select>
                        </div>
                        <div class="tv-field tv-field--wide">
                            <label for="comment">Commento</label>
                            <textarea id="comment" name="comment" rows="3" required>{{ old('comment') }}</textarea>
                        </div>
                        <button class="tv-btn tv-btn--solid" type="submit">Pubblica</button>
                    </form>
                </div>
            </section>
        @endif

        {{-- Contatti ------------------------------------------------------ --}}
        @if ($canWrite || $address || $phone || $hours || $hasMap)
            <section class="tv-section" id="contatti" aria-labelledby="contatti-titolo">
                <div class="tv-wrap tv-contact">
                    <div>
                        <p class="tv-eyebrow">Contatti</p>
                        <h2 id="contatti-titolo">Vieni a trovarci, o scrivici.</h2>

                        <ul class="tv-contacts">
                            @if ($address)
                                <li><x-icon name="pin" :size="18" /><span>{{ $address }}@if ($place !== '')<br>{{ $place }}@endif</span></li>
                            @endif
                            @if ($phone)
                                <li><x-icon name="phone" :size="18" /><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a></li>
                            @endif
                            @if ($email)
                                <li><x-icon name="mail" :size="18" /><a href="mailto:{{ $email }}">{{ $email }}</a></li>
                            @endif
                            @if ($websiteUrl)
                                <li><x-icon name="globe" :size="18" /><a href="{{ $websiteUrl }}" target="_blank" rel="noopener nofollow">{{ rtrim(preg_replace('#^https?://(www\.)?#i', '', $websiteUrl), '/') }}</a></li>
                            @endif
                        </ul>

                        @if ($hours)
                            <table class="tv-hours" aria-label="Orari di apertura">
                                <tbody>
                                @foreach (WorkingHours::DAYS as $day => $label)
                                    <tr @class(['is-today' => $day === $status['day']])>
                                        <th scope="row">{{ $label }}</th>
                                        <td>{{ isset($hours[$day]) ? $hours[$day]['start'].' – '.$hours[$day]['end'] : 'Chiuso' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif

                        @if ($hasMap)
                            <div class="tv-map" data-company-map
                                 data-lat="{{ (float) $company->latitude }}" data-lng="{{ (float) $company->longitude }}"
                                 data-name="{{ $company->name }}"
                                 data-tiles="{{ config('ksm.maps.tiles') }}" data-attribution="{{ config('ksm.maps.attribution') }}"></div>
                            <p class="tv-muted">
                                <a href="https://www.openstreetmap.org/directions?route=%3B{{ urlencode($point) }}" target="_blank" rel="noopener">Indicazioni stradali</a>
                            </p>
                        @endif
                    </div>

                    @if ($canWrite)
                        <form class="tv-form" method="POST" action="{{ route('companies.contact', $company->slug) }}">
                            @csrf
                            <x-contact-guard />
                            <h3>Scrivi a {{ $company->name }}</h3>
                            <div class="tv-field">
                                <label for="contatto-nome">Nome</label>
                                <input id="contatto-nome" name="name" required value="{{ old('name') }}">
                            </div>
                            <div class="tv-field">
                                <label for="contatto-email">Email</label>
                                <input id="contatto-email" name="email" type="email" required value="{{ old('email') }}">
                            </div>
                            <div class="tv-field">
                                <label for="contatto-telefono">Telefono</label>
                                <input id="contatto-telefono" name="phone" value="{{ old('phone') }}">
                            </div>
                            <div class="tv-field">
                                <label for="contatto-oggetto">Oggetto</label>
                                <input id="contatto-oggetto" name="subject" value="{{ old('subject') }}">
                            </div>
                            <div class="tv-field">
                                <label for="contatto-messaggio">Messaggio</label>
                                <textarea id="contatto-messaggio" name="message" rows="4" required>{{ old('message') }}</textarea>
                            </div>
                            <button class="tv-btn tv-btn--solid" type="submit">Invia messaggio</button>
                        </form>
                    @endif
                </div>
            </section>
        @endif

        {{-- Aziende simili: stessa categoria e stessa citta'. Linkano la scheda e la pagina categoria. --}}
        @if ($related->isNotEmpty())
            <section class="tv-section tv-section--sand" id="simili" aria-labelledby="simili-titolo">
                <div class="tv-wrap">
                    <h2 id="simili-titolo">{{ $seoCategory ?: __('site.nav_companies') }}@if ($seoCity) a {{ $seoCity }}@endif</h2>
                    <ul class="tv-related">
                        @foreach ($related as $other)
                            <li><a href="{{ route('companies.show', $other->slug) }}">{{ $other->name }}</a></li>
                        @endforeach
                    </ul>
                    @if ($landingUrls)
                        <p>
                            <a class="tv-link" href="{{ $landingUrls['place'] ?? $landingUrls['category'] }}">
                                {{ __('site.landing_see_page', ['category' => $seoCategory.($landingUrls['place'] ? ' a '.$seoCity : '')]) }}
                            </a>
                        </p>
                    @endif
                </div>
            </section>
        @endif
    </article>

    <script type="application/ld+json">@json($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>

    @php
        $crumbs = array_values(array_filter([
            ['name' => __('site.landing_home'), 'url' => route('home')],
            $tenant->isCompanySite() ? null : ['name' => __('site.nav_companies'), 'url' => route('companies.index')],
            $landingUrls ? ['name' => $seoCategory, 'url' => $landingUrls['category']] : null,
            ($landingUrls['place'] ?? null) ? ['name' => $seoCity, 'url' => $landingUrls['place']] : null,
            ['name' => $company->name, 'url' => route('companies.show', $company->slug)],
        ]));
        $breadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($crumbs)->map(fn (array $crumb, int $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'],
            ])->all(),
        ];
    @endphp
    <script type="application/ld+json">@json($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
@endsection
