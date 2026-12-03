<?php

namespace App\Support\Domains\Ownership;

interface RegistrarLookup
{
    /** Il registrar del dominio, o null se WHOIS e RDAP non rispondono. */
    public function lookup(string $host): ?RegistrarInfo;
}
