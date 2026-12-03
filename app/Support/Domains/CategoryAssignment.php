<?php

namespace App\Support\Domains;

use App\Models\CompanyCategory;
use App\Models\Domain;
use App\Models\ProductCategory;
use App\Support\CategoryTree;
use App\Support\DomainNameList;

/**
 * Categorie e luogo dei domini, assegnati in blocco.
 *
 * Tre strade portano alla stessa lista di proposte ("righe"): un CSV
 * `dominio;categoria;luogo`, il suggerimento che confronta il nome del
 * dominio con le categorie, e le categorie scelte a mano per i domini
 * selezionati. Le righe si rivedono, e solo dopo si applicano.
 *
 * Una riga è fatta così:
 *   id, domain      il dominio in Domini
 *   company, product  categorie aziende/prodotti da impostare; null = non toccare quel lato
 *   place           città o regione; null = non toccare
 *   errors          cosa non torna (categoria non trovata, dominio che non c'è...)
 *   note            come è stata trovata la proposta
 *
 * @phpstan-type Row array{id: ?int, domain: string, company: ?list<int>, product: ?list<int>, place: ?string, errors: list<string>, note: string}
 */
final class CategoryAssignment
{
    /** Regioni e città riconoscibili nel nome di un dominio: nome senza spazi => come si scrive. */
    private const PLACES = [
        'valledaosta' => "Valle d'Aosta", 'piemonte' => 'Piemonte', 'lombardia' => 'Lombardia',
        'trentinoaltoadige' => 'Trentino-Alto Adige', 'veneto' => 'Veneto', 'friuliveneziagiulia' => 'Friuli-Venezia Giulia',
        'liguria' => 'Liguria', 'emiliaromagna' => 'Emilia-Romagna', 'toscana' => 'Toscana', 'umbria' => 'Umbria',
        'marche' => 'Marche', 'lazio' => 'Lazio', 'abruzzo' => 'Abruzzo', 'molise' => 'Molise', 'campania' => 'Campania',
        'puglia' => 'Puglia', 'basilicata' => 'Basilicata', 'calabria' => 'Calabria', 'sicilia' => 'Sicilia', 'sardegna' => 'Sardegna',
        'milano' => 'Milano', 'napoli' => 'Napoli', 'torino' => 'Torino', 'firenze' => 'Firenze', 'bologna' => 'Bologna',
        'genova' => 'Genova', 'venezia' => 'Venezia', 'verona' => 'Verona', 'palermo' => 'Palermo', 'catania' => 'Catania',
        'trieste' => 'Trieste', 'perugia' => 'Perugia', 'ancona' => 'Ancona', 'cagliari' => 'Cagliari', 'brescia' => 'Brescia',
        'rimini' => 'Rimini', 'modena' => 'Modena', 'parma' => 'Parma', 'padova' => 'Padova', 'siena' => 'Siena',
        'livorno' => 'Livorno', 'ravenna' => 'Ravenna', 'pesaro' => 'Pesaro', 'urbino' => 'Urbino', 'macerata' => 'Macerata',
        'latina' => 'Latina', 'frosinone' => 'Frosinone', 'caserta' => 'Caserta', 'catanzaro' => 'Catanzaro', 'cosenza' => 'Cosenza',
        'reggiocalabria' => 'Reggio Calabria', 'foggia' => 'Foggia', 'lecce' => 'Lecce', 'taranto' => 'Taranto',
        'brindisi' => 'Brindisi', 'salerno' => 'Salerno', 'camerino' => 'Camerino', 'pomezia' => 'Pomezia',
        // Quattro lettere: valgono solo in fondo al nome ("quartieriroma"), altrimenti "romani" farebbe Roma.
        'roma' => 'Roma', 'bari' => 'Bari', 'pisa' => 'Pisa',
    ];

    private const SIDES = ['company' => CompanyCategory::class, 'product' => ProductCategory::class];

    /** @var array<string, CategoryTree> */
    private array $trees = [];

    /** @var array<string, array{paths: array<string, int>, names: array<string, list<int>>}> */
    private array $index = [];

