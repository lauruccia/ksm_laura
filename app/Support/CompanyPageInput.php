<?php

namespace App\Support;

use Illuminate\Validation\Rule;

final class CompanyPageInput
{
    public const MAX_SECTIONS = 12;

    public static function prepare(\Illuminate\Http\Request $request): void
    {
        $sections = $request->input('site_sections');
        if (! is_array($sections)) return;
        foreach ($sections as &$section) {
            if (is_array($section) && is_string($section['content'] ?? null) && strlen($section['content']) <= 10000) {
                $section['content'] = RichText::clean($section['content']);
            }
        }
        $request->merge(['site_sections' => $sections]);
    }

    /** Modello e colore sono del solo amministratore: $layout li abilita. */
    public static function rules(bool $layout = false): array
    {
        return ($layout ? [
            'site_template' => ['nullable', Rule::in(array_keys(SiteTemplate::choices()))],
            'site_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'site_color_default' => ['nullable', 'boolean'],
        ] : []) + [
            'site_headline' => ['nullable', 'string', 'max:180'],
            'site_intro' => ['nullable', 'string', 'max:600'],
            'site_sections' => ['nullable', 'array', 'max:'.self::MAX_SECTIONS],
            'site_sections.*' => ['array:title,content'],
            'site_sections.*.title' => ['nullable', 'required_with:site_sections.*.content', 'string', 'max:160'],
            'site_sections.*.content' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /** Mantiene i campi non inviati, anche nei vecchi client di aggiornamento. */
    public static function clean(array $data): array
    {
        $result = array_intersect_key($data, array_flip(['site_template', 'site_color', 'site_headline', 'site_intro']));
        foreach ($result as $field => $value) {
            $result[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }
        if (! empty($data['site_color_default'])) {
            $result['site_color'] = null;
        }
        if (array_key_exists('site_sections', $data)) {
            $result['site_sections'] = collect($data['site_sections'] ?? [])
                ->filter(fn (array $section) => trim((string) ($section['title'] ?? '')) !== '')
                ->map(fn (array $section) => [
                    'title' => trim($section['title']),
                    'content' => RichText::clean($section['content'] ?? null),
                ])->values()->all();
        }

        return $result;
    }
}
