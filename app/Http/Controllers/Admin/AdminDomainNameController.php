<?php

namespace App\Http\Controllers\Admin;

use App\Console\Commands\CheckDomainOwnership;
use App\Models\Domain;
use App\Models\DomainName;
use App\Support\BulkSelection;
use App\Support\DomainNameList;
use App\Support\Domains\DomainLocator;
use App\Support\Domains\DomainPairing;
use App\Support\Domains\HostingServers;
use App\Support\Domains\Ownership\DomainOwnership;
use App\Support\Domains\Ownership\DomainOwnershipChecker;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Nomi a dominio del portafoglio KSM: elenco, modifica e aggiunta in blocco. */
class AdminDomainNameController extends AdminResourceController
{
    protected string $model = DomainName::class;

    protected string $title = 'Nomi a dominio';

    protected string $routePrefix = 'admin.domain_names';

    protected function fields(): array
    {
        return [
            'name' => ['label' => 'Nome a dominio (senza www)', 'type' => 'text'],
            'category' => ['label' => 'Tema', 'type' => 'select', 'empty' => 'Scelto in automatico'],
            'is_active' => ['label' => 'Visibile nella pagina pubblica', 'type' => 'checkbox'],
        ];
    }

    protected function formData(): array
    {
        return ['category' => collect(DomainNameList::themes())->mapWithKeys(fn ($theme) => [$theme => $theme])->all()];
    }

    protected function headerLinks(): array
    {
        return ['Aggiungi più nomi' => route('admin.domain_names.import')];
    }

    protected function columns(): array
    {
        return ['name' => __('Nome'), 'extension' => __('Estensione'), 'category' => __('Tema'), 'pointing' => __('Puntamento')]
            + (DomainName::hasOwnershipColumns() ? ['ownership_label' => __('Proprietà')] : [])
            + ['is_active' => __('Visibile')];
    }

    protected function bulkActions(): array
    {
        return ['point' => 'Punta a KSM (crea in Domini)', 'point_assign' => 'Punta a KSM e proponi le categorie']
            + (DomainName::hasOwnershipColumns() ? ['check_ownership' => 'Controlla se sono ancora miei'] : [])
            + ['delete' => 'Elimina'];
    }

    protected function rowActions(): array
    {
        return DomainName::hasOwnershipColumns() ? [['Proprietà', 'admin.domain_names.ownership', 'PATCH']] : [];
    }

    /** Controlla un solo nome: IP, nameserver e registrar. */
    public function checkOwnership(Request $request, DomainOwnershipChecker $checker): RedirectResponse
    {
        abort_unless(DomainName::hasOwnershipColumns(), 404);

        $name = CheckDomainOwnership::store($this->record($request), $checker);

        return back()->with(
            $name->ownership === DomainOwnership::MINE ? 'success' : 'warning',
            $name->name.': '.$name->ownership_note
        );
    }

    /** Cosa dice la colonna Proprietà. */
    private static function ownershipLabel(DomainName $name): string
    {
        return match ($name->ownership) {
            DomainOwnership::MINE => 'Nostro',
            DomainOwnership::ELSEWHERE => 'NON PIÙ NOSTRO: '.Str::limit((string) $name->ownership_note, 110),
            DomainOwnership::UNKNOWN => 'Da verificare: '.Str::limit((string) $name->ownership_note, 90),
            default => 'Non controllato',
        };
    }

    /** Per ogni nome, lo stato del dominio omonimo in Domini, se c'è. */
    protected function prepareRows(Collection $records): void
    {
        $domains = Domain::query()->whereIn('domain', $records->pluck('name'))->get()->keyBy('domain');

        foreach ($records as $record) {
            $domain = $domains->get($record->name);

            $record->pointing = $domain === null
                ? 'Non puntato'
                : $domain->connectionLabel().($domain->is_active ? '' : ' (non attivo)');
            // Prima di eliminare: se il nome è anche in Domini, la conferma lo dice.
            $record->delete_confirm = $domain === null
                ? null
                : $record->name.' è anche in Domini e lì resta, puntato a KSM. Eliminare lo stesso da Nomi a dominio?';
            // Un dominio puntato a KSM e verificato è nostro, qualunque cosa dica un controllo vecchio.
            $connected = $domain?->dns_verified_at !== null;
            $record->ownership_label = $connected ? 'Nostro (puntato a KSM)' : self::ownershipLabel($record);
            $record->row_class = match (true) {
                ! $connected && $record->ownership === DomainOwnership::ELSEWHERE => 'is-lost',
                $domain === null => 'is-unpointed',
                ! $domain->is_active => 'is-pointed-off',
                default => null,
            };
        }
    }

