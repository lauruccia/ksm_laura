<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Sull'hosting condiviso proc_open() e' disabilitato, e Schedule::command()
 * lancia ogni comando come processo a parte proprio con proc_open: non
 * partirebbe niente. I giri girano quindi dentro il processo di
 * schedule:run, uno dopo l'altro, nell'ordine scritto qui sotto.
 */
$inProcess = fn (string $command, array $options = []) => Schedule::call(fn () => Artisan::call($command, $options))
    ->name($command);

/*
 * Il giro dei rinnovi: promemoria a 30, 15 e 1 giorno dalla scadenza,
 * poi spegnimento. Una volta al giorno basta; lanciarlo due volte non
 * manda niente due volte.
 */
$inProcess('subscriptions:renewals')->dailyAt('07:00');

/*
 * Una volta al giorno cerca script fuori posto in public/ e nei caricamenti:
 * se ne trova scrive un avviso (livello alert) in storage/logs.
 */
$inProcess('ksm:check-files')->dailyAt('04:10');

/*
 * Il giro dei domini: DNS e certificato dei domini da rivedere. Il cliente
 * cambia il DNS quando vuole, e lo stato si rimette in pari un poco alla volta:
 * ogni giro prende al massimo 40 domini, dal piu' vecchio, e si ferma dopo 45
 * secondi (un DNS rotto fa aspettare). Si rivedono solo i domini non ancora
 * collegati, ogni 55 minuti: uno collegato non si tocca piu', a meno che
 * non si prema "Verifica" (o si passi --connected-hours).
 *
 * Il blocco anti-sovrapposizione dura 10 minuti: se il processo viene
 * interrotto, il giro non resta fermo per ore.
 */
$inProcess('domains:check', ['--limit' => 40, '--max-seconds' => 45])->everyFiveMinutes()->withoutOverlapping(10);

/*
 * Il giro del "e' ancora nostro?" sui nomi a dominio: IP, nameserver e registrar
 * (WHOIS). Poche richieste per volta perche' WHOIS e' lento: 15 nomi ogni dieci
 * minuti coprono il portafoglio in qualche ora, poi ogni nome si rivede dopo 30 giorni.
 */
$inProcess('domains:check-ownership', ['--limit' => 15, '--max-seconds' => 40])->everyTenMinutes()->withoutOverlapping(10);

/*
 * Lo stato KMoney dei venditori: debito e capacita' di vendita. La
 * notifica di KMoney arriva subito, il giro orario copre quelle perse.
 */
$inProcess('kmoney:sync')->hourly()->withoutOverlapping(30);

/*
 * I collegamenti KMoney in attesa: appena KMoney approva, token e
 * segreto si ritirano. Il pulsante "Controlla ora" fa lo stesso subito.
 */
$inProcess('kmoney:pairings')->everyFiveMinutes()->withoutOverlapping(10);

/*
 * Con la cache sul database le chiavi scadute restano nella tabella finche'
 * qualcuno non rilegge la stessa chiave, e quelle dei banner (una per ogni
 * visualizzazione) non si rileggono mai: una volta al giorno si puliscono.
 */
Schedule::call(function () {
    foreach (['cache', 'cache_locks'] as $table) {
        if (Schema::hasTable($table)) {
            DB::table($table)->where('expiration', '<=', time())->delete();
        }
    }
})->name('cache:prune-expired')->dailyAt('04:30');

/*
 * Le visite delle statistiche piu' vecchie del tempo di conservazione
 * (KSM_ANALYTICS_RETENTION_DAYS) si cancellano di notte.
 */
$inProcess('analytics:prune')->dailyAt('04:45');

/*
 * Ogni ora si contrassegnano le visite che sembrano di programmi (analytics:classify):
 * le statistiche le nascondono di serie e le leggono da quel contrassegno.
 * A ogni giro si recupera anche un tratto di storico, finche' non e' tutto esaminato.
 * Al minuto 10 e non al 7: con il cron ogni 5 minuti il minuto 7 non esiste e non partirebbe mai.
 */
$inProcess('analytics:classify')->hourlyAt(10)->withoutOverlapping(30);

/*
 * Ogni 15 minuti si preparano i numeri della pagina Statistiche (7, 30 e 90 giorni):
 * chi la apre non aspetta il calcolo. Minuti multipli di 5 (con il cron ogni 5 minuti
 * un minuto come il 2 non esiste e non partirebbe mai), sfasati dal giro delle visite non umane al minuto 10.
 */
$inProcess('analytics:warm')->cron('5,20,35,50 * * * *')->withoutOverlapping(10);

/*
 * La coda: notifiche di pagamento e stato KMoney arrivano dai webhook e si
 * elaborano qui. Non c'e' un processo sempre acceso: il lavoratore resta in
 * ascolto per 280 secondi (guarda la coda ogni 5) e si ferma prima del giro
 * dopo, cosi' basta un cron ogni 5 minuti e i lavori partono in pochi secondi.
 * Se il cron gira ogni minuto funziona uguale: finche' il lavoratore e' attivo
 * i giri successivi lo saltano. Il blocco dura 6 minuti, poco piu' del tempo
 * massimo, per non restare fermo se il processo viene interrotto.
 * Sta per ultima: gli altri giri non devono aspettarla.
 */
$inProcess('queue:work', ['--sleep' => 5, '--max-time' => 280])->everyMinute()->withoutOverlapping(6);
