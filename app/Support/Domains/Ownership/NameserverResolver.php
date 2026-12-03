<?php

namespace App\Support\Domains\Ownership;

/** Chi risponde alla domanda "quali nameserver ha il dominio": il DNS vero in produzione, uno finto nei test. */
interface NameserverResolver
{
    /** @return list<string> nameserver in minuscolo, senza punto finale */
    public function nameservers(string $host): array;
}
