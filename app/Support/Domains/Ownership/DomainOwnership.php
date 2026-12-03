<?php

namespace App\Support\Domains\Ownership;

/** L'esito del controllo "il dominio e' ancora nostro?". */
final class DomainOwnership
{
    public const MINE = 'nostro';

    public const ELSEWHERE = 'altrove';

    public const UNKNOWN = 'incerto';

    /**
     * @param  list<string>  $addresses
     * @param  list<string>  $nameservers
     */
    public function __construct(
        public readonly string $status,
        public readonly string $note,
        public readonly array $addresses = [],
        public readonly array $nameservers = [],
        public readonly ?string $registrar = null,
    ) {}
}
