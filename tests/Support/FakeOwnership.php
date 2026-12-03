<?php

namespace Tests\Support;

use App\Support\Domains\Ownership\NameserverResolver;
use App\Support\Domains\Ownership\RegistrarInfo;
use App\Support\Domains\Ownership\RegistrarLookup;

/** Nameserver e registrar finti per i test: ogni dominio ha quelli che gli si danno, gli altri nessuno. */
final class FakeOwnership implements NameserverResolver, RegistrarLookup
{
    /** @var list<string> domini per cui WHOIS è stato interrogato */
    public array $asked = [];

    /**
     * @param  array<string, list<string>>  $nameservers
     * @param  array<string, RegistrarInfo|null>  $registrars
     */
    public function __construct(private array $nameservers = [], private array $registrars = []) {}

    public function nameservers(string $host): array
    {
        return $this->nameservers[$host] ?? [];
    }

    public function lookup(string $host): ?RegistrarInfo
    {
        $this->asked[] = $host;

        return $this->registrars[$host] ?? null;
    }
}
