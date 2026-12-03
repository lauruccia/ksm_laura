<?php

namespace App\Support\Domains;

/**
 * Guarda il DNS di un dominio e lo confronta con i server di Laura:
 * dice se e' libero, gia' su KSM, su un altro suo server o fuori.
 */
class DomainLocator
{
    public function __construct(private readonly DnsResolver $dns = new SystemDnsResolver) {}

    public function locate(string $host): DomainLocation
    {
        $addresses = $this->dns->addresses($host);

        // Spesso e' solo il www a puntare: e' comunque dove va il sito.
        if (! $addresses && ! str_starts_with($host, 'www.')) {
            $addresses = $this->dns->addresses('www.'.$host);
        }

        $ksm = HostingServers::ksm();
        $ksmName = $ksm ? $ksm['name'].' ('.$ksm['ip'].')' : 'il server KSM';
        $ksmIps = (array) config('ksm.server.ips') ?: ($ksm ? [$ksm['ip']] : []);

        if (! $addresses) {
            return new DomainLocation($host, DomainLocation::FREE, [], $ksm,
                'Nessun record DNS: puoi puntarlo a KSM, record A su '.($ksmIps ? implode(', ', $ksmIps) : $ksmName).'.');
        }

        if (array_intersect($addresses, $ksmIps) !== []) {
            return new DomainLocation($host, DomainLocation::KSM, $addresses, $ksm,
                'Già punta al server KSM: nessun cambio DNS da fare.');
        }

        $server = HostingServers::match($addresses);

        if ($server) {
            return new DomainLocation($host, DomainLocation::MINE, $addresses, $server,
                'Oggi è su '.$server['name'].': probabilmente ci gira già un sito. Se lo punti a KSM lo togli da lì. '
                .'Suggerito: lascialo dov\'è, oppure puntalo a KSM solo se vuoi sostituirlo.');
        }

        return new DomainLocation($host, DomainLocation::OUTSIDE, $addresses, null,
            'Punta a '.implode(', ', array_slice($addresses, 0, 2)).', che non è un tuo server (registrar, parcheggio o sito di altri). '
            .'Per portarlo su KSM cambia il record A su '.($ksmIps ? implode(', ', $ksmIps) : $ksmName).'.');
    }
}
