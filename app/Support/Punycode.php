<?php

namespace App\Support;

/**
 * Punycode (RFC 3492) per i nomi a dominio con le lettere accentate:
 * "caffèhaiti.it" diventa "xn--caffhaiti-5za.it" e torna com'era.
 *
 * Scritto qui perché l'estensione intl non c'è su tutti gli hosting.
 */
final class Punycode
{
    private const BASE = 36;

    private const TMIN = 1;

    private const TMAX = 26;

    private const SKEW = 38;

    private const DAMP = 700;

    private const INITIAL_BIAS = 72;

    private const INITIAL_N = 128;

    /** Un nome intero: ogni etichetta con accenti diventa "xn--...". Null se non si riesce. */
    public static function toAscii(string $host): ?string
    {
        $labels = [];

        foreach (explode('.', $host) as $label) {
            if (! preg_match('/[^\x00-\x7F]/', $label)) {
                $labels[] = $label;

                continue;
            }

            if (class_exists(\Normalizer::class)) {
                $label = \Normalizer::normalize($label, \Normalizer::FORM_C) ?: $label;
            }

            $encoded = self::encode($label);

            if ($encoded === null) {
                return null;
            }

            $labels[] = 'xn--'.$encoded;
        }

        return implode('.', $labels);
    }

    /** Un nome intero tornato in lettere accentate; le etichette che non si leggono restano come sono. */
    public static function toUnicode(string $host): string
    {
        return implode('.', array_map(function (string $label) {
            if (! str_starts_with($label, 'xn--')) {
                return $label;
            }

            return self::decode(substr($label, 4)) ?? $label;
        }, explode('.', $host)));
    }

    private static function encode(string $label): ?string
    {
        $codes = array_map('mb_ord', mb_str_split($label, 1, 'UTF-8'));

        if (in_array(false, $codes, true)) {
            return null;
        }

        $output = '';
        foreach ($codes as $code) {
            if ($code < 128) {
                $output .= chr($code);
            }
        }

        $basic = strlen($output);
        $handled = $basic;

        if ($basic > 0) {
            $output .= '-';
        }

        $n = self::INITIAL_N;
        $delta = 0;
        $bias = self::INITIAL_BIAS;

        while ($handled < count($codes)) {
            $next = min(array_filter($codes, fn (int $code) => $code >= $n));
            $delta += ($next - $n) * ($handled + 1);
            $n = $next;

            foreach ($codes as $code) {
                if ($code < $n) {
                    $delta++;
                }

                if ($code === $n) {
                    $q = $delta;

                    for ($k = self::BASE; ; $k += self::BASE) {
                        $t = self::threshold($k, $bias);

                        if ($q < $t) {
                            break;
                        }

                        $output .= self::digit($t + ($q - $t) % (self::BASE - $t));
                        $q = intdiv($q - $t, self::BASE - $t);
                    }

                    $output .= self::digit($q);
                    $bias = self::adapt($delta, $handled + 1, $handled === $basic);
                    $delta = 0;
                    $handled++;
                }
            }

            $delta++;
            $n++;
        }

        return $output;
    }

    private static function decode(string $input): ?string
    {
        $dash = strrpos($input, '-');
        $output = [];

        if ($dash !== false) {
            foreach (str_split(substr($input, 0, $dash)) as $char) {
                $output[] = ord($char);
            }
        }

        $position = $dash === false ? 0 : $dash + 1;
        $length = strlen($input);
        $n = self::INITIAL_N;
        $i = 0;
        $bias = self::INITIAL_BIAS;

        while ($position < $length) {
            $oldI = $i;
            $w = 1;

            for ($k = self::BASE; ; $k += self::BASE) {
                if ($position >= $length) {
                    return null;
                }

                $digit = self::value($input[$position++]);

                if ($digit === null) {
                    return null;
                }

                $i += $digit * $w;
                $t = self::threshold($k, $bias);

                if ($digit < $t) {
                    break;
                }

                $w *= self::BASE - $t;
            }

            $count = count($output) + 1;
            $bias = self::adapt($i - $oldI, $count, $oldI === 0);
            $n += intdiv($i, $count);
            $i %= $count;
            array_splice($output, $i, 0, [$n]);
            $i++;
        }

        return implode('', array_map(fn (int $code) => mb_chr($code, 'UTF-8'), $output));
    }

    private static function threshold(int $k, int $bias): int
    {
        return match (true) {
            $k <= $bias => self::TMIN,
            $k >= $bias + self::TMAX => self::TMAX,
            default => $k - $bias,
        };
    }

    private static function adapt(int $delta, int $points, bool $first): int
    {
        $delta = $first ? intdiv($delta, self::DAMP) : $delta >> 1;
        $delta += intdiv($delta, $points);
        $k = 0;

        while ($delta > intdiv((self::BASE - self::TMIN) * self::TMAX, 2)) {
            $delta = intdiv($delta, self::BASE - self::TMIN);
            $k += self::BASE;
        }

        return $k + intdiv((self::BASE - self::TMIN + 1) * $delta, $delta + self::SKEW);
    }

    private static function digit(int $value): string
    {
        return chr($value < 26 ? 97 + $value : 22 + $value);
    }

    private static function value(string $char): ?int
    {
        $code = ord($char);

        return match (true) {
            $code >= 48 && $code <= 57 => $code - 22,
            $code >= 97 && $code <= 122 => $code - 97,
            $code >= 65 && $code <= 90 => $code - 65,
            default => null,
        };
    }
}
