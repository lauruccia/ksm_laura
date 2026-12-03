<?php

namespace App\Support\Analytics;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * I numeri della pagina Statistiche, calcolati e tenuti in cache.
 *
 * Calcolarli costa decine di scansioni di page_views: su un hosting condiviso
 * non devono partire mentre qualcuno aspetta la pagina. Per questo:
 *  - i numeri restano in cache per cinque volte ksm.analytics.cache_minutes ma sono "freschi" solo per
 *    ksm.analytics.cache_minutes; passato quel tempo si servono comunque, finche'
 *    il giro programmato (analytics:warm) non li ricalcola;
 *  - se il giro programmato non gira (nessun numero rinnovato da piu' di
 *    STALE_LIMIT volte il tempo di validita'), la pagina li ricalcola da se';
 *  - due richieste insieme non ricalcolano due volte: la seconda aspetta il blocco
 *    o, se ci sono numeri vecchi, li usa subito.
 */
final class Snapshot
{
    /** Quante volte il tempo di validita' si servono ancora numeri vecchi mentre qualcuno li rinnova. */
    private const STALE_LIMIT = 4;

    public static function key(Period $period, ?string $host, bool $humans): string
    {
        return 'admin:analytics:'.sha1($period->from->toDateString().'|'.$period->to->toDateString().'|'.$host.'|'.(int) $humans);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fetch(Period $period, Report $report, bool $humans, bool $refresh = false): array
    {
        $minutes = (int) config('ksm.analytics.cache_minutes');

        if ($minutes <= 0) {
            return self::compute($period, $report, $humans);
        }

        $key = self::key($period, $report->host, $humans);

        if ($refresh) {
            return self::refresh($key, $period, $report, $humans, $minutes);
        }

        $data = Cache::get($key);

        if ($data !== null) {
            $age = now()->diffInMinutes($data['computed']['at'] ?? now(), true);

            if ($age < $minutes) {
                return $data;
            }

            // Numeri un po' vecchi: li serve la pagina, li rinnova il giro programmato (o chi arriva dopo il limite).
            if ($age < $minutes * self::STALE_LIMIT) {
                return $data;
            }
        }

        return self::refresh($key, $period, $report, $humans, $minutes);
    }

    /** Ricalcola e salva; se un altro lo sta gia' facendo, aspetta (o usa i numeri vecchi). */
    public static function refresh(string $key, Period $period, Report $report, bool $humans, int $minutes): array
    {
        $lock = Cache::lock($key.':lock', 120);

        if (! $lock->get()) {
            $old = Cache::get($key);

            if ($old !== null) {
                return $old;
            }

            // Nessun numero vecchio: aspetta chi sta calcolando, fino a 30 secondi.
            try {
                $lock->block(30);
            } catch (\Throwable) {
                return self::compute($period, $report, $humans);
            }

            // Chi lo stava calcolando ha finito: i numeri sono pronti.
            $fresh = Cache::get($key);

            if ($fresh !== null) {
                $lock->release();

                return $fresh;
            }
        }

        try {
            $data = self::compute($period, $report, $humans);
            Cache::put($key, $data, now()->addMinutes($minutes * (self::STALE_LIMIT + 1)));

            return $data;
        } finally {
            $lock->release();
        }
    }

    /**
     * Tutti i numeri della pagina. Ogni blocco che supera il secondo finisce
     * nel log (storage/logs) con il suo nome: dice dove si perde il tempo.
     *
     * @return array<string, mixed>
     */
    public static function compute(Period $period, Report $report, bool $humans): array
    {
        $deep = new Insights($period, $report->host, $humans);
        $none = collect();
        $slow = [];
        $started = microtime(true);

        $run = function (string $name, callable $query) use (&$slow) {
            $start = microtime(true);
            $result = $query();
            $ms = (int) round((microtime(true) - $start) * 1000);

            if ($ms >= 1000) {
                $slow[$name] = $ms;
            }

            return $result;
        };

        $empty = $report->isEmpty();
        $skip = fn ($fallback, string $name, callable $query) => $empty ? $fallback : $run($name, $query);

        $data = [
            'humanInfo' => $run('umani', fn () => Humans::summary($period, $report->host)),
            'empty' => $empty,
            'summary' => $run('schede', fn () => $report->summary()),
            'series' => $skip([], 'andamento', fn () => $report->series()),
            'pages' => $skip($none, 'pagine', fn () => $report->pages(15)),
            'entryPages' => $skip($none, 'pagine-ingresso', fn () => $report->entryPages(10)),
            'channels' => $skip($none, 'canali', fn () => $report->channels()),
            'sources' => $skip($none, 'fonti', fn () => $report->sources(12)),
            'campaigns' => $skip($none, 'campagne', fn () => $report->campaigns(10)),
            'countries' => $skip($none, 'paesi', fn () => $report->countries(10)),
            'devices' => $skip($none, 'dispositivi', fn () => $report->devices()),
            'browsers' => $skip($none, 'browser', fn () => $report->browsers(6)),
            'systems' => $skip($none, 'sistemi', fn () => $report->systems(6)),
            'heatmap' => $skip(null, 'mappa-oraria', fn () => $report->heatmap()),
            'sites' => $report->host === null && ! $empty ? $run('siti', fn () => $report->sites(20)) : $none,

            // Piu' a fondo.
            'goals' => $run('obiettivi', fn () => $deep->goals()),
            'funnel' => $skip([], 'percorso', fn () => $deep->funnel()),
            'conversionSources' => $skip($none, 'obiettivi-per-fonte', fn () => $deep->conversionSources()),
            'returningEnabled' => $deep->returningEnabled(),
            'audience' => $skip(null, 'pubblico', fn () => $deep->audience()),
            'behaviour' => $skip([], 'comportamento', fn () => $deep->audienceBehaviour()),
            // Le coorti rileggono otto settimane di visite: senza il cookie dei visitatori di ritorno sarebbero sempre vuote.
            'cohorts' => $empty || ! $deep->returningEnabled() ? [] : $run('coorti', fn () => $deep->cohorts()),
            'companies' => $skip($none, 'aziende', fn () => $deep->companies()),
            'products' => $skip($none, 'prodotti', fn () => $deep->products()),
            'storefronts' => $skip($none, 'vetrine', fn () => $deep->storefronts()),
            'searches' => $skip($none, 'ricerche', fn () => $deep->searches()),
            'keywords' => $skip($none, 'parole-chiave', fn () => $deep->keywords()),
            'exitPages' => $skip($none, 'uscite', fn () => $deep->exitPages()),
            'regions' => $skip($none, 'regioni', fn () => $deep->regions()),
            'cities' => $skip($none, 'citta', fn () => $deep->cities()),
            'hasPlaces' => $empty ? false : $run('luoghi', fn () => $deep->hasPlaces()),
        ];

        arsort($slow);
        $data['computed'] = ['at' => now()->toIso8601String(), 'seconds' => round(microtime(true) - $started, 1), 'slow' => $slow];

        if ($slow !== []) {
            Log::info('Statistiche: blocchi lenti (millisecondi)', ['sito' => $report->host, 'dal' => $period->from->toDateString(), 'al' => $period->to->toDateString(), 'umani' => $humans] + $slow);
        }

        return $data;
    }
}
