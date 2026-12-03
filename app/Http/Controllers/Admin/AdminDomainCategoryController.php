<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanyCategory;
use App\Models\Domain;
use App\Models\ProductCategory;
use App\Support\Domains\CategoryAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Categorie e luogo dei domini, assegnati a molti insieme.
 *
 * Le proposte (da CSV, dal nome del dominio) si mostrano prima in anteprima
 * e si applicano solo dopo. Righe e domini scelti restano per due ore nella
 * cache sotto un codice: con mille domini, rimandarli a ogni passaggio nel
 * modulo supererebbe il limite di campi che PHP accetta.
 */
class AdminDomainCategoryController extends Controller
{
    private const KEEP_HOURS = 2;

    public function index(Request $request): View
    {
        $assignment = new CategoryAssignment;
        $selection = $this->selection((string) $request->query('s'));

        return view('admin.domains.categories', [
            'selection' => $selection,
            'token' => $selection === null ? null : (string) $request->query('s'),
            'companyCategories' => $assignment->labels('company'),
            'productCategories' => $assignment->labels('product'),
            'withoutCategory' => Domain::query()->where('type', 'home')->count(),
        ]);
    }

    /** I suggerimenti dal nome per i domini scelti, o per tutti quelli senza categoria né luogo. */
    public function suggest(Request $request): View|RedirectResponse
    {
        $selection = $this->selection((string) $request->query('s'));

        $domains = Domain::query()
            ->when($selection !== null, fn ($q) => $q->whereIn('id', $selection), fn ($q) => $q->where('type', 'home'))
            ->orderBy('domain')
            ->get();

        if ($domains->isEmpty()) {
            return redirect()->route('admin.domains.categories')->with('error', 'Non ci sono domini a cui suggerire una categoria.');
        }

        return $this->preview((new CategoryAssignment)->rowsFromSuggestions($domains), 'Suggerimenti dal nome');
    }

    /** Anteprima di un CSV `dominio;categoria;luogo`, incollato o caricato. */
    public function csv(Request $request): View|RedirectResponse
    {
        $request->validate([
            'elenco' => ['nullable', 'string', 'max:500000'],
            'file' => ['nullable', 'file', 'mimes:txt,csv', 'max:2048'],
        ]);

        $text = (string) $request->input('elenco');
        if ($request->hasFile('file')) {
            $text .= "\n".file_get_contents($request->file('file')->getRealPath());
        }

        $rows = (new CategoryAssignment)->rowsFromCsv($text);

        if ($rows === []) {
            return back()->withInput()->withErrors(['elenco' => 'Incolla almeno una riga: dominio;categoria;luogo']);
        }

        return $this->preview($rows, 'Righe del CSV');
    }

    /** Il CSV delle proposte in anteprima, da correggere in un foglio e ricaricare. */
    public function export(Request $request): StreamedResponse|RedirectResponse
    {
        $rows = $this->cachedRows((string) $request->input('token'));

        if ($rows === null) {
            return redirect()->route('admin.domains.categories')->with('error', 'Le proposte sono scadute: rigenerale.');
        }

        $assignment = new CategoryAssignment;

        return response()->streamDownload(function () use ($rows, $assignment) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['dominio', 'categoria', 'luogo'], ';');

            foreach ($rows as $row) {
                fputcsv($out, [$row['domain'], $assignment->cell($row['company'], $row['product']), $row['place'] ?? ''], ';');
            }

            fclose($out);
        }, 'domini-categorie.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Applica le righe in anteprima, tranne quelle messe da parte. */
    public function apply(Request $request): RedirectResponse
    {
        $request->validate(['token' => ['required', 'string'], 'skip' => ['nullable', 'array'], 'skip.*' => ['integer']]);

        $rows = $this->cachedRows((string) $request->input('token'));

        if ($rows === null) {
            return redirect()->route('admin.domains.categories')->with('error', 'Le proposte sono scadute: rigenerale.');
        }

        $result = (new CategoryAssignment)->apply($rows, $request->boolean('activate'), array_map('intval', (array) $request->input('skip', [])));
        Cache::forget($this->rowsKey((string) $request->input('token')));

        return redirect()->route('admin.domains.index')->with('success', $this->summary($result));
    }

    /** Le stesse categorie e lo stesso luogo a tutti i domini scelti in elenco. */
    public function chosen(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'company_category_ids' => ['nullable', 'array'],
            'company_category_ids.*' => ['integer', 'exists:'.(new CompanyCategory)->getTable().',id'],
            'product_category_ids' => ['nullable', 'array'],
            'product_category_ids.*' => ['integer', 'exists:'.(new ProductCategory)->getTable().',id'],
            'filter_place' => ['nullable', 'string', 'max:120'],
        ]);

        $selection = $this->selection((string) $request->input('token'));

        if ($selection === null) {
            return redirect()->route('admin.domains.categories')->with('error', 'La scelta dei domini è scaduta: selezionali di nuovo.');
        }

        $company = array_map('intval', (array) $request->input('company_category_ids', [])) ?: null;
        $product = array_map('intval', (array) $request->input('product_category_ids', [])) ?: null;
        $place = trim((string) $request->input('filter_place')) ?: null;

        if ($company === null && $product === null && $place === null) {
            return back()->withErrors(['company_category_ids' => 'Scegli almeno una categoria o un luogo.']);
        }

        $rows = Domain::query()->whereIn('id', $selection)->get()->map(fn (Domain $domain) => [
            'id' => $domain->id, 'domain' => $domain->domain, 'company' => $company, 'product' => $product,
            'place' => $place, 'errors' => [], 'note' => 'scelte a mano',
        ])->all();

        $result = (new CategoryAssignment)->apply($rows, $request->boolean('activate'));

        return redirect()->route('admin.domains.index')->with('success', $this->summary($result));
    }

    /** Ricorda i domini scelti in un elenco e dà il codice per ritrovarli. */
    public static function rememberSelection(array $ids): string
    {
        $token = Str::random(24);
        Cache::put('domain-assign-selection:'.$token, array_map('intval', $ids), now()->addHours(self::KEEP_HOURS));

        return $token;
    }

    /** @return list<int>|null */
    private function selection(string $token): ?array
    {
        return $token === '' ? null : Cache::get('domain-assign-selection:'.$token);
    }

    private function rowsKey(string $token): string
    {
        return 'domain-assign-rows:'.$token;
    }

    /** @return list<array>|null */
    private function cachedRows(string $token): ?array
    {
        return $token === '' ? null : Cache::get($this->rowsKey($token));
    }

    private function preview(array $rows, string $title): View
    {
        $token = Str::random(24);
        Cache::put($this->rowsKey($token), $rows, now()->addHours(self::KEEP_HOURS));
        $assignment = new CategoryAssignment;

        return view('admin.domains.categories-preview', [
            'title' => $title,
            'token' => $token,
            'rows' => $rows,
            'applicable' => count(array_filter($rows, CategoryAssignment::applicable(...))),
            'assignment' => $assignment,
        ]);
    }

    private function summary(array $result): string
    {
        $message = trans_choice(':count dominio aggiornato|:count domini aggiornati', $result['updated']);

        if ($result['unchanged']) {
            $message .= '; '.trans_choice(':count già a posto|:count già a posto', $result['unchanged']);
        }

        if ($result['activated']) {
            $message .= '; '.trans_choice(':count acceso|:count accesi', $result['activated']);
        }

        return $message.'. Verifica DNS e certificato dei domini resta quella di prima: lanciala da qui sotto se serve.';
    }
}
