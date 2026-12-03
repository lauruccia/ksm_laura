<?php

namespace App\Support\Domains;

/** Dove punta oggi un dominio, e che cosa conviene fare prima di puntarlo a KSM. */
final class DomainLocation
{
    public const FREE = 'libero';      // nessun record DNS

    public const KSM = 'ksm';          // gia' sul server dell'app

    public const MINE = 'mio';         // su un altro dei server di Laura

    public const OUTSIDE = 'esterno';  // su un IP che non e' suo

    /** @param list<string> $addresses */
    public function __construct(
        public readonly string $host,
        public readonly string $state,
        public readonly array $addresses,
        public readonly ?array $server,
        public readonly string $advice,
    ) {}

    /** Conviene fermarsi: il dominio e' gia' in uso su un altro dei suoi server. */
    public function shouldHold(): bool
    {
        return $this->state === self::MINE;
    }

    public function label(): string
    {
        return match ($this->state) {
            self::FREE => 'Non punta a nessun server',
            self::KSM => 'Già sul server KSM'.($this->server ? ' ('.$this->server['name'].')' : ''),
            self::MINE => 'Su '.$this->server['name'].' ('.$this->server['ip'].')',
            default => 'Fuori dai tuoi server ('.implode(', ', array_slice($this->addresses, 0, 2)).')',
        };
    }
}
