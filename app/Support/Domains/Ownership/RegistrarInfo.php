<?php

namespace App\Support\Domains\Ownership;

/** Quello che WHOIS o RDAP dicono di un dominio: chi lo ha registrato e con quali nameserver. */
final class RegistrarInfo
{
    /** @param list<string> $nameservers */
    public function __construct(
        public readonly ?string $registrar,
        public readonly array $nameservers = [],
        /** false: il registro dice che il dominio e' libero (scaduto e rilasciato, o mai registrato). */
        public readonly bool $registered = true,
    ) {}
}
