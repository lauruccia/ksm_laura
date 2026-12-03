<?php

namespace App\Support\Domains\Ownership;

final class SystemNameserverResolver implements NameserverResolver
{
    public function nameservers(string $host): array
    {
        $records = @dns_get_record($host, DNS_NS) ?: [];

        return array_values(array_unique(array_filter(array_map(
            fn (array $record) => isset($record['target']) ? rtrim(strtolower((string) $record['target']), '.') : null,
            $records
        ))));
    }
}