    /**
     * Punta a KSM i nomi scelti: per ognuno crea il dominio in Domini, che poi
     * si verifica come gli altri (DNS e certificato). Nasce non attivo e senza
     * filtro: finché non si sceglie la categoria, il dominio non deve aprire
     * tutto KSM.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $request->validate(BulkSelection::rules(['point', 'point_assign', 'check_ownership', 'delete'], onlySelected: ['delete']), BulkSelection::messages());

        $query = BulkSelection::query($request, DomainName::query(), $this->filters(...));

        if ($request->input('action') === 'delete') {
            $stillPointed = DomainPairing::inDomains((clone $query)->pluck('name')->all());
            $count = BulkSelection::deleteEach($query);

            return back()->with('success', trans_choice(':count elemento eliminato.|:count elementi eliminati.', $count))
                ->with('warning', DomainPairing::warningAfterNameDelete($stillPointed));
        }

        if ($request->input('action') === 'check_ownership') {
            abort_unless(DomainName::hasOwnershipColumns(), 404);

            return $this->checkOwnershipBatch($query);
        }

        // Prima di puntare si guarda dove sono oggi: un dominio gia' in uso su un altro
        // server non va spostato per sbaglio. Si decide nella pagina del controllo.
        $token = Str::random(24);
        Cache::put(self::POINT_KEY.$token, [
            'action' => $request->input('action'),
            'names' => (clone $query)->pluck('name')->all(),
        ], now()->addHours(2));

        return redirect()->route('admin.domain_names.point_check', ['s' => $token]);
    }

    /**
     * Controlla i nomi scelti, dai mai controllati ai più vecchi, finché basta il tempo.
     * I restanti li prende il giro automatico (ogni dieci minuti).
     */
    private function checkOwnershipBatch(Builder $query): RedirectResponse
    {
        $checker = app(DomainOwnershipChecker::class);
        $total = (clone $query)->count();
        $deadline = microtime(true) + self::CHECK_SECONDS;
        $done = 0;
        $lost = 0;

        foreach ($query->orderByRaw('ownership_checked_at IS NOT NULL')->orderBy('ownership_checked_at')->orderBy('id')->limit(100)->get() as $name) {
            if (microtime(true) > $deadline) {
                break;
            }

            $lost += CheckDomainOwnership::store($name, $checker)->ownership === DomainOwnership::ELSEWHERE ? 1 : 0;
            $done++;
        }

        $message = trans_choice(':count nome controllato|:count nomi controllati', $done).' su '.$total
            .($lost ? ', di cui '.trans_choice(':count non più nostro|:count non più nostri', $lost) : '').'.'
            .($done < $total ? ' Gli altri li controlla da solo il sistema, qualche minuto alla volta; oppure ripeti il comando.' : '');

        return back()->with($lost ? 'warning' : 'success', $message);
    }

    /** Chiave della scelta in attesa del controllo. */
    private const POINT_KEY = 'domain-point:';

    /** Quanto puo' durare, al massimo, una pagina di controlli DNS. */
    private const CHECK_SECONDS = 20;

    /**
     * Mostra dove punta ogni nome scelto, con un consiglio. Gli esiti restano in
     * cache: se i nomi sono tanti e il tempo finisce, basta ricaricare per
     * proseguire da dove si era arrivati.
     */
    public function pointCheck(Request $request, DomainLocator $locator): View|RedirectResponse
    {
        $token = (string) $request->query('s');
        $pending = Cache::get(self::POINT_KEY.$token);

        if (! $pending) {
            return redirect()->route('admin.domain_names.index')->with('error', 'La scelta è scaduta: seleziona di nuovo i nomi.');
        }

        $present = Domain::query()->whereIn('domain', $pending['names'])->pluck('domain')->flip();
        $deadline = microtime(true) + self::CHECK_SECONDS;
        $rows = [];
        $unchecked = 0;

        foreach ($pending['names'] as $name) {
            if ($present->has($name)) {
                $rows[] = ['name' => $name, 'present' => true, 'location' => null];

                continue;
            }

            $location = Cache::get('domain-location:'.$name);

            if (! $location && microtime(true) < $deadline) {
                $location = $locator->locate($name);
                Cache::put('domain-location:'.$name, $location, now()->addHours(6));
            }

            $unchecked += $location ? 0 : 1;
            $rows[] = ['name' => $name, 'present' => false, 'location' => $location];
        }

        return view('admin.domain-names.point-check', [
            'title' => 'Controllo prima di puntare',
            'token' => $token,
            'action' => $pending['action'],
            'rows' => $rows,
            'unchecked' => $unchecked,
            'servers' => HostingServers::all(),
        ]);
    }

