<?php

namespace App\Support;

use App\Http\Controllers\CompanyController;
use App\Models\Company;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CompanyPagePreview
{
    public static function render(Request $request, Company $company, bool $layout = false): View
    {
        abort_unless($company->hasPage(), 403);
        CompanyPageInput::prepare($request);
        $data = $request->validate(CompanyPageInput::rules($layout) + [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'exists:company_categories,id'],
            'company_description' => ['nullable', 'string', 'max:10000'],
            'preview_context' => ['nullable', Rule::in(['company', 'platform'])],
        ]);
        $preview = clone $company;
        $preview->forceFill(CompanyPageInput::clean($data) + array_intersect_key($data, array_flip(['name', 'category_id'])));
        if (array_key_exists('company_description', $data)) {
            $preview->company_description = RichText::clean($data['company_description']);
        }
        $preview->unsetRelations();
        $tenant = app(TenantContext::class);
        if (($data['preview_context'] ?? 'company') === 'company') {
            $tenant->useCompany($preview);
        }

        return app(CompanyController::class)->page($preview, $tenant, app(CompanySeo::class), true);
    }
}
