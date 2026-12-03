<?php

namespace App\Support\Domains\Ownership;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Chiede il registrar prima a RDAP (via rdap.org, che rimanda al registro giusto:
 * .com, .net, .eu...) e, per i domini che RDAP non copre (.it), a WHOIS sulla porta 43.
 * Se la rete dell'hosting blocca entrambi, risponde null: il controllo si regge
 * comunque su IP e nameserver.
 */
class WhoisRegistrarLookup implements RegistrarLookup
{
    /** Server WHOIS noti; per gli altri si chiede a whois.iana.org quale usare. */
    private const WHOIS_SERVERS = ['it' => 'whois.nic.it'];

    public function __construct(private readonly int $timeout = 6) {}

    public function lookup(string $host): ?RegistrarInfo
    {
        return $this->rdap($host) ?? $this->whois($host);
    }

    private function rdap(string $host): ?RegistrarInfo
    {
        try {
            $response = Http::timeout($this->timeout)->acceptJson()->get('https://rdap.org/domain/'.$host);
        } catch (Throwable) {
            return null;
        }

        if ($response->status() === 404) {
            // "Nessun servizio RDAP per questa estensione": si passa a WHOIS. Un 404 del registro vero = dominio libero.
            return str_contains((string) $response->json('title'), 'No RDAP service') ? null : new RegistrarInfo(null, [], false);
        }

        return $response->successful() ? self::fromRdap((array) $response->json()) : null;
    }

    /** @param array<string, mixed> $data */
    public static function fromRdap(array $data): ?RegistrarInfo
    {
        if (($data['objectClassName'] ?? null) !== 'domain') {
            return null;
        }

        $registrar = null;
        foreach ((array) ($data['entities'] ?? []) as $entity) {
            if (in_array('registrar', (array) ($entity['roles'] ?? []), true)) {
                foreach ((array) ($entity['vcardArray'][1] ?? []) as $field) {
                    if (($field[0] ?? null) === 'fn' && filled($field[3] ?? null)) {
                        $registrar = (string) $field[3];
                    }
                }
            }
        }

        $nameservers = array_values(array_unique(array_filter(array_map(
            fn ($ns) => isset($ns['ldhName']) ? rtrim(strtolower((string) $ns['ldhName']), '.') : null,
            (array) ($data['nameservers'] ?? [])
        ))));

        return new RegistrarInfo($registrar, $nameservers);
    }

    private function whois(string $host): ?RegistrarInfo
    {
        $tld = substr($host, (int) strrpos($host, '.') + 1);
        $server = self::WHOIS_SERVERS[$tld] ?? $this->referral($tld);

        if ($server === null) {
            return null;
        }

        $text = $this->query($server, $host);

        return $text === null ? null : self::fromWhois($text);
    }

    /** Quale server WHOIS risponde per l'estensione, secondo IANA. */
    private function referral(string $tld): ?string
    {
        $text = $this->query('whois.iana.org', $tld);

        return $text !== null && preg_match('/^\s*(?:refer|whois):\s*(\S+)/mi', $text, $m) ? strtolower($m[1]) : null;
    }

    private function query(string $server, string $query): ?string
    {
        $socket = @fsockopen($server, 43, $errno, $error, $this->timeout);

        if ($socket === false) {
            return null;
        }

        stream_set_timeout($socket, $this->timeout);
        fwrite($socket, $query."\r\n");

        $text = '';
        while (! feof($socket) && strlen($text) < 65536) {
            $chunk = fread($socket, 4096);

            if ($chunk === false || $chunk === '') {
                break;
            }

            $text .= $chunk;
        }

        fclose($socket);

        return trim($text) === '' ? null : $text;
    }

    /** Legge la risposta WHOIS: il formato di nic.it (blocchi "Registrar" e "Nameservers") e quello classico "Registrar: ...". */
    public static function fromWhois(string $text): ?RegistrarInfo
    {
        if (preg_match('/^\s*Status:\s*AVAILABLE/mi', $text) || preg_match('/\b(no match for|not found|no entries found)\b/i', $text)) {
            return new RegistrarInfo(null, [], false);
        }

        $registrar = null;
        $nameservers = [];

        // nic.it: "Registrar" su una riga, poi "Organization:" e "Name:" rientrati.
        if (preg_match('/^\s*Registrar\s*$\R((?:[ \t]+.*\R?)+)/mi', $text, $block)) {
            if (preg_match('/Organization:\s*(.+)/i', $block[1], $m) || preg_match('/Name:\s*(.+)/i', $block[1], $m)) {
                $registrar = trim($m[1]);
            }
        } elseif (preg_match('/^\s*(?:Registrar|Sponsoring Registrar):\s*(.+)$/mi', $text, $m)) {
            $registrar = trim($m[1]);
        }

        if (preg_match('/^\s*Nameservers\s*$\R((?:[ \t]+.*\R?)+)/mi', $text, $block)) {
            preg_match_all('/^\s+(\S+)/m', $block[1], $found);
            $nameservers = $found[1];
        } elseif (preg_match_all('/^\s*Name Server:\s*(\S+)/mi', $text, $found)) {
            $nameservers = $found[1];
        }

        $nameservers = array_values(array_unique(array_map(fn (string $ns) => rtrim(strtolower($ns), '.'), $nameservers)));

        return $registrar === null && $nameservers === [] ? null : new RegistrarInfo($registrar, $nameservers);
    }
}
