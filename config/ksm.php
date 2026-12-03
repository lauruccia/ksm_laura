<?php

return [

    /* Nome del marchio mostrato quando non si e' su un dominio azienda. */
    'brand_name' => env('KSM_BRAND_NAME', 'KSM'),

    /* Host che servono la piattaforma e non una vetrina. */
    'platform_hosts' => array_filter(explode(',', (string) env('KSM_PLATFORM_HOSTS', 'ksm.it,localhost,127.0.0.1'))),

    /*
     * Statistiche delle visite (amministrazione > Statistiche visite).
     * Senza cookie e senza dati personali: IP e User-Agent non si salvano.
     */
    'analytics' => [
        'enabled' => (bool) env('KSM_ANALYTICS', true),
        // Fuso con cui si decide il giorno e l'ora di una visita.
        'timezone' => env('KSM_ANALYTICS_TIMEZONE', 'Europe/Rome'),
        // Non contare chi ha attivo "Do Not Track" o Global Privacy Control.
        'respect_dnt' => (bool) env('KSM_ANALYTICS_RESPECT_DNT', true),
        // Dopo quanti giorni le visite si cancellano (giro notturno analytics:prune).
        'retention_days' => (int) env('KSM_ANALYTICS_RETENTION_DAYS', 400),
        // Per quanti minuti la pagina Statistiche riusa i numeri gia' calcolati (le query sulle visite sono pesanti). 0 = mai.
        'cache_minutes' => (int) env('KSM_ANALYTICS_CACHE_MINUTES', 15),
        // Non si contano le richieste senza l'intestazione Accept-Language, che ogni browser vero manda.
        'require_browser_headers' => (bool) env('KSM_ANALYTICS_REQUIRE_HEADERS', true),
        // Dopo quanti giorni si cancellano le visite "non umane" (nessun tempo di lettura o scansioni del sito); 0 = mai, restano fino a retention_days.
        'bot_retention_days' => (int) env('KSM_ANALYTICS_BOT_RETENTION_DAYS', 0),
        // Per il paese di chi visita: intestazioni messe da un servizio davanti al sito...
        'country_headers' => ['CF-IPCountry', 'CloudFront-Viewer-Country', 'X-Vercel-IP-Country', 'X-Country-Code'],
        // ...oppure un archivio .mmdb (DB-IP City Lite o MaxMind GeoLite2): da' anche regione e citta'.
        // Si carica a mano in storage/app/geoip o con `php artisan analytics:geo-update`.
        'geoip_database' => env('KSM_GEOIP_DATABASE', storage_path('app/geoip/dbip-city-lite.mmdb')),
        // Cookie anonimo per riconoscere chi torna dopo giorni: spento di default.
        // Accendendolo si salva un cookie sul dispositivo: valuta se serve il consenso.
        'returning_visitors' => (bool) env('KSM_ANALYTICS_RETURNING', false),
    ],

    /*
     * Scudo contro scansioni e traffico automatico (middleware BlockAbusiveRequests).
     * KSM_SHIELD=false lo spegne del tutto.
     */
    'shield' => [
        'enabled' => (bool) env('KSM_SHIELD', true),
        // Pagine al minuto da un solo IP prima di rispondere 429. 0 = nessun limite.
        'rate_per_minute' => (int) env('KSM_SHIELD_RATE', 120),
        // Dove si contano le richieste: a file, per non scrivere sul database a ogni pagina.
        'store' => env('KSM_SHIELD_STORE', 'file'),
    ],

    /*
     * Accesso all'amministrazione.
     *  - KSM_ADMIN_IPS: elenco di IP o intervalli (CIDR) separati da virgola che possono
     *    aprire /amministrazione. Vuoto = nessuna restrizione.
     *  - KSM_ADMIN_2FA=true: il codice a tempo diventa obbligatorio per chi amministra.
     */
    'admin' => [
        'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('KSM_ADMIN_IPS', ''))))),
        'require_2fa' => (bool) env('KSM_ADMIN_2FA', false),
    ],

    /* Lingue disponibili nel selettore di intestazione. */
    'locales' => [
        'it' => 'Italiano',
        'en' => 'English',
    ],

    /* Valuta di default del marketplace. */
    'currency' => env('KSM_CURRENCY', 'EUR'),

    // SEO: le schede delle aziende (/aziende/{slug}) si indicizzano solo su ksm.it e sui domini propri
    // delle aziende. Sui domini della rete restano visibili ma noindex e fuori dalla mappa, cosi' non
    // fanno concorrenza alla stessa scheda su ksm.it. Con false tornano indicizzabili.
    'seo' => [
        'noindex_network_company_pages' => env('KSM_NOINDEX_NETWORK_COMPANY_PAGES', true),
    ],

    /* Regioni italiane del filtro di ricerca, nell'ordine alfabetico mostrato. */
    'regions' => [
        'Abruzzo', 'Basilicata', 'Calabria', 'Campania', 'Emilia-Romagna',
        'Friuli-Venezia Giulia', 'Lazio', 'Liguria', 'Lombardia', 'Marche',
        'Molise', 'Piemonte', 'Puglia', 'Sardegna', 'Sicilia', 'Toscana',
        'Trentino-Alto Adige', 'Umbria', "Valle d'Aosta", 'Veneto',
    ],

    /*
     * Mappe OpenStreetMap. Le tessere pubbliche di openstreetmap.org vanno
     * bene per un traffico contenuto; con molte visite si passa a un
     * fornitore (MapTiler, Stadia...) cambiando solo questi valori.
     */
    'maps' => [
        'tiles' => env('KSM_MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('KSM_MAP_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'),
        'geocoder' => env('KSM_GEOCODER_URL', 'https://nominatim.openstreetmap.org/search'),
        // Nominatim chiede un contatto nelle richieste.
        'contact' => env('KSM_GEOCODER_CONTACT', 'info@ksm.it'),
    ],

    /* Il server della piattaforma: i domini dei clienti devono puntare qui. */
    'server' => [
        'ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('KSM_SERVER_IPS', ''))))),
        'cname' => env('KSM_SERVER_CNAME'),
        // Chi puo' chiedere se un dominio merita un certificato: il server web della stessa macchina.
        'tls_ask_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('KSM_TLS_ASK_IPS', '127.0.0.1,::1'))))),
        // Proxy davanti all'app (Caddy sulla stessa macchina): solo da loro valgono X-Forwarded-*.
        'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('KSM_TRUSTED_PROXIES', '127.0.0.1,::1'))))),
    ],

    /*
     * I server di Laura: servono a capire dove punta un dominio prima di
     * puntarlo a KSM (nome, IP e pannello WHM). "ksm" indica quello che
     * ospita l'app, se KSM_SERVER_IPS non e' impostato.
     */
    'servers' => [
        ['name' => 'Gruppo Kosmos', 'ip' => '86.107.33.88', 'whm' => 'https://gruppokosmos.it:2087/', 'ksm' => true],
        ['name' => 'KosmoPay', 'ip' => '86.107.37.22', 'whm' => 'https://kosmopay.it:2087/'],
        ['name' => 'Kosmolab', 'ip' => '86.107.37.50', 'whm' => 'https://whm.kosmolab.it/'],
        ['name' => 'SupportHost (stella)', 'ip' => '5.9.104.78', 'whm' => 'https://stella.svrsh.com:2087/'],
    ],

    /*
     * "Il dominio e' ancora nostro?": se il registrar o i nameserver contengono una
     * di queste parole, o l'IP e' di uno dei server qui sopra, il dominio e' tuo.
     * Altrimenti compare come "non piu' nostro". KSM_OWNERSHIP_KEYWORDS, separate da virgola.
     */
    'ownership' => [
        'keywords' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'KSM_OWNERSHIP_KEYWORDS',
            'serverplan,dnshigh,supporthost,svrsh,sphostserver,gruppokosmos,kosmopay,kosmolab'
        ))))),
        // Dopo quanti giorni un dominio gia' controllato si rivede da solo.
        'recheck_days' => (int) env('KSM_OWNERSHIP_RECHECK_DAYS', 30),
    ],

    /*
     * Il pannello cPanel dell'account che ospita l'app. Con un token, ogni
     * dominio della rete e ogni dominio proprio di un'azienda viene
     * aggiunto da solo come dominio aggiuntivo con la cartella dell'app:
     * senza, Apache non lo servirebbe e AutoSSL non gli farebbe il
     * certificato. Senza token non si fa nulla (VPS, sviluppo).
     */
    'cpanel' => [
        'url' => env('KSM_CPANEL_URL'),
        'user' => env('KSM_CPANEL_USER'),
        'token' => env('KSM_CPANEL_TOKEN'),
        // Relativa alla home dell'account.
        'docroot' => env('KSM_CPANEL_DOCROOT', 'ksm-next/public'),
    ],

    /*
     * In alternativa, la WHM di un rivenditore che parcheggia i domini
     * sull'account dell'app (permesso park-dns): serve quando il
     * pacchetto dell'account non ammette alias. Se c'e', vince su cpanel.
     * Con un pacchetto proxy, se anche il parcheggio viene rifiutato il
     * dominio riceve un suo account che inoltra tutto all'app.
     */
    'whm' => [
        'url' => env('KSM_WHM_URL'),
        'reseller' => env('KSM_WHM_RESELLER'),
        'token' => env('KSM_WHM_TOKEN'),
        'account' => env('KSM_WHM_ACCOUNT'),
        // Quando l'account non accetta altri domini: un account minuscolo per dominio
        // con questo pacchetto, e dentro un proxy verso l'app. Vuoto: solo parcheggio.
        'proxy_plan' => env('KSM_WHM_PROXY_PLAN'),
        // Dove il proxy inoltra le richieste: l'indirizzo dell'app.
        'proxy_target' => env('KSM_WHM_PROXY_TARGET', env('APP_URL')),
        'contact_email' => env('KSM_WHM_CONTACT_EMAIL'),
    ],

    /*
     * API KMoney v1, la stessa del plugin WooCommerce 2.0: di serie la
     * produzione, per le prove https://kosmopay.it/api/v1. Il token e' di
     * ogni venditore e sta nelle sue impostazioni di incasso, non qui.
     */
    'kmoney' => [
        // Anche con la riga vuota nel .env, come in .env.example.
        'base_url' => env('KMONEY_API_BASE_URL') ?: 'https://kmoney.it/api/v1',
    ],

];
