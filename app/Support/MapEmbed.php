<?php

namespace App\Support;

/**
 * La mappa dei contatti incollata in Amministrazione.
 *
 * Si accetta solo l'incorporamento di Google Maps: dal codice incollato si
 * prende l'indirizzo della mappa e si ricostruisce l'iframe da zero. Tutto il
 * resto (script, altri attributi, altri siti) si scarta.
 */
final class MapEmbed
{
    private const HOSTS = ['www.google.com', 'www.google.it', 'maps.google.com'];

    /** L'iframe pulito, oppure null se l'indirizzo non e' una mappa di Google. */
    public static function clean(?string $input): ?string
    {
        $input = trim((string) $input);

        if ($input === '') {
            return null;
        }

        // Dal codice incollato si prende solo il valore di src; altrimenti si tratta come un indirizzo.
        $url = preg_match('/<iframe\b[^>]*\ssrc\s*=\s*["\']([^"\']+)["\']/i', $input, $m) === 1 ? $m[1] : $input;
        $url = html_entity_decode(trim($url), ENT_QUOTES);

        $parts = parse_url($url);

        if (! is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || ! in_array(strtolower($parts['host'] ?? ''), self::HOSTS, true)
            || ! str_starts_with($parts['path'] ?? '', '/maps')
            || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return '<iframe src="'.e($url).'" width="100%" height="320" style="border:0" loading="lazy"'
            .' referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>';
    }
}
