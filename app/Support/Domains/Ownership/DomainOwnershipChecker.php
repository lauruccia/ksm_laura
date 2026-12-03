<?php

namespace App\Support\Domains\Ownership;

use App\Models\Domain;
use App\Support\Domains\DnsResolver;
use App\Support\Domains\HostingServers;
use App\Support\Domains\SystemDnsResolver;

/**
 * Dice se un dominio e' ancora di Laura. Tre indizi, dal piu' economico:
 *  1. l'indirizzo IP e' di uno dei suoi server;
 *  2. i nameserver sono di Serverplan, SupportHost o dei suoi server;
 *  3. il registrar (WHOIS/RDAP) e' Serverplan o SupportHost.
 * Basta uno: se nessuno risulta, il dominio e' finito altrove (o e' scaduto).
 * WHOIS, il piu' lento, si chiede solo se i primi due non bastano.
 */
class DomainOwnershipChecker
{
    public function __construct(
        private readonly DnsResolver $dns = new SystemDnsResolver,
        private readonly NameserverResolver $nameservers = new SystemNameserverResolver,
        private readonly RegistrarLookup $registrar = new WhoisRegistrarLookup,
    ) {}

    public function check(string $host): DomainOwnership
    {
        $addresses = $this->dns->addresses($host);

        if (! $addresses && ! str_starts_with($host, 'www.')) {
            $addresses = $this->dns->addresses('www.'.$host);
        }

        $ns = $this->nameservers->nameservers($host);
        $reasons = [];

        // Puntato a KSM e verificato (DNS giusto): e' nostro per definizione, senza altre domande.
        if (Domain::query()->where('domain', $host)->whereNotNull('dns_verified_at')->exists()) {
            return new DomainOwnership(DomainOwnership::MINE, 'Puntato a KSM e verificato.', $addresses, $ns);
        }

        // L'IP del server dell'app, anche se non e' fra i quattro noti.
        if (array_intersect($addresses, (array) config('ksm.server.ips')) !== []) {
            return new DomainOwnership(DomainOwnership::MINE, 'Punta al server di KSM.', $addresses, $ns);
        }

        if ($server = HostingServers::match($addresses)) {
            $reasons[] = 'punta a '.$server['name'].' ('.$server['ip'].')';
        }

        if ($mine = $this->mine($ns)) {
            $reasons[] = 'nameserver '.$mine;
        }

        $info = null;
        $registrar = null;

        if ($reasons === []) {
            $info = $this->registrar->lookup($host);
            $registrar = $info?->registrar;
            $ns = $ns ?: ($info?->nameservers ?? []);

            if ($registrar !== null && $this->matches($registrar)) {
                $reasons[] = 'registrar '.$registrar;
            } elseif ($mine = $this->mine($info?->nameservers ?? [])) {
                $reasons[] = 'nameserver '.$mine;
            }
        }

        if ($reasons !== []) {
            return new DomainOwnership(DomainOwnership::MINE, ucfirst(implode('; ', $reasons)).'.', $addresses, $ns, $registrar);
        }

        if ($info !== null && ! $info->registered) {
            return new DomainOwnership(DomainOwnership::ELSEWHERE, 'Non risulta registrato: scaduto e rilasciato, oppure mai registrato.', $addresses, $ns);
        }

        if ($addresses || $ns || $registrar !== null) {
            return new DomainOwnership(DomainOwnership::ELSEWHERE, 'Non è su Serverplan, SupportHost né sui tuoi IP.'
                .($registrar ? ' Registrar: '.$registrar.'.' : '')
                .($ns ? ' DNS: '.implode(', ', array_slice($ns, 0, 2)).'.' : '')
                .($addresses ? ' IP: '.implode(', ', array_slice($addresses, 0, 2)).'.' : ''), $addresses, $ns, $registrar);
        }

        return new DomainOwnership(DomainOwnership::UNKNOWN, 'Nessuna risposta da DNS e WHOIS: dominio non registrato, oppure controllo non raggiungibile da questo server.');
    }

    /** Il primo nameserver riconosciuto come tuo. */
    private function mine(array $nameservers): ?string
    {
        foreach ($nameservers as $ns) {
            if ($this->matches($ns)) {
                return $ns;
            }
        }

        return null;
    }

    private function matches(string $text): bool
    {
        // Si confrontano solo lettere e cifre: il registrar scrive "Server Plan Srl"
        // con lo spazio, la parola chiave e' "serverplan".
        $text = $this->squash($text);

        foreach ((array) config('ksm.ownership.keywords') as $keyword) {
            $keyword = $this->squash((string) $keyword);

            if ($keyword !== '' && str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function squash(string $text): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($text)) ?? '';
    }
}
