<?php

namespace App\Support\Analytics;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Traffico probabilmente umano": quali visite tenere quando si nascondono
 * quelle che sembrano di programmi automatici.
 *
 * Nessun filtro e' una prova. Una visita e' sospetta se:
 *  - il browser non ha mai comunicato un tempo di permanenza (somma durata
 *    zero): chi legge davvero una pagina lo comunica quando la lascia, un
 *    programma che non esegue gli script no;
 *  - ha oltre MAX_PAGES pagine: scansioni del sito, non lettura;
 *  - ha almeno FAST_PAGES pagine e meno di FAST_SECONDS secondi a pagina: nessuno
 *    legge dieci pagine in un secondo e mezzo l'una;
 *  - fa parte di una raffica: in un giorno, da un paese che non e' l'Italia,
 *    almeno BURST_MIN visite d'ingresso, quasi tutte (BURST_SHARE) di una sola
 *    pagina, senza provenienza e chiuse in pochi secondi. Le persone non arrivano
 *    a centinaia, uguali, dallo stesso paese nello stesso giorno;
 *  - arriva da un paese in cui quasi nessuna visita legge la pagina (sotto
 *    MIN_ENGAGED_SHARE, con almeno MIN_SESSIONS visite): tipico dei data
 *    center. L'elenco si ricava dai dati del periodo, non e' fisso, e l'Italia
 *    non vi entra mai.
 *
 * Il giudizio si scrive una volta sola sulle righe (colonna is_bot), con il giro
 * `analytics:classify`: i conteggi poi filtrano su un valore gia' scritto.
 *
 * Il prezzo: una persona con un browser che non comunica la durata (alcuni
 * blocchi di script, chiusure brusche su telefono) viene nascosta anche lei.
 */
final class Humans
{
    public const MAX_PAGES = 40;

    public const MIN_SESSIONS = 100;

    public const MIN_ENGAGED_SHARE = 0.05;

    public const FAST_PAGES = 10;

    public const FAST_SECONDS = 2;

    public const BURST_MIN = 200;

    public const BURST_SHARE = 0.9;

    /** Una visita di una sola pagina chiusa entro questi secondi conta come "rapida" nelle raffiche. */
    public const QUICK_SECONDS = 15;

    /** @var array<string, list<string>> */
    private static array $countries = [];

    /** Dimentica i paesi gia' calcolati (servono ai test: in produzione la memoria vale una richiesta). */
    public static function forget(): void
    {
        self::$countries = [];
    }

    private static function scope(Period $period, ?string $host): Builder
    {
        return DB::table('page_views')
            ->whereBetween('day', [$period->from->toDateString(), $period->to->toDateString()])
            ->when($host, fn (Builder $query) => $query->where('host', $host));
    }

    /**
     * I paesi da cui, nel periodo, quasi nessuna visita ha letto la pagina.
     *
     * @return list<string>
     */
    public static function suspectCountries(Period $period, ?string $host): array
    {
        $key = $period->from->toDateString().'|'.$period->to->toDateString().'|'.$host;

        if (isset(self::$countries[$key])) {
            return self::$countries[$key];
        }

        $perSession = self::scope($period, $host)
            ->selectRaw('session_id, case when sum(duration) > 0 then 1 else 0 end as engaged')
            ->groupBy('session_id');

        $rows = self::scope($period, $host)->where('is_entry', true)->whereNotNull('country')
            ->joinSub($perSession, 's', 's.session_id', '=', 'page_views.session_id')
            ->selectRaw('country, count(*) as total, sum(s.engaged) as engaged')
            ->groupBy('country')
            ->havingRaw('count(*) >= ?', [self::MIN_SESSIONS])
            ->get();

        return self::$countries[$key] = $rows
            ->filter(fn ($row) => $row->country !== 'IT' && ((int) $row->engaged) / max(1, (int) $row->total) < self::MIN_ENGAGED_SHARE)
            ->pluck('country')->values()->all();
    }

