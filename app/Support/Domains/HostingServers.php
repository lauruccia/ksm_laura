<?php

namespace App\Support\Domains;

/** I server di Laura, per riconoscere dove punta un dominio. */
final class HostingServers
{
    /** @return list<array{name: string, ip: string, whm: ?string, ksm: bool}> */
    public static function all(): array
    {
        $ksmIps = (array) config('ksm.server.ips');
        $servers = (array) config('ksm.servers');

        // Se l'IP dell'app e' impostato, e' lui a dire quale server e' KSM.
        $hasConfigured = array_intersect($ksmIps, array_column($servers, 'ip')) !== [];

        return array_values(array_map(fn (array $server) => [
            'name' => (string) $server['name'],
            'ip' => (string) $server['ip'],
            'whm' => $server['whm'] ?? null,
            'ksm' => $hasConfigured ? in_array($server['ip'], $ksmIps, true) : (bool) ($server['ksm'] ?? false),
        ], $servers));
    }

    /** Il server che ospita l'app, se e' tra quelli noti. */
    public static function ksm(): ?array
    {
        foreach (self::all() as $server) {
            if ($server['ksm']) {
                return $server;
            }
        }

        return null;
    }

    /** @param  list<string>  $addresses */
    public static function match(array $addresses): ?array
    {
        foreach (self::all() as $server) {
            if (in_array($server['ip'], $addresses, true)) {
                return $server;
            }
        }

        return null;
    }
}
