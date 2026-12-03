<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'amministrazione si apre solo da certi indirizzi IP.
 *
 * Gli indirizzi stanno in KSM_ADMIN_IPS nel .env, separati da virgola:
 * accetta IP singoli e intervalli (203.0.113.7, 203.0.113.0/24, 2001:db8::/32).
 * Se la variabile e' vuota non cambia niente. Da fuori elenco la risposta
 * e' un 404: chi non e' autorizzato non scopre nemmeno che il pannello esiste.
 *
 * Attenzione agli IP che cambiano (casa, telefono): se ti chiudi fuori,
 * togli o correggi KSM_ADMIN_IPS nel .env dal File Manager di cPanel.
 */
class RestrictAdminByIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = array_values(array_filter((array) config('ksm.admin.allowed_ips', [])));

        if ($allowed === [] || IpUtils::checkIp((string) $request->ip(), $allowed)) {
            return $next($request);
        }

        abort(404);
    }
}
