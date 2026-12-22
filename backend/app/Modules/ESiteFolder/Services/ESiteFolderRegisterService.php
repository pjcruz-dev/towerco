<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSetting;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Models\ESiteFolderUploadIntent;
use App\Modules\ESiteFolder\Support\ESiteFolderFileRules;
use App\Modules\ESiteFolder\Support\ESiteFolderRegisterCatalog;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ESiteFolderRegisterService extends AbstractDomainService
{
    public function __construct(
        Dispatcher $events,
        private readonly TenantActivityLogger $audit,
    ) {
        parent::__construct($events);
    }

    public function ensureSeeded(?Authenticatable $actor = null): void
    {
        $this->transaction(function () use ($actor): void {
            $existing = ESiteFolderRegisterItem::query()->pluck('code')->all();
            $known = array_fill_keys($existing, true);
            $inserted = 0;

            foreach (ESiteFolderRegisterCatalog::items() as $row) {
                $code = (string) $row['code'];
                if (isset($known[$code])) {
                    continue;
                }

                ESiteFolderRegisterItem::query()->create($row);
                $inserted++;
            }

            if (! ESiteFolderSetting::query()->where('singleton', true)->exists()) {
                ESiteFolderSetting::query()->create([
                    'singleton' => true,
                    'max_size_kb' => null,
                    'batch_reference' => null,
                ]);
            }

            if ($inserted === 0) {
                return;
            }

            $this->audit->record(
                module: 'esitefolder',
                action: 'register.seeded',
                summary: 'Inserted missing eSiteFolder register codes.',
                entityType: 'esf_register_item',
                actor: $actor,
                metadata: ['inserted' => $inserted],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );
            $this->logInfo('esitefolder register codes inserted', ['inserted' => $inserted]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function foundation(): array
    {
        $settings = ESiteFolderSetting::query()->where('singleton', true)->first();

        return [
            'register_count' => ESiteFolderRegisterItem::query()->count(),
            'batch_count' => ESiteFolderRegisterItem::query()->where('scope', 'batch')->count(),
            'site_level_count' => ESiteFolderRegisterItem::query()->where('scope', 'site')->count(),
            'event_count' => ESiteFolderRegisterItem::query()->where('scope', 'event')->count(),
            'general_count' => ESiteFolderRegisterItem::query()->where('library', 'general')->count(),
            'restricted_count' => ESiteFolderRegisterItem::query()->where('library', 'restricted')->count(),
            'restricted_recommended_count' => ESiteFolderRegisterItem::query()->where('library', 'restricted_recommended')->count(),
            'conditional_site_count' => ESiteFolderRegisterItem::query()
                ->where('scope', 'site')
                ->where('applies_to', '!=', 'All')
                ->count(),
            'settings' => [
                'max_size_kb' => $settings?->max_size_kb,
                'batch_reference' => $settings?->batch_reference,
            ],
            'overview' => $this->overview(),
        ];
    }

    /**
     * A stored milestone wins. Otherwise the site sits on the first stage that still needs a file.
     *
     * @param  Collection<int, ESiteFolderSite>  $sites
     * @param  Collection<int, ESiteFolderRegisterItem>  $items
     * @param  array<string, array<string, string>>  $statusBySite
     * @return array{0: array<int, list<array<string, string>>>, 1: list<array<string, string>>}
     */
    private function placeSites(Collection $sites, Collection $items, array $statusBySite): array
    {
        $byMilestone = $items->where('scope', 'site')->groupBy(static fn (ESiteFolderRegisterItem $item): int => (int) $item->milestone);
        $filed = [
            ESiteFolderSiteRequirement::STATUS_UPLOADED,
            ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION,
            ESiteFolderSiteRequirement::STATUS_VERIFIED,
        ];
        $placed = [];
        $unplaced = [];

        foreach ($sites as $site) {
            $card = [
                'id' => (string) $site->id,
                'anchor_site_id' => (string) $site->anchor_site_id,
                'status' => (string) $site->status,
            ];
            $stored = $site->current_milestone;
            if ($stored !== null && (int) $stored >= 1 && (int) $stored <= 7) {
                $placed[(int) $stored][] = $card;

                continue;
            }

            $stage = null;
            $lastApplicable = null;
            foreach ($byMilestone as $number => $stageItems) {
                $open = false;
                $applicable = false;
                foreach ($stageItems as $item) {
                    $status = $statusBySite[(string) $site->id][(string) $item->code] ?? null;
                    if ($status === ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION) {
                        $status = ESiteFolderSiteRequirement::STATUS_UPLOADED;
                    }
                    if ($status === null) {
                        $status = $item->applies_to === 'All' || str_starts_with((string) $item->applies_to, 'All (')
                            ? ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD
                            : ESiteFolderSiteRequirement::STATUS_UNCONFIRMED;
                    }
                    if (in_array($status, ESiteFolderSiteRequirement::EXCLUDED_FROM_COMPLETION, true)) {
                        continue;
                    }
                    $applicable = true;
                    $lastApplicable = (int) $number;
                    if (! in_array($status, $filed, true)) {
                        $open = true;
                    }
                }
                if ($applicable && $open) {
                    $stage = (int) $number;
                    break;
                }
            }
            $stage ??= $lastApplicable;
            if ($stage === null) {
                $unplaced[] = $card;

                continue;
            }
            $placed[$stage][] = $card;
        }

        return [$placed, $unplaced];
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $sites = ESiteFolderSite::query()->orderBy('anchor_site_id')->get();
        $items = ESiteFolderRegisterItem::query()->orderBy('sort_order')->get();
        $requirements = ESiteFolderSiteRequirement::query()->get(['esf_site_id', 'register_code', 'status']);
        $statusBySite = [];
        foreach ($requirements as $requirement) {
            $statusBySite[(string) $requirement->esf_site_id][(string) $requirement->register_code] = (string) $requirement->status;
        }
        $filledSlots = $this->filledSlots();

        [$placed, $unplaced] = $this->placeSites($sites, $items, $statusBySite);

        $milestones = [];
        $filedTotal = 0;
        $waitingTotal = 0;
        for ($number = 1; $number <= 7; $number++) {
            $stageItems = $items->where('milestone', $number)->values();
            $first = $stageItems->first();
            $label = $first instanceof ESiteFolderRegisterItem
                ? (string) preg_replace('/^\d+\s+/', '', (string) $first->milestone_label)
                : '';
            $kind = $number === 1 ? 'batch' : ($number === 7 ? 'event' : 'site');
            $filed = 0;
            $waiting = 0;
            $added = 0;
            $siteCount = $sites->count();
            $passes = max($siteCount, 1);

            for ($pass = 0; $pass < $passes; $pass++) {
                $site = $siteCount === 0 ? null : $sites[$pass];
                $siteId = $site === null ? null : (string) $site->id;
                foreach ($stageItems as $item) {
                    $status = $siteId === null ? null : ($statusBySite[$siteId][(string) $item->code] ?? null);
                    if ($item->scope === 'event') {
                        if ($status !== null) {
                            $added++;
                        }

                        continue;
                    }
                    if ($status === ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION) {
                        $status = ESiteFolderSiteRequirement::STATUS_UPLOADED;
                    }
                    if ($item->scope === 'site' && $siteId !== null) {
                        [$slotFiled, $slotWaiting] = $this->siteSlotCounts($item, $siteId, $status, $filledSlots);
                        $filed += $slotFiled;
                        $waiting += $slotWaiting;

                        continue;
                    }
                    if ($status === null) {
                        if ($item->scope === 'batch' || $item->applies_to === 'All') {
                            $waiting++;
                        }

                        continue;
                    }
                    if (in_array($status, [
                        ESiteFolderSiteRequirement::STATUS_UPLOADED,
                        ESiteFolderSiteRequirement::STATUS_VERIFIED,
                    ], true)) {
                        $filed++;

                        continue;
                    }
                    if (in_array($status, [
                        ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD,
                        ESiteFolderSiteRequirement::STATUS_REJECTED,
                    ], true)) {
                        $waiting++;
                    }
                }
            }

            $denominator = $kind === 'event'
                ? $stageItems->count() * $passes
                : $filed + $waiting;
            $progress = $kind === 'event' ? $added : $filed;
            $percent = $denominator > 0 ? (int) round($progress * 100 / $denominator) : 0;
            if ($progress > 0 && $percent < 1) {
                $percent = 1;
            }
            $filedTotal += $filed;
            $waitingTotal += $waiting;

            $milestones[] = [
                'number' => $number,
                'label' => $label,
                'kind' => $kind,
                'gates' => $stageItems->pluck('gate')->unique()->values()->all(),
                'document_count' => $stageItems->count(),
                'filed' => $filed,
                'waiting' => $waiting,
                'added' => $kind === 'event' ? $added : null,
                'percent' => $percent,
                'sites' => $placed[$number] ?? [],
            ];
        }

        return [
            'site_count' => $sites->count(),
            'filed' => $filedTotal,
            'waiting' => $waitingTotal,
            'unplaced_sites' => $unplaced,
            'milestones' => $milestones,
        ];
    }

    /**
     * Current files, one slot per site, document, and sub-code. Older versions stay out.
     *
     * @return array<string, array<string, array<string, true>>>
     */
    private function filledSlots(): array
    {
        $slots = [];
        $files = ESiteFolderFile::query()
            ->whereNotNull('esf_site_id')
            ->get(['esf_site_id', 'register_code', 'sub_code']);

        foreach ($files as $file) {
            $subCode = strtoupper(trim((string) ($file->sub_code ?? '')));
            $slots[(string) $file->esf_site_id][(string) $file->register_code][$subCode] = true;
        }

        return $slots;
    }

    /**
     * A site document is counted once per sub-code. A file fills its sub-code.
     * A required sub-code with no file stays waiting, even when a sibling has a file.
     * Batch documents keep one count for the whole document.
     *
     * @param  array<string, array<string, array<string, true>>>  $filledSlots
     * @return array{0: int, 1: int}
     */
    private function siteSlotCounts(
        ESiteFolderRegisterItem $item,
        string $siteId,
        ?string $status,
        array $filledSlots,
    ): array {
        $open = $status === null
            ? $item->applies_to === 'All'
            : in_array($status, [
                ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD,
                ESiteFolderSiteRequirement::STATUS_REJECTED,
                ESiteFolderSiteRequirement::STATUS_UPLOADED,
                ESiteFolderSiteRequirement::STATUS_VERIFIED,
            ], true);
        if (! $open) {
            return [0, 0];
        }

        $required = $this->requiredSubCodes($item);
        $filled = array_keys($filledSlots[$siteId][(string) $item->code] ?? []);
        $filledSet = array_fill_keys($filled, true);

        if ($required === []) {
            $count = count($filledSet);

            return $count > 0 ? [$count, 0] : [0, 1];
        }

        $filed = 0;
        $waiting = 0;
        foreach ($required as $tag) {
            if (isset($filledSet[$tag])) {
                $filed++;
            } else {
                $waiting++;
            }
        }
        foreach ($filled as $tag) {
            if (! in_array($tag, $required, true)) {
                $filed++;
            }
        }

        return [$filed, $waiting];
    }

    /**
     * @return list<string>
     */
    private function requiredSubCodes(ESiteFolderRegisterItem $item): array
    {
        $required = [];
        foreach (ESiteFolderFileRules::subCodeList($item->sub_codes) as $row) {
            if ($row['proposed']) {
                continue;
            }
            $required[] = strtoupper($row['tag']);
        }

        return array_values(array_unique($required));
    }

    /**
     * @param  array{library?: string, scope?: string}  $filters
     * @return list<array<string, mixed>>
     */
    public function filtered(array $filters): array
    {
        $query = ESiteFolderRegisterItem::query()->orderBy('sort_order');
        $this->applyFilters($query, $filters);

        return $query->get()
            ->map(fn (ESiteFolderRegisterItem $item): array => $this->present($item))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(ESiteFolderRegisterItem $item): array
    {
        return [
            'id' => $item->id,
            'code' => $item->code,
            'name' => $item->name,
            'gate' => $item->gate,
            'milestone' => $item->milestone,
            'milestone_label' => $item->milestone_label,
            'applies_to' => $item->applies_to,
            'uploaded_by_role' => $item->uploaded_by_role,
            'verified_by_role' => $item->verified_by_role,
            'library' => $item->library,
            'sub_codes' => $item->sub_codes,
            'subcodes_proposed' => $item->subcodes_proposed,
            'wbs' => $item->wbs,
            'notes' => $item->notes,
            'file_name_rule' => $item->file_name_rule,
            'scope' => $item->scope,
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function writeRules(bool $withCode): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'gate' => ['required', 'string', 'max:16'],
            'milestone' => ['required', 'integer', 'min:1', 'max:7'],
            'applies_to' => ['required', 'string', 'max:80'],
            'library' => ['required', 'string', Rule::in(['general', 'restricted', 'restricted_recommended'])],
            'uploaded_by_role' => ['sometimes', 'nullable', 'string', 'max:64'],
            'verified_by_role' => ['sometimes', 'nullable', 'string', 'max:80'],
            'sub_codes' => ['sometimes', 'array', 'max:40'],
            'sub_codes.*.tag' => ['required', 'string', 'max:32'],
            'sub_codes.*.proposed' => ['sometimes', 'boolean'],
            'sub_codes.*.from' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
        if ($withCode) {
            $rules = ['code' => ['required', 'string', 'max:16'], ...$rules];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function store(array $input, ?Authenticatable $actor): ESiteFolderRegisterItem
    {
        return $this->transaction(function () use ($input, $actor): ESiteFolderRegisterItem {
            $code = $this->code($input['code'] ?? null);
            if (ESiteFolderRegisterItem::query()->where('code', $code)->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'This code is already in the register.',
                ]);
            }

            $milestone = (int) $input['milestone'];
            $scope = $this->scopeFor($milestone);
            $subCodes = array_key_exists('sub_codes', $input)
                ? $this->normalizeSubCodes(is_array($input['sub_codes']) ? $input['sub_codes'] : [])
                : [];
            try {
                $item = ESiteFolderRegisterItem::query()->create([
                    'code' => $code,
                    'name' => $this->requiredText($input['name'] ?? null, 'name', 'Document name is required.'),
                    'gate' => $this->gate($input['gate'] ?? null),
                    'milestone' => $milestone,
                    'milestone_label' => $this->milestoneLabel($milestone),
                    'applies_to' => $this->requiredText($input['applies_to'] ?? null, 'applies_to', 'Requirement is required.'),
                    'uploaded_by_role' => $this->optionalText($input['uploaded_by_role'] ?? null) ?? 'PMO',
                    'verified_by_role' => $this->optionalText($input['verified_by_role'] ?? null) ?? 'PMO Head',
                    'library' => (string) $input['library'],
                    'sub_codes' => ESiteFolderFileRules::formatSubCodes($subCodes),
                    'subcodes_proposed' => $this->anyProposed($subCodes),
                    'wbs' => $code,
                    'notes' => null,
                    'file_name_rule' => $this->fileNameRule($scope, $code),
                    'scope' => $scope,
                    'sort_order' => $this->nextSortOrder($milestone),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'code' => 'This code is already in the register.',
                ]);
            }

            $opened = $this->openOnSites($item);
            $this->audit->record(
                module: 'esitefolder',
                action: 'register.created',
                summary: 'Added '.$item->code.' to milestone '.$item->milestone.'.',
                entityType: 'esf_register_item',
                entityId: (string) $item->id,
                entityLabel: $item->code,
                actor: $actor,
                metadata: ['milestone' => $item->milestone, 'sites_opened' => $opened],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );
            $this->logInfo('esitefolder register code created', ['code' => $item->code, 'milestone' => $item->milestone]);

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(ESiteFolderRegisterItem $item, array $input, ?Authenticatable $actor): ESiteFolderRegisterItem
    {
        return $this->transaction(function () use ($item, $input, $actor): ESiteFolderRegisterItem {
            $milestone = (int) $input['milestone'];
            $scope = $this->scopeFor($milestone);
            $before = $this->present($item);
            $item->fill([
                'name' => $this->requiredText($input['name'] ?? null, 'name', 'Document name is required.'),
                'gate' => $this->gate($input['gate'] ?? null),
                'milestone' => $milestone,
                'milestone_label' => $this->milestoneLabel($milestone),
                'applies_to' => $this->requiredText($input['applies_to'] ?? null, 'applies_to', 'Requirement is required.'),
                'uploaded_by_role' => $this->optionalText($input['uploaded_by_role'] ?? null) ?? $item->uploaded_by_role,
                'verified_by_role' => $this->optionalText($input['verified_by_role'] ?? null) ?? $item->verified_by_role,
                'library' => (string) $input['library'],
                'scope' => $scope,
                'file_name_rule' => $this->fileNameRule($scope, (string) $item->code),
            ]);
            if ((int) $before['milestone'] !== $milestone) {
                $item->sort_order = $this->nextSortOrder($milestone);
            }
            $renamed = 0;
            if (array_key_exists('sub_codes', $input)) {
                $subCodes = $this->normalizeSubCodes(is_array($input['sub_codes']) ? $input['sub_codes'] : []);
                $renamed = $this->renameSubCodes($item, $subCodes);
                $item->sub_codes = ESiteFolderFileRules::formatSubCodes($subCodes);
                $item->subcodes_proposed = $this->anyProposed($subCodes);
            }
            $item->save();
            $opened = $this->openOnSites($item);
            $this->audit->record(
                module: 'esitefolder',
                action: 'register.updated',
                summary: 'Updated '.$item->code.' on milestone '.$item->milestone.'.',
                entityType: 'esf_register_item',
                entityId: (string) $item->id,
                entityLabel: $item->code,
                actor: $actor,
                metadata: [
                    'before' => $before,
                    'after' => $this->present($item),
                    'sites_opened' => $opened,
                    'files_renamed' => $renamed,
                ],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return $item->fresh() ?? $item;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{tag: string, proposed: bool, from: ?string}>
     */
    private function normalizeSubCodes(array $rows): array
    {
        $normalized = [];
        $seen = [];
        $seenFrom = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages([
                    'sub_codes' => 'Each sub-code needs a name.',
                ]);
            }

            $tag = strtoupper(trim((string) ($row['tag'] ?? '')));
            if ($tag === '') {
                throw ValidationException::withMessages([
                    'sub_codes' => 'Each sub-code needs a name.',
                ]);
            }
            if (preg_match('/^[A-Z0-9][A-Z0-9-]{0,31}$/', $tag) !== 1) {
                throw ValidationException::withMessages([
                    'sub_codes' => $tag.' is not a valid sub-code. Use letters, numbers, and hyphens.',
                ]);
            }
            if (isset($seen[$tag])) {
                throw ValidationException::withMessages([
                    'sub_codes' => $tag.' is already on this document.',
                ]);
            }
            $seen[$tag] = true;

            $from = strtoupper(trim((string) ($row['from'] ?? '')));
            $from = $from === '' ? null : $from;
            if ($from !== null) {
                if (isset($seenFrom[$from])) {
                    throw ValidationException::withMessages([
                        'sub_codes' => $from.' is renamed more than once.',
                    ]);
                }
                $seenFrom[$from] = true;
            }

            $normalized[] = [
                'tag' => $tag,
                'proposed' => filter_var($row['proposed'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'from' => $from,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array{tag: string, proposed: bool, from: ?string}>  $rows
     */
    private function anyProposed(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row['proposed']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{tag: string, proposed: bool, from: ?string}>  $rows
     */
    private function renameSubCodes(ESiteFolderRegisterItem $item, array $rows): int
    {
        $previous = array_fill_keys(ESiteFolderFileRules::tags($item->sub_codes), true);
        $renamed = 0;
        foreach ($rows as $row) {
            $from = $row['from'];
            if ($from === null || $from === $row['tag']) {
                continue;
            }
            if (! isset($previous[$from])) {
                throw ValidationException::withMessages([
                    'sub_codes' => $from.' is not a sub-code on this document.',
                ]);
            }

            $taken = ESiteFolderFile::query()
                ->where('register_code', $item->code)
                ->whereRaw('UPPER(sub_code) = ?', [$row['tag']])
                ->exists();
            if ($taken) {
                throw ValidationException::withMessages([
                    'sub_codes' => $row['tag'].' already has files. Choose a sub-code that is not in use.',
                ]);
            }

            $renamed += $this->rewriteSubCode($item, $from, $row['tag']);
        }

        return $renamed;
    }

    private function rewriteSubCode(ESiteFolderRegisterItem $item, string $from, string $to): int
    {
        $count = 0;
        $files = ESiteFolderFile::query()
            ->where('register_code', $item->code)
            ->whereRaw('UPPER(sub_code) = ?', [$from])
            ->get();
        foreach ($files as $file) {
            $file->sub_code = $to;
            $file->display_name = ESiteFolderFileRules::renameDisplayName(
                (string) $file->display_name,
                (string) $item->code,
                $from,
                $to,
            );
            $file->save();
            $count++;
        }

        $intents = ESiteFolderUploadIntent::query()
            ->where('register_code', $item->code)
            ->whereNull('consumed_at')
            ->whereRaw('UPPER(sub_code) = ?', [$from])
            ->get();
        foreach ($intents as $intent) {
            $intent->sub_code = $to;
            $intent->display_name = ESiteFolderFileRules::renameDisplayName(
                (string) $intent->display_name,
                (string) $item->code,
                $from,
                $to,
            );
            $intent->save();
        }

        return $count;
    }

    private function openOnSites(ESiteFolderRegisterItem $item): int
    {
        if ($item->scope !== 'site') {
            return 0;
        }

        $status = $item->applies_to === 'All'
            ? ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD
            : ESiteFolderSiteRequirement::STATUS_UNCONFIRMED;
        $known = array_fill_keys(
            ESiteFolderSiteRequirement::query()->where('register_code', $item->code)->pluck('esf_site_id')->all(),
            true,
        );
        $opened = 0;
        foreach (ESiteFolderSite::query()->pluck('id') as $siteId) {
            if (isset($known[(string) $siteId])) {
                continue;
            }
            try {
                ESiteFolderSiteRequirement::query()->create([
                    'esf_site_id' => $siteId,
                    'register_code' => $item->code,
                    'status' => $status,
                ]);
                $opened++;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        return $opened;
    }

    private function nextSortOrder(int $milestone): int
    {
        $last = ESiteFolderRegisterItem::query()->where('milestone', $milestone)->max('sort_order');
        $last = $last === null ? (int) ESiteFolderRegisterItem::query()->max('sort_order') : (int) $last;
        ESiteFolderRegisterItem::query()->where('sort_order', '>', $last)->increment('sort_order');

        return $last + 1;
    }

    private function scopeFor(int $milestone): string
    {
        if ($milestone === 1) {
            return 'batch';
        }
        if ($milestone === 7) {
            return 'event';
        }

        return 'site';
    }

    private function milestoneLabel(int $milestone): string
    {
        $existing = ESiteFolderRegisterItem::query()->where('milestone', $milestone)->value('milestone_label');
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $labels = [
            1 => '1 Endorsement & planning',
            2 => '2 Site acquisition (SAQ)',
            3 => '3 Pre-construction (engineering & design)',
            4 => '4 Permitting',
            5 => '5 Construction & implementation',
            6 => '6 RFTI, site license, billing & handover',
            7 => '7 Project governance & contract controls',
        ];

        return $labels[$milestone] ?? (string) $milestone;
    }

    private function fileNameRule(string $scope, string $code): string
    {
        $prefix = $scope === 'batch' ? 'BATCHREF' : 'SITEID';

        return $prefix.'_'.$code.'_YYYYMMDD_v01.pdf';
    }

    private function code(mixed $value): string
    {
        $code = strtoupper($this->requiredText($value, 'code', 'Code is required.'));
        if (preg_match('/^[A-Z][A-Z0-9]{1,15}$/', $code) !== 1) {
            throw ValidationException::withMessages([
                'code' => 'Use a short code such as D90.',
            ]);
        }

        return $code;
    }

    private function gate(mixed $value): string
    {
        $gate = $this->requiredText($value, 'gate', 'Gate is required.');
        if (preg_match('/^g\d+$/i', $gate) === 1) {
            return strtoupper($gate);
        }

        return $gate;
    }

    private function requiredText(mixed $value, string $field, string $message): string
    {
        $text = $this->optionalText($value);
        if ($text === null) {
            throw ValidationException::withMessages([$field => $message]);
        }

        return $text;
    }

    private function optionalText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  Builder<ESiteFolderRegisterItem>  $query
     * @param  array{library?: string, scope?: string}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (isset($filters['library']) && $filters['library'] !== '') {
            $query->where('library', $filters['library']);
        }

        if (isset($filters['scope']) && $filters['scope'] !== '') {
            $query->where('scope', $filters['scope']);
        }
    }
}