    /** Crea in Domini i nomi controllati, tranne quelli saltati. */
    public function pointConfirm(Request $request): RedirectResponse
    {
        $request->validate(['token' => ['required', 'string'], 'skip' => ['nullable', 'array'], 'skip.*' => ['string', 'max:190']]);

        $token = (string) $request->input('token');
        $pending = Cache::get(self::POINT_KEY.$token);

        if (! $pending) {
            return redirect()->route('admin.domain_names.index')->with('error', 'La scelta è scaduta: seleziona di nuovo i nomi.');
        }

        $skipped = array_values(array_intersect($pending['names'], (array) $request->input('skip', [])));
        $names = array_values(array_diff($pending['names'], $skipped));

        $created = 0;
        $already = 0;
        $existing = Domain::query()->whereIn('domain', $names)->pluck('domain')->flip();

        foreach ($names as $name) {
            if ($existing->has($name)) {
                $already++;

                continue;
            }

            Domain::create(['name' => $name, 'domain' => $name, 'is_active' => false]);
            $created++;
        }

        Cache::forget(self::POINT_KEY.$token);

        $message = trans_choice(':count dominio creato in Domini|:count domini creati in Domini', $created)
            .($created ? ' (non attivi: scegli la categoria e attivali da lì)' : '').'; '
            .trans_choice(':count già presente|:count già presenti', $already)
            .($skipped ? '; '.trans_choice(':count saltato perché già in uso altrove|:count saltati perché già in uso altrove', count($skipped)) : '').'.';

        // "Punta e proponi": si passa subito ai suggerimenti per i domini appena scelti.
        if ($pending['action'] === 'point_assign') {
            $selection = AdminDomainCategoryController::rememberSelection(Domain::query()->whereIn('domain', $names)->pluck('id')->all());

            return redirect()->route('admin.domains.categories.suggest', ['s' => $selection])->with('success', $message);
        }

        return redirect()->route('admin.domain_names.index')->with('success', $message);
    }

    /** Elimina il nome e, se è anche in Domini, lo ricorda: lì resta e continua a puntare a KSM. */
    public function destroy(Request $request): RedirectResponse
    {
        $name = $this->record($request);
        $stillPointed = DomainPairing::inDomains([$name->name]);
        $name->delete();

        return redirect()->route("$this->routePrefix.index")
            ->with('success', __('Elemento eliminato.'))
            ->with('warning', DomainPairing::warningAfterNameDelete($stillPointed));
    }

    protected function messages(): array
    {
        return ['name.unique' => 'Questo nome a dominio è già presente nell\'elenco: non lo aggiungo due volte.'];
    }

    protected function rules(Request $request, ?Model $record = null): array
    {
        // Il controllo dei doppioni deve vedere il nome ripulito, non "WWW.Pub.it ".
        if ($request->has('name')) {
            $request->merge(['name' => DomainNameList::normalize((string) $request->input('name')) ?? $request->input('name')]);
        }

        return [
            'name' => ['required', 'string', 'max:190', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/',
                Rule::unique('domain_names', 'name')->ignore($record)],
            'category' => ['nullable', 'string', 'max:80'],
            'is_active' => ['boolean'],
        ];
    }

