<?php

namespace App\Support;

use App\Models\Company;
use App\Support\Images\ImageStore;
use Illuminate\Support\Str;

final class CompanyPagePresentation
{
    public static function make(Company $company, TenantContext $tenant, string $template): array
    {
        $filled = fn ($value) => trim((string) $value, " \t-–—./") === '' ? null : trim((string) $value);
        $contacts = $company->allows(PlanCapabilities::CONTACT_CARD);
        $description = $company->allows(PlanCapabilities::DESCRIPTION) || $company->allows(PlanCapabilities::SHOWCASE);
        $gallery = $company->allows(PlanCapabilities::GALLERY) ? array_values(array_filter((array) $company->offer_gallery)) : [];
        $banner = $company->allows(PlanCapabilities::BANNER) ? $company->banner : null;
        $logo = $company->allows(PlanCapabilities::LOGO) ? $company->logo : null;
        // Come nella Vetrina: gli orari sono una funzione della vetrina del piano.
        $hours = $company->allows(PlanCapabilities::SHOWCASE) ? WorkingHours::normalize((array) $company->working_hours) : [];
        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $company->company_description), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $website = $contacts ? $filled($company->website) : null;
        $website = $website && ! preg_match('#^https?://#i', $website) ? 'https://'.$website : $website;
        $website = $website && in_array(strtolower((string) parse_url($website, PHP_URL_SCHEME)), ['http', 'https'], true) ? $website : null;
        $sections = $description ? collect((array) $company->site_sections)
            ->filter(fn ($section) => is_array($section) && $filled($section['title'] ?? null))
            ->values()->map(fn ($section, $i) => [
                'title' => $section['title'], 'content' => $section['content'] ?? null,
                'image' => isset($gallery[$i]) ? asset('storage/'.ImageStore::thumb($gallery[$i])) : null,
            ])->all() : [];

        return [
            'definition' => SiteTemplate::definition($template),
            'showDescription' => $description && (bool) $filled($company->company_description),
            'headline' => $description ? ($filled($company->site_headline) ?: $company->name) : $company->name,
            'lead' => $description ? ($filled($company->site_intro) ?: ($plain !== '' ? Str::limit($plain, 200) : null)) : null,
            'pageSections' => $sections,
            'gallery' => $gallery,
            'heroImage' => ($banner ?: ($gallery[0] ?? null)) ? asset('storage/'.($banner ?: ImageStore::thumb($gallery[0]))) : null,
            'companyLogoUrl' => $logo ? asset('storage/'.ImageStore::thumb($logo)) : null,
            'phone' => $contacts ? $filled($company->phone) : null,
            'email' => $contacts ? $filled($company->email) : null,
            'address' => $contacts ? $filled($company->address) : null,
            'websiteUrl' => $website,
            'place' => collect([$filled($company->city), $filled($company->region)])->filter()->unique()->implode(', '),
            'hours' => $hours,
            'status' => WorkingHours::status($hours),
            'hasMap' => $contacts && $company->latitude !== null && $company->longitude !== null,
            'canReview' => $company->allows(PlanCapabilities::REVIEWS),
            'seoText' => $plain,
            'pageUrl' => $tenant->isCompanySite() ? route('home') : route('companies.show', $company->slug),
        ];
    }
}