    /** @var array<string, list<array{id: int, key: string, stem: string, level: int}>> */
    private array $candidates = [];

    public function __construct()
    {
        foreach (self::SIDES as $side => $model) {
            $tree = CategoryTree::of($model);
            $this->trees[$side] = $tree;
            $this->index[$side] = ['paths' => [], 'names' => []];
            $this->candidates[$side] = [];

            foreach ($tree->labels() as $id => $path) {
                $name = self::lastSegment($path);
                $this->index[$side]['paths'][self::fold($path)] = $id;
                $this->index[$side]['names'][self::fold($name)][] = $id;

                $key = self::squash($name);
                $this->candidates[$side][] = [
                    'id' => $id,
                    'key' => $key,
                    'stem' => strlen($key) > 5 && preg_match('/[aeio]$/', $key) ? substr($key, 0, -1) : $key,
                    'level' => $tree->level($id),
                ];
            }
        }
    }

    /** Minuscolo, senza accenti, con un solo spazio e " › " fra i gradini del percorso. */
    public static function fold(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, ['à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'í' => 'i', 'ò' => 'o', 'ó' => 'o', 'ù' => 'u', 'ú' => 'u']);
        $text = str_replace('>', '›', $text);
        $text = preg_replace('/\s*›\s*/u', ' › ', $text);

        return preg_replace('/\s+/u', ' ', $text);
    }

    private static function squash(string $text): string
    {
        return preg_replace('/[^a-z0-9]/', '', self::fold($text));
    }

    private static function lastSegment(string $path): string
    {
        $parts = explode(' › ', $path);

        return end($parts);
    }

    /** Percorso completo di ogni categoria: id => "Madre › Figlia". */
    public function labels(string $side): array
    {
        return $this->trees[$side]->labels();
    }

    /** I nomi delle categorie scelte, per mostrarle. */
    public function names(string $side, ?array $ids): string
    {
        return collect($ids ?? [])->map(fn (int $id) => $this->trees[$side]->path($id))->filter()->implode(', ');
    }

    /**
     * Legge la cella "categoria" di un CSV: nomi separati da "|", ognuno
     * cercato fra le categorie aziende e fra quelle prodotti. "az:" o "pr:"
     * davanti limita la ricerca a un lato. Il nome si può scrivere come
     * percorso completo ("Madre › Figlia") quando due categorie si chiamano uguale.
     *
     * @return array{company: ?list<int>, product: ?list<int>, errors: list<string>}
     */
    public function resolve(string $cell): array
    {
        $found = ['company' => [], 'product' => []];
        $errors = [];

        foreach (preg_split('/\s*\|\s*/', trim($cell), -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $only = null;

            if (preg_match('/^(az|aziende|pr|prodotti)\s*:\s*(.+)$/iu', $token, $match)) {
                $only = in_array(strtolower($match[1]), ['az', 'aziende'], true) ? 'company' : 'product';
                $token = $match[2];
            }

            $key = self::fold($token);
            $matched = false;

            foreach (array_keys(self::SIDES) as $side) {
                if ($only !== null && $only !== $side) {
                    continue;
                }

                $ids = isset($this->index[$side]['paths'][$key])
                    ? [$this->index[$side]['paths'][$key]]
                    : ($this->index[$side]['names'][$key] ?? []);

                if (count($ids) === 1) {
                    $found[$side][] = $ids[0];
                    $matched = true;
                } elseif (count($ids) > 1) {
                    $errors[] = '«'.$token.'» è ambigua fra le categorie '.($side === 'company' ? 'aziende' : 'prodotti').': scrivi il percorso completo';
                    $matched = true;
                }
            }

            if (! $matched) {
                $errors[] = '«'.$token.'» non c\'è fra le categorie';
            }
        }

        return [
            'company' => array_values(array_unique($found['company'])) ?: null,
            'product' => array_values(array_unique($found['product'])) ?: null,
            'errors' => $errors,
        ];
    }

    /** La cella "categoria" per un CSV, con "az:" o "pr:" solo quando il nome da solo vorrebbe dire un'altra cosa. */
    public function cell(?array $company, ?array $product): string
    {
        $tokens = [];

        foreach (['company' => $company, 'product' => $product] as $side => $ids) {
            $other = $side === 'company' ? 'product' : 'company';
            $otherIds = $side === 'company' ? $product : $company;

            foreach ($ids ?? [] as $id) {
                $path = $this->trees[$side]->path($id);
                $name = self::lastSegment($path);
                $unique = count($this->index[$side]['names'][self::fold($name)] ?? []) === 1;
                $label = $unique ? $name : $path;
                $sameInOther = $this->index[$other]['names'][self::fold($label)] ?? [];
                $prefix = array_diff($sameInOther, $otherIds ?? []) !== [] ? ($side === 'company' ? 'az:' : 'pr:') : '';

                $tokens[$prefix.$label] = $prefix.$label;
            }
        }

        return implode('|', $tokens);
    }

    /**
     * Proposta di categorie e luogo per un nome a dominio, confrontando il
     * nome con quelli delle categorie: "ristorantikosher.com" propone
     * "Ristoranti". Vale solo come punto di partenza da rivedere.
     *
     * @return array{company: ?int, product: ?int, place: ?string, note: string}
     */
    public function suggest(string $host): array
    {
        $label = self::squash(DomainNameList::label(DomainNameList::unicode($host)));
        [$place, $rest] = $this->placeIn($label);

        $picked = [];
        $notes = [];

        foreach (array_keys(self::SIDES) as $side) {
            $best = null;

            foreach ($this->candidates[$side] as $candidate) {
                $length = strlen($candidate['stem']);
                $matches = ($length >= 4 && str_contains($rest, $candidate['stem']))
                    || (strlen($candidate['key']) >= 3 && ($rest === $candidate['key'] || $rest === $candidate['key'].'s'));

                if (! $matches) {
                    continue;
                }

                // Il nome più lungo è il più preciso; a parità vince la categoria più in alto.
                $score = $length * 10 + (str_starts_with($rest, $candidate['stem']) ? 3 : 0) - $candidate['level'];

                if ($best === null || $score > $best['score']) {
                    $best = ['id' => $candidate['id'], 'score' => $score];
                }
            }

            $picked[$side] = $best['id'] ?? null;

            if ($best) {
                $notes[] = ($side === 'company' ? 'aziende' : 'prodotti').': '.self::lastSegment($this->trees[$side]->path($best['id']));
            }
        }

        if ($place !== null) {
            $notes[] = 'luogo: '.$place;
        }

        return ['company' => $picked['company'], 'product' => $picked['product'], 'place' => $place, 'note' => $notes ? 'dal nome ('.implode('; ', $notes).')' : 'nessun suggerimento'];
    }

    /** @return array{0: ?string, 1: string} il luogo trovato nel nome, e il nome senza quel luogo */
    private function placeIn(string $label): array
    {
        $keys = array_keys(self::PLACES);
        usort($keys, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($keys as $key) {
            $hit = strlen($key) > 4 ? str_contains($label, $key) : str_ends_with($label, $key);

            if ($hit) {
                return [self::PLACES[$key], str_replace($key, '', $label)];
            }
        }

        return [null, $label];
    }

    /**
     * Righe da un CSV `dominio;categoria;luogo` (anche con la virgola o la
     * tabulazione). La prima riga può essere l'intestazione.
     *
     * @return list<array>
     */
    public function rowsFromCsv(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $lines = array_values(array_filter(preg_split('/\R/', $text), fn (string $line) => trim($line) !== ''));

        if ($lines === []) {
            return [];
        }

        $delimiter = collect([';', "\t", ','])->sortByDesc(fn (string $d) => substr_count($lines[0], $d))->first();
        $parsed = [];

        foreach ($lines as $i => $line) {
            $fields = array_map('trim', str_getcsv($line, $delimiter));

            if ($i === 0 && in_array(self::fold($fields[0] ?? ''), ['dominio', 'domain', 'hostname', 'nome'], true)) {
                continue;
            }

            $parsed[] = $fields;
        }

        $hosts = array_map(fn (array $fields) => DomainNameList::normalize($fields[0] ?? ''), $parsed);
        $domains = Domain::query()->whereIn('domain', array_filter($hosts))->get()->keyBy('domain');
        $rows = [];

        foreach ($parsed as $i => $fields) {
            $host = $hosts[$i];
            $domain = $host ? $domains->get($host) : null;
            $resolved = $this->resolve($fields[1] ?? '');
            $place = trim($fields[2] ?? '');
            $errors = $resolved['errors'];

            if ($host === null) {
                $errors[] = 'non è un nome a dominio';
            } elseif ($domain === null) {
                $errors[] = 'non c\'è in Domini: puntalo prima da Nomi a dominio';
            }

            if ($resolved['company'] === null && $resolved['product'] === null && $place === '' && ! $errors) {
                $errors[] = 'né categoria né luogo';
            }

            $rows[] = [
                'id' => $domain?->id,
                'domain' => $host ?? ($fields[0] ?? ''),
                'company' => $resolved['company'],
                'product' => $resolved['product'],
                'place' => $place !== '' ? $place : null,
                'errors' => $errors,
                'note' => 'dal CSV',
            ];
        }

        return $rows;
    }

    /**
     * Righe con il suggerimento automatico per i domini dati.
     *
     * @param  iterable<Domain>  $domains
     * @return list<array>
     */
    public function rowsFromSuggestions(iterable $domains): array
    {
        $rows = [];

        foreach ($domains as $domain) {
            $suggestion = $this->suggest($domain->domain);
            $nothing = $suggestion['company'] === null && $suggestion['product'] === null && $suggestion['place'] === null;

            $rows[] = [
                'id' => $domain->id,
                'domain' => $domain->domain,
                'company' => $suggestion['company'] ? [$suggestion['company']] : null,
                'product' => $suggestion['product'] ? [$suggestion['product']] : null,
                'place' => $suggestion['place'],
                'errors' => $nothing ? ['nessun suggerimento dal nome'] : [],
                'note' => $suggestion['note'],
            ];
        }

        return $rows;
    }

    /** Righe che si possono applicare: dominio trovato, nessun errore. */
    public static function applicable(array $row): bool
    {
        return $row['id'] !== null && $row['errors'] === [];
    }

    /**
     * Imposta categorie e luogo sui domini delle righe. Il lato (aziende,
     * prodotti, luogo) con null resta com'è. Con $activate, accende solo i
     * domini che dopo l'assegnazione hanno almeno una categoria o un luogo:
     * senza, aprirebbero tutto KSM.
     *
     * @param  list<array>  $rows
     * @param  list<int>  $skip  domini da non toccare
     * @return array{updated: int, unchanged: int, activated: int}
     */
    public function apply(array $rows, bool $activate = false, array $skip = []): array
    {
        $result = ['updated' => 0, 'unchanged' => 0, 'activated' => 0];
        $rows = array_filter($rows, fn (array $row) => self::applicable($row) && ! in_array($row['id'], $skip, true));
        $domains = Domain::query()->whereIn('id', array_column($rows, 'id'))->get()->keyBy('id');

        foreach ($rows as $row) {
            $domain = $domains->get($row['id']);

            if ($domain === null) {
                continue;
            }

            if ($row['company'] !== null) {
                $domain->company_category_ids = $row['company'];
            }

            if ($row['product'] !== null) {
                $domain->product_category_ids = $row['product'];
            }

            if ($row['place'] !== null) {
                $domain->filter_place = $row['place'];
            }

            $hasFilter = ! empty($domain->company_category_ids) || ! empty($domain->product_category_ids) || filled($domain->filter_place);

            if ($activate && $hasFilter && ! $domain->is_active) {
                $domain->is_active = true;
                $result['activated']++;
            }

            if ($domain->isDirty()) {
                $domain->save();
                $result['updated']++;
            } else {
                $result['unchanged']++;
            }
        }

        return $result;
    }
}
