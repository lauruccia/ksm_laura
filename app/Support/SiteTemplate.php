<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanyCategory;

/**
 * Il modello con cui si disegna il sito di un'azienda.
 *
 * Si sceglie in questo ordine: quello scritto sull'azienda, poi quello della
 * sua categoria, poi quello della categoria superiore, a salire. Senza nessuno
 * vale l'Essenziale, cioe' la scheda di sempre: finche' un amministratore non
 * assegna un modello, nessun sito cambia.
 */
final class SiteTemplate
{
    public const ESSENTIAL = 'essenziale';

    public const SHOWCASE = 'vetrina';

    /** chiave => [nome mostrato, vista] */
    private const TEMPLATES = [
        self::ESSENTIAL => ['Essenziale', 'pages.companies.show'],
        self::SHOWCASE => ['Vetrina prodotti', 'pages.companies.templates.vetrina'],
    ];

    /** Colore principale di ogni modello, se l'azienda non ne sceglie uno. */
    private const DEFAULT_COLOR = [
        self::ESSENTIAL => '#51A52C',
        self::SHOWCASE => '#9E2A1B',
    ];

    /** @return array<string, string> chiave => nome, per i menu a tendina */
    public static function choices(): array
    {
        return array_map(fn (array $template) => $template[0], self::TEMPLATES)
            + collect(config('company-templates', []))->map(fn (array $template) => $template['name'].' · '.$template['category'])->all();
    }

    public static function isValid(?string $key): bool
    {
        return $key !== null && (isset(self::TEMPLATES[$key]) || isset(config('company-templates', [])[$key]));
    }

    public static function for(Company $company): string
    {
        if (self::isValid($company->site_template)) {
            return $company->site_template;
        }

        $seen = [];

        for ($category = $company->category; $category instanceof CompanyCategory; $category = $category->parent) {
            // Un giro chiuso rimasto nei dati vecchi non manda in loop.
            if (in_array($category->id, $seen, true)) {
                break;
            }

            if (self::isValid($category->site_template)) {
                return $category->site_template;
            }

            $seen[] = $category->id;
        }

        return self::ESSENTIAL;
    }

    public static function view(string $key): string
    {
        if (isset(config('company-templates', [])[$key])) {
            return 'pages.companies.templates.professional';
        }

        return (self::TEMPLATES[$key] ?? self::TEMPLATES[self::ESSENTIAL])[1];
    }

    public static function definition(string $key): array
    {
        return config('company-templates.'.$key, config('company-templates.essenza'));
    }

    /** Il colore scelto dall'azienda, se valido; altrimenti quello del modello. */
    public static function color(Company $company, string $key): string
    {
        $chosen = (string) $company->site_color;

        return preg_match('/^#[0-9a-fA-F]{6}$/', $chosen) === 1
            ? strtoupper($chosen)
            : (config('company-templates.'.$key.'.color') ?? self::DEFAULT_COLOR[$key] ?? self::DEFAULT_COLOR[self::ESSENTIAL]);
    }

    /** Testo chiaro o scuro, a seconda di quanto e' chiaro il colore su cui sta. */
    public static function onColor(string $hex): string
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) !== 6 || ! ctype_xdigit($hex)) {
            return '#FFFFFF';
        }

        [$r, $g, $b] = array_map(fn (string $part) => hexdec($part) / 255, str_split($hex, 2));
        $linear = fn (float $c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        $luminance = 0.2126 * $linear($r) + 0.7152 * $linear($g) + 0.0722 * $linear($b);

        // Il bianco regge fino a una luminanza di circa 0,18: oltre, serve il testo scuro.
        return $luminance > 0.18 ? '#1B120D' : '#FFFFFF';
    }
}
