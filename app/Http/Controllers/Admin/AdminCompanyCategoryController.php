<?php

namespace App\Http\Controllers\Admin;

use App\Models\CompanyCategory;
use App\Support\CategoryIcon;
use App\Support\SiteTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCompanyCategoryController extends AdminCategoryController
{
    protected string $model = CompanyCategory::class;

    protected string $title = 'Categorie aziende';

    protected string $routePrefix = 'admin.company_categories';

    /** Il sito originale ha categorie aziende anche al terzo livello. */
    protected int $maxLevels = 3;

    protected string $itemsRelation = 'companies';

    protected string $itemsLabel = 'aziende';

    protected string $itemLabel = 'azienda';

    protected function fields(): array
    {
        return parent::fields() + [
            'icon' => [
                'label' => 'Icona',
                'type' => 'select',
                'empty' => 'Automatica',
                'hint' => 'Compare sui biglietti delle aziende. Automatica: quella della categoria superiore.',
            ],
            'site_template' => [
                'label' => 'Modello del sito',
                'type' => 'select',
                'empty' => 'Automatico',
                'hint' => 'Come si presenta il sito delle aziende di questa categoria e delle sue sottocategorie. Automatico: quello della categoria superiore; senza nessuno, il modello Essenziale.',
            ],
        ];
    }

    protected function formData(): array
    {
        return parent::formData() + ['icon' => CategoryIcon::CHOICES, 'site_template' => SiteTemplate::choices()];
    }

    protected function rules(Request $request, ?Model $record = null): array
    {
        return parent::rules($request, $record) + [
            'icon' => ['nullable', Rule::in(array_keys(CategoryIcon::CHOICES))],
            'site_template' => ['nullable', Rule::in(array_keys(SiteTemplate::choices()))],
        ];
    }
}