    /**
     * Contrassegna come non umane (is_bot) le visite del periodo che lo
     * sembrano: senza tempo di lettura, con troppe pagine, o da un paese in cui
     * quasi nessuno legge. Le righe contrassegnate non si riesaminano.
     *
     * Con $settledBefore si guardano solo le visite il cui ultimo movimento e'
     * precedente a quell'ora: il tempo di lettura arriva quando si lascia la
     * pagina, una visita ancora aperta non si puo' giudicare.
     *
     * @return int righe contrassegnate
     */
    public static function classify(Period $window, ?CarbonInterface $settledBefore = null): int
    {
        $bad = self::scope($window, null)->where('is_bot', false)->select('session_id')->groupBy('session_id')
            ->havingRaw('(sum(duration) = 0 or count(*) > ? or (count(*) >= ? and sum(duration) < count(*) * ?))', [self::MAX_PAGES, self::FAST_PAGES, self::FAST_SECONDS]);

        if ($settledBefore) {
            $bad->havingRaw('max(created_at) < ?', [$settledBefore->format('Y-m-d H:i:s')]);
        }

        $ids = $bad->pluck('session_id');

        if ($countries = self::suspectCountries($window, null)) {
            $fromCountries = self::scope($window, null)->where('is_bot', false)->where('is_entry', true)->whereIn('country', $countries)
                ->when($settledBefore, fn (Builder $query) => $query->where('created_at', '<', $settledBefore->format('Y-m-d H:i:s')))
                ->pluck('session_id');

            $ids = $ids->merge($fromCountries)->unique()->values();
        }

        $ids = $ids->merge(self::bursts($window, $settledBefore))->unique()->values();

        $marked = 0;

        foreach ($ids->chunk(500) as $chunk) {
            $marked += self::scope($window, null)->where('is_bot', false)->whereIn('session_id', $chunk->all())->update(['is_bot' => true]);
        }

        return $marked;
    }

    /**
     * Le visite che fanno parte di una raffica: stesso giorno, stesso paese (non
     * l'Italia), centinaia di visite d'ingresso quasi tutte di una pagina sola, dirette
     * e chiuse in pochi secondi.
     *
     * @return Collection<int, string> gli identificativi delle visite
     */
    private static function bursts(Period $window, ?CarbonInterface $settledBefore): Collection
    {
        $perSession = fn () => self::scope($window, null)->where('is_bot', false)
            ->selectRaw('session_id, count(*) as pages, sum(duration) as seconds')->groupBy('session_id');

        $quick = "s.pages = 1 and s.seconds <= ? and (channel is null or channel = 'direct')";

        $groups = self::scope($window, null)->where('is_bot', false)->where('is_entry', true)
            ->whereNotNull('country')->where('country', '!=', 'IT')
            ->when($settledBefore, fn (Builder $query) => $query->where('created_at', '<', $settledBefore->format('Y-m-d H:i:s')))
            ->joinSub($perSession(), 's', 's.session_id', '=', 'page_views.session_id')
            ->selectRaw("day, country, count(*) as total, sum(case when $quick then 1 else 0 end) as quick", [self::QUICK_SECONDS])
            ->groupBy('day', 'country')
            ->havingRaw('count(*) >= ?', [self::BURST_MIN])
            ->get()
            ->filter(fn ($row) => ((int) $row->quick) / max(1, (int) $row->total) >= self::BURST_SHARE);

        $ids = collect();

        foreach ($groups as $group) {
            $ids = $ids->merge(
                self::scope($window, null)->where('is_bot', false)->where('is_entry', true)
                    ->where('day', $group->day)->where('country', $group->country)
                    ->when($settledBefore, fn (Builder $query) => $query->where('created_at', '<', $settledBefore->format('Y-m-d H:i:s')))
                    ->joinSub($perSession(), 's', 's.session_id', '=', 'page_views.session_id')
                    ->whereRaw($quick, [self::QUICK_SECONDS])
                    ->pluck('page_views.session_id')
            );
        }

        return $ids;
    }

    /**
     * Quante visite ci sono e quante sono contrassegnate come non umane,
     * per dirlo in pagina.
     *
     * @return array{total: int, hidden: int, share: float, countries: list<string>}
     */
    public static function summary(Period $period, ?string $host): array
    {
        $total = (int) self::scope($period, $host)->where('is_entry', true)->count();
        $hidden = $total > 0 ? (int) self::scope($period, $host)->where('is_entry', true)->where('is_bot', true)->count() : 0;

        // I paesi da cui arrivano piu' visite non umane, per dirlo in pagina.
        $countries = $hidden > 0
            ? self::scope($period, $host)->where('is_entry', true)->where('is_bot', true)->whereNotNull('country')
                ->selectRaw('country, count(*) as total')->groupBy('country')->orderByDesc('total')->orderBy('country')->limit(3)->pluck('country')->all()
            : [];

        return [
            'total' => $total,
            'hidden' => $hidden,
            'share' => $total > 0 ? $hidden / $total : 0.0,
            'countries' => $countries,
        ];
    }
}
