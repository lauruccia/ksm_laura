<?php

namespace App\Http\Controllers\Admin;

use App\Models\Domain;
use App\Models\DomainName;
use App\Support\BulkSelection;
use App\Support\DomainNameList;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        return ['name' => __('Nome'), 'extension' => __('Estensione'), 'category' => __('Tema'), 'pointing' => __('Puntamento'), 'is_active' => __('Visibile')];
    }

    protected function bulkActions(): array
    {
        return ['point' => 'Punta a KSM (crea in Domini)', 'point_assign' => 'Punta a KSM e proponi le categorie', 'delete' => 'Elimina'];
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
        $request->validate(BulkSelection::rules(['point', 'point_assign', 'delete'], onlySelected: ['delete']), BulkSelection::messages());

        $query = BulkSelection::query($request, DomainName::query(), $this->filters(...));

        if ($request->input('action') === 'delete') {
            $count = BulkSelection::deleteEach($query);

            return back()->with('success', trans_choice(':count elemento eliminato.|:count elementi eliminati.', $count));
        }

        $created = 0;
        $already = 0;
        $names = $request->input('action') === 'point_assign' ? (clone $query)->pluck('name')->all() : [];

        $query->chunkById(100, function ($names) use (&$created, &$already) {
            $existing = Domain::query()->whereIn('domain', $names->pluck('name'))->pluck('domain')->all();

            foreach ($names as $name) {
                if (in_array($name->name, $existing, true)) {
                    $already++;

                    continue;
                }

                Domain::create(['name' => $name->name, 'domain' => $name->name, 'is_active' => false]);
                $created++;
            }
        });

        $message = trans_choice(':count dominio creato in Domini|:count domini creati in Domini', $created)
            .($created ? ' (non attivi: scegli la categoria e attivali da lì)' : '').'; '
            .trans_choice(':count già presente|:count già presenti', $already).'.';

        // "Punta e proponi": si passa subito ai suggerimenti per i domini appena scelti.
        if ($request->input('action') === 'point_assign') {
            $token = AdminDomainCategoryController::rememberSelection(Domain::query()->whereIn('domain', $names)->pluck('id')->all());

            return redirect()->route('admin.domains.categories.suggest', ['s' => $token])->with('success', $message);
        }

        return back()->with('success', $message);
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
        return $query->when(
            $request->string('cerca')->toString(),
            fn ($q, $term) => $q->matching($term)
        );
    }

    public function index(Request $request): View
    {
        $records = $this->filters($this->model::query(), $request)
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        $this->prepareRows($records->getCollection());

        return view('admin.resource.index', ['records' => $records] + $this->shared());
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
            ->with('success', $this->importSummary(count($new), count($existing), $parsed));
    }

    /**
     * Il riepilogo dell'aggiunta: quanti nomi sono entrati, quanti c'erano già
     * e, per gli scarti, il motivo con i primi nomi di ogni gruppo.
     *
     * @param  array{invalid: list<string>, skipped: list<array{host: string, reason: string}>, duplicates: int}  $parsed
     */
    private function importSummary(int $added, int $existing, array $parsed): string
    {
        $message = trans_choice(':count nome aggiunto|:count nomi aggiunti', $added).'; '
            .trans_choice(':count già presente|:count già presenti', $existing);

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
