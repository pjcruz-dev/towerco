<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

final class ESiteFolderRequirementService extends AbstractDomainService
{
    public function __construct(
        Dispatcher $events,
        private readonly TenantActivityLogger $audit,
    ) {
        parent::__construct($events);
    }

    public function seed(ESiteFolderSite $site, ?Authenticatable $actor): int
    {
        return $this->transaction(function () use ($site, $actor): int {
            $existing = ESiteFolderSiteRequirement::query()
                ->where('esf_site_id', $site->id)
                ->pluck('register_code');

            $created = 0;
            $items = ESiteFolderRegisterItem::query()
                ->where('scope', 'site')
                ->orderBy('sort_order')
                ->get(['code', 'applies_to']);

            foreach ($items as $item) {
                if ($existing->contains($item->code)) {
                    continue;
                }

                try {
                    ESiteFolderSiteRequirement::query()->create([
                        'esf_site_id' => $site->id,
                        'register_code' => $item->code,
                        'status' => $item->applies_to === 'All'
                            ? ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD
                            : ESiteFolderSiteRequirement::STATUS_UNCONFIRMED,
                    ]);
                    $created++;
                } catch (UniqueConstraintViolationException) {
                    continue;
                }
            }

            if ($created > 0) {
                $this->audit->record(
                    module: 'esitefolder',
                    action: 'requirements.initialized',
                    summary: 'Opened site requirements for '.$site->anchor_site_id.'.',
                    entityType: 'esf_site',
                    entityId: (string) $site->id,
                    entityLabel: $site->anchor_site_id,
                    actor: $actor,
                    metadata: ['created' => $created],
                    category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                    severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
                );
                $this->logInfo('esitefolder requirements initialized', [
                    'anchor_site_id' => $site->anchor_site_id,
                    'created' => $created,
                ]);
            }

            return $created;
        });
    }

    /**
     * @param  list<string>  $siteIds
     * @return array<string, int>
     */
    public function percentMap(array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }

        $excluded = ESiteFolderSiteRequirement::EXCLUDED_FROM_COMPLETION;
        $filed = [
            ESiteFolderSiteRequirement::STATUS_UPLOADED,
            ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION,
            ESiteFolderSiteRequirement::STATUS_VERIFIED,
        ];

        $rows = ESiteFolderSiteRequirement::query()
            ->join('esf_register_items', 'esf_register_items.code', '=', 'esf_site_requirements.register_code')
            ->where('esf_register_items.scope', 'site')
            ->whereIn('esf_site_requirements.esf_site_id', $siteIds)
            ->groupBy('esf_site_requirements.esf_site_id')
            ->select('esf_site_requirements.esf_site_id')
            ->selectRaw(
                'SUM(CASE WHEN esf_site_requirements.status IN (?, ?, ?) THEN 1 ELSE 0 END) as filed_count',
                $filed,
            )
            ->selectRaw(
                'SUM(CASE WHEN esf_site_requirements.status NOT IN (?, ?) THEN 1 ELSE 0 END) as applicable_count',
                $excluded,
            )
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $applicable = (int) $row->applicable_count;
            $filedCount = (int) $row->filed_count;
            $map[(string) $row->esf_site_id] = $applicable > 0
                ? (int) round($filedCount * 100 / $applicable)
                : 0;
        }

        return $map;
    }

    public function percentFor(string $siteId): ?int
    {
        $map = $this->percentMap([$siteId]);

        return $map[$siteId] ?? null;
    }

    /**
     * @param  Collection<int, ESiteFolderSiteRequirement>  $requirements
     * @param  Collection<string, ESiteFolderRegisterItem>  $registerByCode
     * @return array{
     *     verified: int,
     *     applicable: int,
     *     percent: int,
     *     pending_upload: int,
     *     unconfirmed: int,
     *     not_applicable: int,
     *     pending_verification: int,
     *     uploaded: int,
     *     rejected: int
     * }
     */
    public function summarize(Collection $requirements, Collection $registerByCode): array
    {
        $counts = [
            'verified' => 0,
            'applicable' => 0,
            'pending_upload' => 0,
            'unconfirmed' => 0,
            'not_applicable' => 0,
            'pending_verification' => 0,
            'uploaded' => 0,
            'rejected' => 0,
        ];

        foreach ($requirements as $requirement) {
            $item = $registerByCode->get($requirement->register_code);
            if ($item === null || $item->scope !== 'site') {
                continue;
            }

            $status = (string) $requirement->status;
            if ($status === ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION) {
                $status = ESiteFolderSiteRequirement::STATUS_UPLOADED;
            }
            if (array_key_exists($status, $counts) && $status !== 'applicable') {
                $counts[$status]++;
            }

            if (in_array($status, ESiteFolderSiteRequirement::EXCLUDED_FROM_COMPLETION, true)) {
                continue;
            }

            $counts['applicable']++;
        }

        $filed = $counts['verified'] + $counts['uploaded'];
        $counts['percent'] = $counts['applicable'] > 0
            ? (int) round($filed * 100 / $counts['applicable'])
            : 0;

        return $counts;
    }
}
