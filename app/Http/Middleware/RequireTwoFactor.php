<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chi amministra con il secondo fattore attivo deve inserire il codice a
 * ogni accesso, prima di toccare qualsiasi pagina del pannello.
 *
 * Con KSM_ADMIN_2FA=true diventa obbligatorio: chi non lo ha ancora attivato
 * viene portato a farlo.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            return $next($request);
        }

        if ($user->hasTwoFactor()) {
            if (! $request->session()->get('two_factor_passed')) {
                return redirect()->guest(route('admin.two-factor.challenge'));
            }

            return $next($request);
        }

        if (config('ksm.admin.require_2fa')) {
            return redirect()->route('admin.two-factor.show')
                ->with('error', __('Per entrare in amministrazione attiva il codice a tempo.'));
        }

        return $next($request);
    }
}