    protected function transform(array $data, Request $request, ?Model $record = null): array
    {
        $data['category'] = $data['category'] ?? null ?: DomainNameList::theme($data['name']);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    public function filters(Builder $query, Request $request): Builder
    {
        return $query
            ->when($request->string('cerca')->toString(), fn ($q, $term) => $q->matching($term))
            ->when($request->string('puntamento')->toString(), fn ($q, $state) => match ($state) {
                'non_puntati' => $q->whereNotIn('name', Domain::query()->select('domain')),
                'puntati' => $q->whereIn('name', Domain::query()->select('domain')),
                'da_accendere' => $q->whereIn('name', Domain::query()->where('is_active', false)->select('domain')),
                'non_nostri' => DomainName::hasOwnershipColumns() ? $q->where('ownership', DomainOwnership::ELSEWHERE) : $q,
                'da_controllare' => DomainName::hasOwnershipColumns() ? $q->where(fn ($w) => $w->whereNull('ownership')->orWhere('ownership', DomainOwnership::UNKNOWN)) : $q,
                default => $q,
            });
    }

    /** Tutti, non puntati, puntati e da accendere, con quanti sono (seguono la ricerca). */
    protected function filterTabs(Request $request): array
    {
        $count = fn (string $state) => $this->filters(DomainName::query(), $request->duplicate(array_merge($request->query(), ['puntamento' => $state])))->count();

        $ownership = DomainName::hasOwnershipColumns() ? [
            ['param' => 'puntamento', 'value' => 'non_nostri', 'label' => 'Non più nostri', 'count' => $count('non_nostri'), 'tone' => 'danger'],
            ['param' => 'puntamento', 'value' => 'da_controllare', 'label' => 'Proprietà da controllare', 'count' => $count('da_controllare')],
        ] : [];

        return [
            ['param' => 'puntamento', 'value' => '', 'label' => 'Tutti', 'count' => $count('')],
            ['param' => 'puntamento', 'value' => 'non_puntati', 'label' => 'Non puntati', 'count' => $count('non_puntati'), 'tone' => 'warn'],
            ['param' => 'puntamento', 'value' => 'puntati', 'label' => 'Puntati', 'count' => $count('puntati')],
            ['param' => 'puntamento', 'value' => 'da_accendere', 'label' => 'Puntati e spenti', 'count' => $count('da_accendere')],
            ...$ownership,
        ];
    }

    public function index(Request $request): View
    {
        $records = $this->filters($this->model::query(), $request)
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        $this->prepareRows($records->getCollection());

        return view('admin.resource.index', ['records' => $records, 'filterTabs' => $this->filterTabs($request)] + $this->shared());
    }

    /** Il modulo per incollare tanti nomi insieme. */
    public function import(): View
    {
        return view('admin.domain-names.import', ['themes' => DomainNameList::themes()]);
    }

    public function storeImport(Request $request): RedirectResponse
    {
        $request->validate([
            'elenco' => ['nullable', 'string', 'max:500000'],
            'file' => ['nullable', 'file', 'mimes:txt,csv', 'max:2048'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);

        // Testo incollato e file si leggono ognuno per conto suo: uno può essere
        // l'esportazione CSV di Serverplan, l'altro l'elenco copiato da SupportHost.
        $sources = [(string) $request->input('elenco')];
        if ($request->hasFile('file')) {
            $sources[] = (string) file_get_contents($request->file('file')->getRealPath());
        }

        $parsed = ['valid' => [], 'invalid' => [], 'skipped' => [], 'duplicates' => 0];
        foreach ($sources as $source) {
            $one = DomainNameList::parseSource($source);

            foreach ($one['valid'] as $host) {
                if (isset($parsed['valid'][$host])) {
                    $parsed['duplicates']++;
                } else {
                    $parsed['valid'][$host] = $host;
                }
            }

            $parsed['invalid'] = [...$parsed['invalid'], ...$one['invalid']];
            $parsed['skipped'] = [...$parsed['skipped'], ...$one['skipped']];
            $parsed['duplicates'] += $one['duplicates'];
        }

        if ($parsed['valid'] === [] && $parsed['invalid'] === [] && $parsed['skipped'] === []) {
            return back()->withInput()->withErrors(['elenco' => 'Incolla almeno un nome a dominio, uno per riga.']);
        }

        $existing = DomainName::query()->whereIn('name', array_keys($parsed['valid']))->pluck('name')->all();
        $new = array_diff_key($parsed['valid'], array_flip($existing));
        $forced = trim((string) $request->input('category'));
        $now = now();

        foreach (array_chunk($new, 200, true) as $chunk) {
            DomainName::query()->insertOrIgnore(array_map(fn (string $host) => [
                'name' => $host,
                'extension' => DomainNameList::extension($host),
                'category' => $forced !== '' ? $forced : DomainNameList::theme($host),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ], array_values($chunk)));
        }

        return redirect()->route('admin.domain_names.index')
            ->with('success', $this->importSummary(count($new), $existing, $parsed));
    }

    /**
     * Il riepilogo dell'aggiunta: quanti nomi sono entrati, quanti c'erano già
     * e, per gli scarti, il motivo con i primi nomi di ogni gruppo.
     *
     * @param  list<string>  $existing  nomi che c'erano già
     * @param  array{invalid: list<string>, skipped: list<array{host: string, reason: string}>, duplicates: int}  $parsed
     */
    private function importSummary(int $added, array $existing, array $parsed): string
    {
        sort($existing);
        $message = trans_choice(':count nome aggiunto|:count nomi aggiunti', $added).'; '
            .trans_choice(':count già presente|:count già presenti', count($existing))
            // I nomi già presenti si elencano: non vengono toccati né duplicati.
            .($existing ? ' ('.implode(', ', array_slice($existing, 0, 15)).(count($existing) > 15 ? ' e altri '.(count($existing) - 15) : '').')' : '');

        if ($parsed['duplicates'] > 0) {
            $message .= '; '.trans_choice(':count ripetuto nell\'elenco|:count ripetuti nell\'elenco', $parsed['duplicates']);
        }

        $message .= '.';

        $groups = [];
        foreach ($parsed['skipped'] as $row) {
            $groups[ucfirst(preg_replace('/ \(.*\)$/', '', $row['reason']))][] = $row['host'];
        }

        if ($parsed['invalid']) {
            $groups['Non validi'] = $parsed['invalid'];
        }

        if ($groups) {
            $message .= ' Scartati: '.collect($groups)->map(fn (array $hosts, string $reason) => $reason.' ('.count($hosts).': '
                .implode(', ', array_slice($hosts, 0, 8)).(count($hosts) > 8 ? '…' : '').')')->implode('; ').'.';
        }

        return $message;
    }
}
