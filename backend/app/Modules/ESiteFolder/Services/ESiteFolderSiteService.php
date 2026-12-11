<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Support\ESiteFolderSiteRules;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ESiteFolderSiteService extends AbstractDomainService
{
    /** @var array<int, string> */
    private const EXPORT_MILESTONE_HEADINGS = [
        1 => '01 Endorsement & Planning',
        2 => '02 Site Acquisition (SAQ)',
        3 => '03 Pre-construction (Engineering & Design)',
        4 => '04 Permitting',
        5 => '05 Construction & Implementation',
        6 => '06 RFTI, Site License, Billing & Handover',
        7 => '07 Project Governance & Contract Controls (Events)',
    ];

    /** @var array<int, array{header: string, name: string, cell: string}> */
    private const EXPORT_MILESTONE_COLORS = [
        1 => ['header' => 'FF1D4E89', 'name' => 'FFD6E4F5', 'cell' => 'FFF4F8FC'],
        2 => ['header' => 'FF0F6E6E', 'name' => 'FFD5EFEB', 'cell' => 'FFF3FBFA'],
        3 => ['header' => 'FF8A5A00', 'name' => 'FFF8E8C8', 'cell' => 'FFFDF8EE'],
        4 => ['header' => 'FF5C4B8A', 'name' => 'FFE6E0F4', 'cell' => 'FFF7F5FB'],
        5 => ['header' => 'FF1F6B3A', 'name' => 'FFD9F0E3', 'cell' => 'FFF3FBF6'],
        6 => ['header' => 'FF3D4C5C', 'name' => 'FFE4E8ED', 'cell' => 'FFF6F7F9'],
        7 => ['header' => 'FF8C3A4B', 'name' => 'FFF6DDE3', 'cell' => 'FFFDF6F8'],
    ];

    public function __construct(
        Dispatcher $events,
        private readonly TenantActivityLogger $audit,
        private readonly ESiteFolderRequirementService $requirements,
    ) {
        parent::__construct($events);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)->paginate(
            (int) $filters['per_page'],
            ['*'],
            'page',
            (int) $filters['page'],
        );
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input, ?Authenticatable $actor): ESiteFolderSite
    {
        return $this->transaction(function () use ($input, $actor): ESiteFolderSite {
            $anchor = (string) $input['anchor_site_id'];
            if (ESiteFolderSite::query()->where('anchor_site_id', $anchor)->exists()) {
                throw ValidationException::withMessages([
                    'anchor_site_id' => 'This site ID is already in the directory.',
                ]);
            }

            try {
                $site = ESiteFolderSite::query()->create([
                    'anchor_site_id' => $anchor,
                    'tco_site_id' => $input['tco_site_id'] ?? null,
                    'mno' => $this->optionalLabel($input['mno'] ?? null),
                    'region' => $this->optionalLabel($input['region'] ?? null),
                    'territory' => $input['territory'] ?? null,
                    'site_type' => $input['site_type'] ?? null,
                    'city' => $input['city'] ?? null,
                    'search_ring' => $input['search_ring'] ?? null,
                    'status' => $input['status'] ?? 'WIP',
                    'current_milestone' => $input['current_milestone'] ?? null,
                    'last_step_date' => $input['last_step_date'] ?? null,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'anchor_site_id' => 'This site ID is already in the directory.',
                ]);
            }

            $this->requirements->seed($site, $actor);

            $this->audit->record(
                module: 'esitefolder',
                action: 'site.created',
                summary: 'Added site '.$site->anchor_site_id.' to the directory.',
                entityType: 'esf_site',
                entityId: (string) $site->id,
                entityLabel: $site->anchor_site_id,
                actor: $actor,
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );
            $this->logInfo('esitefolder site created', ['anchor_site_id' => $site->anchor_site_id]);

            return $site;
        });
    }

    /**
     * Preview directory rows. Nothing is stored.
     * A Site ID list still works. Filled TCO, MNO, and the other columns are kept.
     *
     * @param  list<array<string, mixed>>  $incoming
     * @return list<array{
     *     anchor_site_id: string,
     *     tco_site_id: ?string,
     *     search_ring: ?string,
     *     region: ?string,
     *     mno: ?string,
     *     territory: ?string,
     *     city: ?string,
     *     site_type: ?string,
     *     status: ?string,
     *     ready: bool,
     *     action: ?string,
     *     reason: ?string
     * }>
     */
    public function importPlan(array $incoming): array
    {
        $existing = [];
        foreach (ESiteFolderSite::query()->pluck('anchor_site_id') as $anchor) {
            $existing[strtoupper((string) $anchor)] = true;
        }

        $seen = [];
        $rows = [];
        foreach ($incoming as $input) {
            $row = $this->directoryRow($input);
            $anchor = $row['anchor_site_id'];
            if ($anchor === '') {
                continue;
            }
            if (strlen($anchor) > 128 || preg_match(ESiteFolderSiteRules::anchorPattern(), $anchor) !== 1) {
                $row['reason'] = 'Use letters, numbers, dots, hyphens, or underscores.';
                $rows[] = $row;

                continue;
            }
            $key = strtoupper($anchor);
            if (isset($seen[$key])) {
                $row['reason'] = 'This Site ID is repeated in the list.';
                $rows[] = $row;

                continue;
            }
            $seen[$key] = true;
            if ($row['reason'] === null) {
                $row['ready'] = true;
                $row['action'] = isset($existing[$key]) ? 'update' : 'create';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Add new Site IDs and update directory columns when the Site ID already exists.
     * Uploaded documents stay on the site. A blank cell does not clear an existing value.
     *
     * @param  list<array<string, mixed>>  $incoming
     * @return array{created: int, updated: int, skipped: list<array{anchor_site_id: string, reason: string}>}
     */
    public function importList(array $incoming, ?Authenticatable $actor): array
    {
        $created = 0;
        $updated = 0;
        $skipped = [];
        foreach ($this->importPlan($incoming) as $row) {
            if (! $row['ready']) {
                $skipped[] = [
                    'anchor_site_id' => $row['anchor_site_id'],
                    'reason' => (string) $row['reason'],
                ];

                continue;
            }
            if (($row['action'] ?? null) === 'update' && $this->applyImportUpdate($row, $actor)) {
                $updated++;

                continue;
            }
            try {
                $this->create([
                    'anchor_site_id' => $row['anchor_site_id'],
                    'tco_site_id' => $row['tco_site_id'],
                    'search_ring' => $row['search_ring'],
                    'region' => $row['region'],
                    'mno' => $row['mno'],
                    'territory' => $row['territory'],
                    'city' => $row['city'],
                    'site_type' => $row['site_type'],
                    'status' => $row['status'] ?? 'WIP',
                ], $actor);
                $created++;
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();
                $skipped[] = [
                    'anchor_site_id' => $row['anchor_site_id'],
                    'reason' => is_string($message) && $message !== '' ? $message : 'This Site ID was not added.',
                ];
            }
        }

        return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped];
    }

    /**
     * Write the filled directory columns onto the site with this Site ID.
     * The Site ID itself, milestone, and filed documents are left as they are.
     *
     * @param  array<string, mixed>  $row
     */
    private function applyImportUpdate(array $row, ?Authenticatable $actor): bool
    {
        $anchor = strtoupper((string) $row['anchor_site_id']);
        $site = ESiteFolderSite::query()
            ->whereRaw('UPPER(anchor_site_id) = ?', [$anchor])
            ->first();
        if ($site === null) {
            return false;
        }

        $changes = [];
        foreach (['tco_site_id', 'search_ring', 'region', 'mno', 'territory', 'city', 'site_type', 'status'] as $column) {
            $value = $row[$column] ?? null;
            if (! is_string($value) || $value === '') {
                continue;
            }
            if ((string) $site->getAttribute($column) === $value) {
                continue;
            }
            $changes[$column] = ['from' => $site->getAttribute($column), 'to' => $value];
            $site->setAttribute($column, $value);
        }

        if ($changes === []) {
            return true;
        }

        $site->save();
        $this->audit->record(
            module: 'esitefolder',
            action: 'site.updated',
            summary: 'Updated site '.$site->anchor_site_id.' from the directory import.',
            entityType: 'esf_site',
            entityId: (string) $site->id,
            entityLabel: $site->anchor_site_id,
            actor: $actor,
            changes: $changes,
            category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
            severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
        );

        return true;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *     anchor_site_id: string,
     *     tco_site_id: ?string,
     *     search_ring: ?string,
     *     region: ?string,
     *     mno: ?string,
     *     territory: ?string,
     *     city: ?string,
     *     site_type: ?string,
     *     status: ?string,
     *     ready: bool,
     *     action: ?string,
     *     reason: ?string
     * }
     */
    private function directoryRow(array $input): array
    {
        $checks = [
            'tco_site_id' => $this->limitedText($input['tco_site_id'] ?? null, 128, 'TCO must be 128 characters or fewer.'),
            'search_ring' => $this->limitedText($input['search_ring'] ?? null, 128, 'Search ring must be 128 characters or fewer.'),
            'territory' => $this->limitedText($input['territory'] ?? null, 64, 'Territory must be 64 characters or fewer.'),
            'city' => $this->limitedText($input['city'] ?? null, 128, 'City must be 128 characters or fewer.'),
            'region' => $this->choice($input['region'] ?? null, ESiteFolderSiteRules::REGIONS, 'Region must be NCR, NLZ, SLZ, VIS, or MIN.'),
            'mno' => $this->choice($input['mno'] ?? null, ESiteFolderSiteRules::MNOS, 'MNO must be GLOBE, SMART, or DITO.'),
            'site_type' => $this->choice($input['site_type'] ?? null, ESiteFolderSiteRules::SITE_TYPES, 'Site type must be Greenfield, Rooftop, Small cell, Macro, GBT, RTT, or SC.'),
            'status' => $this->choice($input['status'] ?? null, ESiteFolderSiteRules::STATUSES, 'Status must be RFI, WIP, KIV, or Not Doable.'),
        ];

        $reason = null;
        $values = [];
        foreach ($checks as $key => $check) {
            $values[$key] = $check['value'];
            if ($reason === null && $check['reason'] !== null) {
                $reason = $check['reason'];
            }
        }

        return [
            'anchor_site_id' => trim((string) ($input['anchor_site_id'] ?? '')),
            'tco_site_id' => $values['tco_site_id'],
            'search_ring' => $values['search_ring'],
            'region' => $values['region'],
            'mno' => $values['mno'],
            'territory' => $values['territory'],
            'city' => $values['city'],
            'site_type' => $values['site_type'],
            'status' => $values['status'],
            'ready' => false,
            'action' => null,
            'reason' => $reason,
        ];
    }

    /**
     * @return array{value: ?string, reason: ?string}
     */
    private function limitedText(mixed $value, int $max, string $reason): array
    {
        $text = $this->optionalLabel($this->asText($value));
        if ($text === null) {
            return ['value' => null, 'reason' => null];
        }
        if (strlen($text) > $max) {
            return ['value' => null, 'reason' => $reason];
        }

        return ['value' => $text, 'reason' => null];
    }

    /**
     * @param  list<string>  $options
     * @return array{value: ?string, reason: ?string}
     */
    private function choice(mixed $value, array $options, string $reason): array
    {
        $text = $this->optionalLabel($this->asText($value));
        if ($text === null) {
            return ['value' => null, 'reason' => null];
        }
        foreach ($options as $option) {
            if (strcasecmp($text, $option) === 0) {
                return ['value' => $option, 'reason' => null];
            }
        }

        return ['value' => null, 'reason' => $reason];
    }

    private function asText(mixed $value): mixed
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $value;
    }

    private function optionalLabel(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    public function find(string $id): ESiteFolderSite
    {
        $site = ESiteFolderSite::query()->whereKey($id)->first();
        abort_if($site === null, 404);

        return $site;
    }

    /**
     * Site-by-document grid. Row 1 repeats the milestone across its documents.
     * Row 2 is the document name. Each later row is one site.
     *
     * @param  array<string, mixed>  $filters
     * @return list<list<string>>
     */
    public function exportMatrix(array $filters, int $limit): array
    {
        $items = ESiteFolderRegisterItem::query()->orderBy('sort_order')->get();
        $milestones = [''];
        $documents = [[
            'text' => 'Site ID',
            'fill' => 'FFF3F4F6',
            'size' => 9,
            'wrap' => true,
        ]];
        foreach ($items as $item) {
            $number = (int) $item->milestone;
            $heading = self::EXPORT_MILESTONE_HEADINGS[$number]
                ?? str_pad((string) $number, 2, '0', STR_PAD_LEFT).' '.(string) $item->milestone_label;
            $milestones[] = $this->exportBandCell($heading, $number, 'header');
            $documents[] = $this->exportBandCell((string) $item->name, $number, 'name');
        }

        $sites = $this->filtered($filters)->limit($limit)->get();
        $statusBySite = [];
        $filesBySite = [];
        if ($sites->isNotEmpty()) {
            $requirements = ESiteFolderSiteRequirement::query()
                ->whereIn('esf_site_id', $sites->modelKeys())
                ->get(['esf_site_id', 'register_code', 'status']);
            foreach ($requirements as $requirement) {
                $statusBySite[(string) $requirement->esf_site_id][(string) $requirement->register_code] = (string) $requirement->status;
            }
            $files = ESiteFolderFile::query()
                ->whereIn('esf_site_id', $sites->modelKeys())
                ->orderByDesc('version')
                ->orderByDesc('id')
                ->get(['id', 'esf_site_id', 'register_code', 'disk']);
            foreach ($files as $file) {
                $key = (string) $file->esf_site_id.'|'.(string) $file->register_code;
                if (! isset($filesBySite[$key])) {
                    $filesBySite[$key] = [
                        'count' => 0,
                        'id' => (string) $file->id,
                        'disk' => (string) $file->disk,
                    ];
                }
                $filesBySite[$key]['count']++;
            }
        }

        $origin = rtrim((string) ($filters['app_origin'] ?? config('toweros.tenant_app_url')), '/');
        $rows = [$milestones, $documents];
        foreach ($sites as $site) {
            $siteUrl = $origin.'/esitefolder/sites/'.$site->id;
            $line = [[
                'text' => (string) $site->anchor_site_id,
                'link' => $siteUrl,
                'tip' => 'Open the site',
                'underline' => true,
            ]];
            foreach ($items as $item) {
                $status = $statusBySite[(string) $site->id][(string) $item->code] ?? null;
                $stored = $filesBySite[(string) $site->id.'|'.(string) $item->code] ?? null;
                $count = (int) ($stored['count'] ?? 0);
                $link = null;
                if ($count > 0 && isset($stored['id'])) {
                    $text = $this->exportFileLabel((string) $site->anchor_site_id, (string) $item->code, (string) $item->name);
                    if ((string) ($stored['disk'] ?? '') === (string) config('toweros.esitefolder.general_disk')) {
                        $link = $origin.'/esitefolder/files/'.$stored['id'];
                    }
                } else {
                    $text = $this->exportStatus($item, $status);
                }
                $cell = $this->exportBandCell($text, (int) $item->milestone, 'cell');
                if ($link !== null) {
                    $cell['link'] = $link;
                    $cell['tip'] = $count === 1 ? 'Open the PDF' : 'Open the latest of '.$count.' files';
                    $cell['underline'] = true;
                }
                $line[] = $cell;
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /**
     * @param  string|array<string, mixed>  $cell
     */
    public static function exportPlainCell(string|array $cell): string
    {
        if (! is_array($cell)) {
            return $cell;
        }

        $text = (string) ($cell['text'] ?? '');
        $link = (string) ($cell['link'] ?? '');
        if ($link === '') {
            return $text;
        }

        return '=HYPERLINK("'.str_replace('"', '""', $link).'","'.str_replace('"', '""', $text).'")';
    }

    /**
     * @return array<string, mixed>
     */
    private function exportBandCell(string $text, int $milestone, string $band): array
    {
        $colors = self::EXPORT_MILESTONE_COLORS[$milestone] ?? self::EXPORT_MILESTONE_COLORS[6];
        $cell = [
            'text' => $text,
            'fill' => $colors[$band] ?? $colors['cell'],
        ];
        if ($band === 'header') {
            $cell['color'] = 'FFFFFFFF';
            $cell['size'] = 9;
            $cell['wrap'] = true;
        } elseif ($band === 'name') {
            $cell['size'] = 9;
            $cell['wrap'] = true;
        }

        return $cell;
    }

    private function exportFileLabel(string $anchor, string $code, string $name): string
    {
        $name = trim((string) preg_replace('/[\r\n\t]+/', ' ', $name));
        $label = $anchor.'_'.$code.'_'.$name;

        if (mb_strlen($label) > 255) {
            return mb_substr($label, 0, 252).'...';
        }

        return $label;
    }

    private function exportStatus(ESiteFolderRegisterItem $item, ?string $status): string
    {
        if ($status === ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION) {
            $status = ESiteFolderSiteRequirement::STATUS_UPLOADED;
        }

        return match ($status) {
            ESiteFolderSiteRequirement::STATUS_UPLOADED => 'Uploaded',
            ESiteFolderSiteRequirement::STATUS_VERIFIED => 'Verified',
            ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD => 'Pending upload',
            ESiteFolderSiteRequirement::STATUS_REJECTED => 'Rejected',
            ESiteFolderSiteRequirement::STATUS_UNCONFIRMED => 'Unconfirmed',
            ESiteFolderSiteRequirement::STATUS_NOT_APPLICABLE => 'Not applicable',
            default => $item->scope === 'event'
                ? ''
                : ($item->scope === 'batch' || $item->applies_to === 'All' || str_starts_with((string) $item->applies_to, 'All (')
                    ? 'Pending upload'
                    : 'Unconfirmed'),
        };
    }

    /**
     * @param  Collection<int, ESiteFolderSite>  $sites
     * @return list<array<string, mixed>>
     */
    public function presentMany(Collection $sites): array
    {
        $percents = $this->requirements->percentMap(
            $sites->pluck('id')->map(static fn ($id): string => (string) $id)->all(),
        );

        return $sites
            ->map(fn (ESiteFolderSite $site): array => $this->present($site, false, $percents))
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function territories(): array
    {
        return ESiteFolderSite::query()
            ->whereNotNull('territory')
            ->where('territory', '!=', '')
            ->distinct()
            ->orderBy('territory')
            ->pluck('territory')
            ->map(static fn ($value): string => (string) $value)
            ->values()
            ->all();
    }

    /**
     * @param  array<string, int>|null  $percentMap
     * @return array<string, mixed>
     */
    public function present(ESiteFolderSite $site, bool $detail = false, ?array $percentMap = null): array
    {
        $id = (string) $site->id;
        $row = [
            'id' => $id,
            'anchor_site_id' => (string) $site->anchor_site_id,
            'tco_site_id' => $site->tco_site_id,
            'mno' => (string) $site->mno,
            'region' => (string) $site->region,
            'territory' => $site->territory,
            'site_type' => $site->site_type,
            'city' => $site->city,
            'search_ring' => $site->search_ring,
            'status' => (string) $site->status,
            'current_milestone' => $site->current_milestone,
            'last_step_date' => $site->last_step_date?->toDateString(),
            'completion_percent' => $percentMap !== null
                ? ($percentMap[$id] ?? null)
                : $this->requirements->percentFor($id),
        ];

        if (! $detail) {
            return $row;
        }

        return [
            ...$row,
            'lessor_type' => $site->lessor_type,
            'within_hoa' => $this->nullableBool($site->within_hoa),
            'community_info' => $this->nullableBool($site->community_info),
            'neighbor_consent' => $this->nullableBool($site->neighbor_consent),
            'flood_cert' => $this->nullableBool($site->flood_cert),
            'caap' => $this->nullableBool($site->caap),
            'denr' => $this->nullableBool($site->denr),
            'dc_power' => $this->nullableBool($site->dc_power),
            'site_id' => $site->site_id,
            'rollout_program_id' => $site->rollout_program_id,
            'created_at' => $site->created_at?->toIso8601String(),
            'updated_at' => $site->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ESiteFolderSite>
     */
    public function filtered(array $filters): Builder
    {
        $query = ESiteFolderSite::query();
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $inner) use ($like): void {
                foreach (['anchor_site_id', 'tco_site_id', 'city', 'territory'] as $column) {
                    $inner->orWhereRaw($column.' LIKE ? ESCAPE ?', [$like, '\\']);
                }
            });
        }

        foreach (['region', 'territory', 'status', 'mno'] as $field) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where($field, $value);
            }
        }

        $ids = $filters['ids'] ?? null;
        if (is_array($ids) && $ids !== []) {
            $query->whereIn('id', $ids);
        }

        [$column, $direction] = $this->sortPair(isset($filters['sort']) ? (string) $filters['sort'] : null);

        return $query->orderBy($column, $direction)->orderBy('id');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function sortPair(?string $sort): array
    {
        $sort = $sort !== null && $sort !== '' ? $sort : 'anchor_site_id:asc';
        [$field, $direction] = array_pad(explode(':', $sort, 2), 2, 'asc');
        if (! in_array($field, ESiteFolderSiteRules::SORT_FIELDS, true) || ! in_array($direction, ['asc', 'desc'], true)) {
            throw ValidationException::withMessages([
                'sort' => 'That sort is not available.',
            ]);
        }

        return [$field, $direction];
    }

    private function nullableBool(mixed $value): ?bool
    {
        if ($value === null) {
            return null;
        }

        return (bool) $value;
    }
}
