<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Domain;
use App\Support\Domains\DomainConnectionChecker;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Il giro delle verifiche dei domini.
 *
 * Un cliente cambia il DNS quando vuole, e il certificato arriva qualche
 * minuto dopo: senza un giro periodico lo stato in amministrazione
 * resterebbe fermo al giorno in cui qualcuno ha premuto "Verifica ora".
 *
 * Il giro non guarda tutti i domini ogni volta: prende solo quelli da
 * rivedere, dal piu' vecchio, e si ferma al limite o allo scadere del
 * tempo. Con centinaia di domini un solo giro durerebbe minuti (ogni
 * dominio costa una richiesta DNS e una connessione HTTPS, e un DNS rotto
 * fa aspettare), e sull'hosting condiviso un processo lungo blocca anche
 * il resto dello scheduler. Chi non e' stato rivisto resta in testa al
 * giro dopo, quindi alla lunga si controlla tutto.
 *
 * Quando si rivede un dominio:
 *  - mai controllato: subito;
 *  - non ancora collegato (DNS o certificato mancanti): dopo --pending-minutes,
 *    perche' il cliente puo' aver cambiato il DNS;
 *  - gia' collegato: mai, da solo (--connected-hours=0). Chi vuole accorgersi di
 *    un certificato scaduto o di un DNS spostato indica dopo quante ore rivederlo.
 *    "Verifica ora" resta sempre disponibile.
 */
class CheckDomains extends Command
{
    protected $signature = 'domains:check
        {--limit=0 : Quanti domini rivedere al massimo in un giro (0 = tutti quelli da rivedere)}
        {--max-seconds=0 : Dopo quanti secondi non iniziare altre verifiche (0 = nessun limite)}
        {--pending-minutes=55 : Dopo quanti minuti si rivede un dominio non ancora collegato}
        {--connected-hours=0 : Dopo quante ore si rivede un dominio collegato (0 = mai)}';

    protected $description = 'Verifica DNS e certificato dei domini collegati alla piattaforma';

    /** Quanti domini per tipo si prendono alla volta: Domini e Aziende si alternano. */
    private const BATCH = 10;

    public function handle(DomainConnectionChecker $checker): int
    {
        $limit = max(0, (int) $this->option('limit'));
        $seconds = max(0, (int) $this->option('max-seconds'));
        $deadline = $seconds > 0 ? microtime(true) + $seconds : null;
        $pendingBefore = now()->subMinutes(max(1, (int) $this->option('pending-minutes')));
        $connectedHours = max(0, (int) $this->option('connected-hours'));
        $connectedBefore = $connectedHours > 0 ? now()->subHours($connectedHours) : null;

        $checked = 0;
        $connected = 0;
        $seen = [];

        while (true) {
            $round = [];

            foreach ([[Domain::class, 'domain'], [Company::class, 'custom_domain']] as [$class, $column]) {
                foreach ($this->due($class, $pendingBefore, $connectedBefore)->limit(self::BATCH)->get() as $model) {
                    // Un dominio che resta "da rivedere" anche dopo il controllo non deve far girare a vuoto il giro.
                    if (isset($seen[$class.':'.$model->getKey()])) {
                        continue;
                    }

                    $seen[$class.':'.$model->getKey()] = true;
                    $round[] = [$model, $column];
                }
            }

            if ($round === []) {
                break;
            }

            foreach ($round as [$model, $column]) {
                if (($limit > 0 && $checked >= $limit) || ($deadline !== null && microtime(true) >= $deadline)) {
                    break 2;
                }

                $connected += $checker->refresh($model, $model->$column, register: false)->connected() ? 1 : 0;
                $checked++;
            }
        }

        $this->info("Domini verificati: $checked. Collegati: $connected.");

        return self::SUCCESS;
    }

    /**
     * I domini di un tipo che vanno rivisti, dal controllo piu' vecchio.
     *
     * @param  class-string<Domain|Company>  $class
     */
    private function due(string $class, Carbon $pendingBefore, ?Carbon $connectedBefore): Builder
    {
        $query = $class === Domain::class
            ? Domain::query()->where('is_active', true)
            : Company::query()->whereNotNull('custom_domain')->where('custom_domain', '!=', '');

        return $query
            ->where(function ($due) use ($pendingBefore, $connectedBefore) {
                $due->whereNull('domain_checked_at')
                    ->orWhere(function ($pending) use ($pendingBefore) {
                        $pending->where('domain_checked_at', '<=', $pendingBefore)
                            ->where(fn ($notConnected) => $notConnected->whereNull('dns_verified_at')->orWhereNull('ssl_verified_at'));
                    })
                    ->when($connectedBefore, fn ($due) => $due->orWhere('domain_checked_at', '<=', $connectedBefore));
            })
            ->orderBy('domain_checked_at')
            ->orderBy('id');
    }
}
