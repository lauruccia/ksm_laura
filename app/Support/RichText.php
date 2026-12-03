<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Testi scritti dalle aziende, mostrati sul sito.
 *
 * Il sito originale salvava le descrizioni in HTML, dall'editor; quelle
 * nuove arrivano da una casella di testo. Il testo semplice va a capo dove
 * l'azienda e' andata a capo. L'HTML passa da un filtro che tiene solo la
 * formattazione (titoli, elenchi, tabelle, collegamenti): niente script,
 * stili, immagini o attributi con codice.
 */
final class RichText
{
    private static ?HtmlSanitizer $sanitizer = null;

    /** Da mostrare: sempre ripulito, anche se arriva dal database. */
    public static function render(?string $text): HtmlString
    {
        $text = trim((string) $text);

        if ($text === '') {
            return new HtmlString('');
        }

        if (! self::isHtml($text)) {
            return new HtmlString(nl2br(e($text), false));
        }

        return new HtmlString(self::sanitizer()->sanitize($text));
    }

    /** Da salvare: l'HTML dell'editor ripulito, il testo semplice cosi' com'e'. */
    public static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return null;
        }

        if (! self::isHtml($text)) {
            return $text;
        }

        $clean = self::sanitizer()->sanitize($text);

        // L'editor vuoto lascia "<p><br></p>": e' nessuna descrizione, non una vuota.
        $hasContent = trim(html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") !== ''
            || preg_match('/<(hr|table)\b/i', $clean) === 1;

        return $hasContent ? $clean : null;
    }

    /** HTML solo se ci sono tag veri: "prezzi < 20" resta testo, e intero. */
    private static function isHtml(string $text): bool
    {
        return preg_match('/<\/?[a-z][a-z0-9]*(\s[^>]*)?\/?>/i', $text) === 1;
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig())
                ->allowElement('p')
                ->allowElement('br')
                ->allowElement('strong')
                ->allowElement('b')
                ->allowElement('em')
                ->allowElement('i')
                ->allowElement('u')
                ->allowElement('ul')
                ->allowElement('ol')
                ->allowElement('li')
                ->allowElement('h2')
                ->allowElement('h3')
                ->allowElement('h4')
                ->allowElement('blockquote')
                ->allowElement('s')
                ->allowElement('strike')
                ->allowElement('del')
                ->allowElement('sub')
                ->allowElement('sup')
                ->allowElement('hr')
                ->allowElement('table')
                ->allowElement('caption')
                ->allowElement('thead')
                ->allowElement('tbody')
                ->allowElement('tfoot')
                ->allowElement('tr')
                ->allowElement('th', ['colspan', 'rowspan', 'scope'])
                ->allowElement('td', ['colspan', 'rowspan'])
                ->allowElement('a', ['href', 'title'])
                // Contenitori dell'editor: via il tag, resta il testo.
                ->blockElement('div')
                ->blockElement('span')
                ->blockElement('font')
                ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
                ->forceAttribute('a', 'rel', 'noopener nofollow')
                ->withMaxInputLength(100000)
        );
    }
}
