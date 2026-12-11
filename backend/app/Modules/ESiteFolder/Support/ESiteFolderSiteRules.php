<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ESiteFolderSiteRules
{
    /** @var list<string> */
    public const REGIONS = ['NCR', 'NLZ', 'SLZ', 'VIS', 'MIN'];

    /** @var list<string> */
    public const MNOS = ['GLOBE', 'SMART', 'DITO'];

    /** @var list<string> */
    public const STATUSES = ['RFI', 'WIP', 'KIV', 'Not Doable'];

    /** @var list<string> */
    public const SITE_TYPES = ['Greenfield', 'Rooftop', 'Small cell', 'Macro', 'GBT', 'RTT', 'SC'];

    /** @var list<string> */
    public const SORT_FIELDS = [
        'anchor_site_id',
        'tco_site_id',
        'mno',
        'region',
        'territory',
        'site_type',
        'city',
        'status',
        'current_milestone',
        'last_step_date',
        'created_at',
    ];

    /** @var list<string> */
    public const EXPORT_COLUMNS = [
        'anchor_site_id',
        'tco_site_id',
        'mno',
        'region',
        'territory',
        'site_type',
        'city',
        'status',
        'current_milestone',
        'last_step_date',
    ];

    public static function anchorPattern(): string
    {
        return '/^[A-Za-z0-9][A-Za-z0-9._-]*$/';
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function listRules(): array
    {
        $sorts = [];
        foreach (self::SORT_FIELDS as $field) {
            $sorts[] = $field.':asc';
            $sorts[] = $field.':desc';
        }

        return [
            'region' => ['sometimes', 'nullable', 'string', Rule::in(self::REGIONS)],
            'territory' => ['sometimes', 'nullable', 'string', 'max:64'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(self::STATUSES)],
            'mno' => ['sometimes', 'nullable', 'string', Rule::in(self::MNOS)],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in($sorts)],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function createRules(): array
    {
        return [
            'anchor_site_id' => ['required', 'string', 'max:128', 'regex:'.self::anchorPattern()],
            'tco_site_id' => ['sometimes', 'nullable', 'string', 'max:128'],
            'search_ring' => ['sometimes', 'nullable', 'string', 'max:128'],
            'region' => ['required', 'string', Rule::in(self::REGIONS)],
            'mno' => ['required', 'string', Rule::in(self::MNOS)],
            'territory' => ['sometimes', 'nullable', 'string', 'max:64'],
            'site_type' => ['sometimes', 'nullable', 'string', Rule::in(self::SITE_TYPES)],
            'city' => ['sometimes', 'nullable', 'string', 'max:128'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(self::STATUSES)],
            'current_milestone' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:6'],
            'last_step_date' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /**
     * Site-directory import. `anchor_site_ids` stays for a Site ID list.
     * `sites` carries the other directory columns on the same row.
     *
     * @return array<string, list<mixed>>
     */
    public static function importRequestRules(): array
    {
        $column = ['sometimes', 'nullable', 'string', 'max:500'];

        return [
            'anchor_site_ids' => ['required_without:sites', 'prohibits:sites', 'array', 'min:1', 'max:500'],
            'anchor_site_ids.*' => ['required', 'string', 'max:128'],
            'sites' => ['required_without:anchor_site_ids', 'array', 'min:1', 'max:500'],
            'sites.*.anchor_site_id' => ['required', 'string', 'max:128'],
            'sites.*.tco_site_id' => $column,
            'sites.*.search_ring' => $column,
            'sites.*.region' => $column,
            'sites.*.mno' => $column,
            'sites.*.territory' => $column,
            'sites.*.city' => $column,
            'sites.*.site_type' => $column,
            'sites.*.status' => $column,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<array<string, mixed>>
     */
    public static function importRows(array $validated): array
    {
        if (isset($validated['sites']) && is_array($validated['sites'])) {
            return array_values($validated['sites']);
        }

        $ids = is_array($validated['anchor_site_ids'] ?? null) ? $validated['anchor_site_ids'] : [];

        return array_map(
            static fn (mixed $id): array => ['anchor_site_id' => is_string($id) ? $id : ''],
            $ids,
        );
    }

    /**
     * @param  list<string>  $fields
     */
    public static function normalizeStrings(Request $request, array $fields): void
    {
        $merged = [];
        foreach ($fields as $field) {
            if (! $request->exists($field)) {
                continue;
            }
            $value = $request->input($field);
            if (! is_string($value)) {
                continue;
            }
            $trimmed = trim($value);
            $merged[$field] = $trimmed === '' ? null : $trimmed;
        }

        if ($merged !== []) {
            $request->merge($merged);
        }
    }
}
