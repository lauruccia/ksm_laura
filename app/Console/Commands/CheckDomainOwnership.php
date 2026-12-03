<?php

namespace App\Console\Commands;

use App\Models\DomainName;
use App\Support\Domains\Ownership\DomainOwnershipChecker;
use Illuminate\Console\Command;

/**
 * Il giro del "è ancora nostro?" sui nomi a dominio: prima i mai controllati,
 * poi quelli controllati da più tempo. Poche richieste per volta (WHOIS è lento),
 * così con un giro ogni pochi minuti si copre tutto il portafoglio in qualche ora.
 */
class CheckDomainOwnership extends Command
{
    protected $signature = 'domains:check-ownership
        {--limit=15 : Quanti nomi controllare al massimo in un giro}
        {--max-seconds=40 : Dopo quanti secondi non iniziare altri controlli}
        {--days=0 : Dopo quanti giorni si rivede un nome già controllato (0 = il valore di KSM_OWNERSHIP_RECHECK_DAYS)}';

    protected $description = 'Controlla se i nomi a dominio sono ancora su Serverplan, SupportHost o sui nostri server';

    public function handle(DomainOwnershipChecker $checker): int
    {
        if (! DomainName::hasOwnershipColumns()) {
            $this->warn('Mancano le colonne del controllo di proprietà: lancia prima lo SQL.');

            return self::SUCCESS;
        }

        $days = (int) $this->option('days') ?: (int) config('ksm.ownership.recheck_days', 30);
        $deadline = microtime(true) + max(1, (int) $this->option('max-seconds'));

        $names = DomainName::query()
            ->where(fn ($q) => $q->whereNull('ownership_checked_at')->orWhere('ownership_checked_at', '<', now()->subDays(max(1, $days))))
            ->orderByRaw('ownership_checked_at IS NOT NULL')
            ->orderBy('ownership_checked_at')
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        $done = 0;
        foreach ($names as $name) {
            if (microtime(true) > $deadline) {
                break;
            }

            self::store($name, $checker);
            $done++;
        }

        $this->info("Controllati {$done} nomi.");

        return self::SUCCESS;
    }

    /** Controlla un nome e salva l'esito. */
    public static function store(DomainName $name, DomainOwnershipChecker $checker): DomainName
    {
        $result = $checker->check($name->name);

        $name->forceFill([
            'ownership' => $result->status,
            'ownership_note' => mb_substr($result->note, 0, 500),
            'registrar' => $result->registrar ? mb_substr($result->registrar, 0, 150) : null,
            'nameservers' => $result->nameservers ? mb_substr(implode(', ', $result->nameservers), 0, 500) : null,
            'ownership_checked_at' => now(),
        ])->save();

        return $name;
    }
}
