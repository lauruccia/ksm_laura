<?php

namespace Tests\Support;

use App\Support\Domains\DnsResolver;

/** DNS finto per i test: ogni dominio ha gli indirizzi che gli si danno, gli altri nessuno. */
final class FakeDnsResolver implements DnsResolver
{
    /** @param array<string, list<string>> $records */
    public function __construct(private array $records = []) {}

    public function addresses(string $host): array
    {
        return $this->records[$host] ?? [];
    }

    public function cname(string $host): ?string
    {
        return null;
    }
}
