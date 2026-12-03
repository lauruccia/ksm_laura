<?php

namespace App\Console\Commands;

use App\Support\Analytics\Period;
use App\Support\Analytics\Report;
use App\Support\Analytics\Snapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Prepara in anticipo i numeri della pagina Statistiche.
 *
 * Con il cron ogni 5 minuti i numeri dei periodi piu' usati (7, 30, 90 giorni,
 * tutti i siti, solo traffico umano) sono gia' pronti quando si apre la pagina:
 * il lavoro pesante sulla tabella delle visite non parte mentre qualcuno aspetta.
 * Si ferma prima del tempo massimo, cosi' un giro lento non blocca gli altri.
 */
class WarmAnalytics extends Command
{
    /** Secondi dopo i quali non si comincia un altro periodo. */
    private const BUDGET = 120;

    protected $signature = 'analytics:warm {--force : Ricalcola anche i numeri ancora freschi}';

    protected $description = 'Calcola in anticipo i numeri della pagina Statistiche per i periodi piu\' usati';

    public function handle(): int
    {
        $minutes = (int) config('ksm.analytics.cache_minutes');

        if ($minutes <= 0) {
            $this->info('Cache delle statistiche spenta: niente da preparare.');

            return self::SUCCESS;
        }

        $started = microtime(true);
        $today = Period::today();

        foreach (['7', '30', '90'] as $days) {
            if (microtime(true) - $started > self::BUDGET) {
                $this->warn('Tempo finito: i periodi rimasti al prossimo giro.');

                break;
            }

            $period = new Period($today->subDays((int) $days - 1), $today, $days);
            $report = new Report($period, null, true);
            $key = Snapshot::key($period, null, true);
            $cached = Cache::get($key);
            $age = $cached ? now()->diffInMinutes($cached['computed']['at'] ?? now(), true) : null;

            // Si rinnova a meta' della validita': chi apre la pagina trova sempre numeri freschi.
            if (! $this->option('force') && $age !== null && $age < $minutes / 2) {
                $this->line("$days giorni: gia' pronti.");

                continue;
            }

            Snapshot::refresh($key, $period, $report, true, $minutes);
            $this->info("$days giorni: calcolati.");
        }

        return self::SUCCESS;
    }
}
