<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Cache;

/**
 * Codici a tempo (TOTP, RFC 6238) per il secondo fattore dell'amministrazione.
 *
 * Funziona con Google Authenticator, Microsoft Authenticator, Aegis, 1Password
 * e simili. Scritto senza librerie esterne: su cPanel senza terminale ogni
 * pacchetto in piu' vuol dire caricare a mano la cartella vendor.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const STEP = 30;

    private const DIGITS = 6;

    /** Un segreto nuovo: 20 byte casuali in base32 (32 caratteri). */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** Indirizzo otpauth:// da dare all'app (o da copiare a mano, la chiave). */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account)
            .'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&digits='.self::DIGITS.'&period='.self::STEP;
    }

    /** Il codice valido in un certo istante. */
    public static function code(string $secret, ?int $time = null): string
    {
        return self::codeFor(self::base32Decode($secret), intdiv($time ?? time(), self::STEP));
    }

    /**
     * Il codice scritto e' giusto? Si accetta il passo prima e quello dopo
     * (orologi leggermente sfasati) e ogni codice vale una volta sola.
     */
    public static function verify(string $secret, string $input, ?int $time = null): bool
    {
        $input = preg_replace('/\s+/', '', $input) ?? '';

        if (preg_match('/^\d{'.self::DIGITS.'}$/', $input) !== 1 || $secret === '') {
            return false;
        }

        $key = self::base32Decode($secret);
        $counter = intdiv($time ?? time(), self::STEP);

        for ($offset = -1; $offset <= 1; $offset++) {
            if (hash_equals(self::codeFor($key, $counter + $offset), $input)) {
                // Lo stesso codice non si riusa: chi lo ha sbirciato non entra.
                return Cache::add('2fa-used:'.sha1($secret).':'.($counter + $offset), 1, 120);
            }
        }

        return false;
    }

    private static function codeFor(string $key, int $counter): string
    {
        $hash = hash_hmac('sha1', pack('N2', 0, $counter), $key, true);
        $offset = ord($hash[19]) & 0x0f;

        $value = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function base32Encode(string $bytes): string
    {
        if ($bytes === '') {
            return '';
        }

        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper((string) preg_replace('/[^A-Za-z2-7]/', '', $text));

        if ($text === '') {
            return '';
        }

        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
