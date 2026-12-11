<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSetting;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Support\ESiteFolderRegisterCatalog;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;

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

        $placed = [];
        $unplaced = [];
        foreach ($sites as $site) {
            $card = [
                'id' => (string) $site->id,
                'anchor_site_id' => (string) $site->anchor_site_id,
                'status' => (string) $site->status,
            ];
            $milestone = $site->current_milestone;
            if ($milestone === null || (int) $milestone < 1 || (int) $milestone > 7) {
                $unplaced[] = $card;

                continue;
            }
            $placed[(int) $milestone][] = $card;
        }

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
