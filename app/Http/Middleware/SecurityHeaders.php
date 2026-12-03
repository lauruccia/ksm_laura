<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Intestazioni di sicurezza su ogni risposta di KSM.
 *
 * Sono quelle che non cambiano il funzionamento del sito: il browser non
 * indovina il tipo dei file, il sito non si apre dentro il frame di altri,
 * l'indirizzo completo non esce verso altri siti e si usa solo https.
 *
 * Niente CSP completa: il sito usa script e stili in pagina, Stripe e le
 * mappe; senza una prova su ogni pagina rischierebbe di romperle.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), payment=(self)',
        ];

        // Solo su https, e senza includeSubDomains: i domini sono tanti e di clienti diversi.
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=15552000';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
