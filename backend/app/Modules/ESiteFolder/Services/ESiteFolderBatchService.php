<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderBatch;
use App\Modules\ESiteFolder\Models\ESiteFolderBatchSite;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Support\ESiteFolderFileRules;
use App\Modules\ESiteFolder\Support\ESiteFolderSiteRules;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class ESiteFolderBatchService extends AbstractDomainService
{
    public function __construct(
        Dispatcher $events,
        private readonly TenantActivityLogger $audit,
        private readonly ESiteFolderRestrictedAccessService $access,
    ) {
        parent::__construct($events);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return ESiteFolderBatch::query()
            ->withCount('links')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ESiteFolderBatch $batch): array => $this->present($batch, false))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function create(array $input, ?Authenticatable $actor): array
    {
        $mno = (string) ($input['mno'] ?? '');
        if (! in_array($mno, ESiteFolderSiteRules::MNOS, true)) {
            throw ValidationException::withMessages([
                'mno' => 'Choose GLOBE, SMART, or DITO.',
            ]);
        }

        $reference = trim((string) ($input['reference'] ?? ''));

        return $this->transaction(function () use ($mno, $reference, $actor): array {
            $batch = ESiteFolderBatch::query()->create([
                'mno' => $mno,
                'reference' => $reference === '' ? null : $reference,
            ]);

            $this->audit->record(
                module: 'esitefolder',
                action: 'batch.created',
                summary: 'Opened an MNO batch folder.',
                entityType: 'esf_batch',
                entityId: (string) $batch->id,
                entityLabel: $mno,
                actor: $actor,
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            $batch->setAttribute('links_count', 0);

            return $this->present($batch, true);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function show(string $id, ?Authenticatable $actor = null): array
    {
        $batch = ESiteFolderBatch::query()->with(['links.site'])->find($id);
        abort_if($batch === null, 404);

        return [
            ...$this->present($batch, true, $actor),
            'restricted_access' => $this->access->stateForBatch($batch, $actor),
        ];
    }

    /**
     * @param  list<string>  $siteIds
     * @return array<string, mixed>
     */
    public function attachSites(string $batchId, array $siteIds, ?Authenticatable $actor): array
    {
        if ($siteIds === []) {
            throw ValidationException::withMessages([
                'site_ids' => 'Choose at least one site.',
            ]);
        }

        return $this->transaction(function () use ($batchId, $siteIds, $actor): array {
            $batch = ESiteFolderBatch::query()->find($batchId);
            abort_if($batch === null, 404);

            $sites = ESiteFolderSite::query()->whereIn('id', $siteIds)->get();
            if ($sites->count() !== count(array_unique($siteIds))) {
                throw ValidationException::withMessages([
                    'site_ids' => 'One or more sites are not in this directory.',
                ]);
            }

            foreach ($sites as $site) {
                if ((string) $site->mno !== (string) $batch->mno) {
                    throw ValidationException::withMessages([
                        'site_ids' => $site->anchor_site_id.' is '.$site->mno.'. This batch is '.$batch->mno.'.',
                    ]);
                }

                try {
                    ESiteFolderBatchSite::query()->create([
                        'esf_batch_id' => $batch->id,
                        'esf_site_id' => $site->id,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages([
                        'site_ids' => $site->anchor_site_id.' is already in a batch.',
                    ]);
                }
            }

            $this->audit->record(
                module: 'esitefolder',
                action: 'batch.sites_linked',
                summary: 'Linked '.count($siteIds).' site(s) to a batch folder.',
                entityType: 'esf_batch',
                entityId: (string) $batch->id,
                entityLabel: (string) $batch->mno,
                actor: $actor,
                metadata: ['site_ids' => array_values($siteIds)],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return $this->show((string) $batch->id, $actor);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ESiteFolderBatch $batch, bool $detail, ?Authenticatable $actor = null): array
    {
        $row = [
            'id' => (string) $batch->id,
            'mno' => (string) $batch->mno,
            'reference' => $batch->reference,
            'site_count' => (int) ($batch->links_count ?? $batch->links()->count()),
        ];

        if (! $detail) {
            return $row;
        }

        $latest = ESiteFolderFile::query()
            ->where('esf_batch_id', $batch->id)
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->get()
            ->unique('register_code')
            ->keyBy('register_code');

        $documents = ESiteFolderRegisterItem::query()
            ->where('scope', 'batch')
            ->orderBy('sort_order')
            ->get()
            ->map(function (ESiteFolderRegisterItem $item) use ($latest, $batch, $actor): array {
                $file = $latest->get($item->code);

                return [
                    'code' => (string) $item->code,
                    'name' => (string) $item->name,
                    'gate' => (string) $item->gate,
                    'library' => (string) $item->library,
                    'status' => 'shared',
                    'sub_codes' => $item->sub_codes,
                    'subcodes_proposed' => (bool) $item->subcodes_proposed,
                    'restricted_access' => $this->access->stateForCode(
                        $actor,
                        (string) $item->library,
                        (string) $item->code,
                        null,
                        (string) $batch->id,
                    ),
                    'latest_file' => ESiteFolderFileRules::summary($file instanceof ESiteFolderFile ? $file : null),
                ];
            })
            ->all();

        $sites = [];
        if ($batch->relationLoaded('links')) {
            foreach ($batch->links as $link) {
                $site = $link->site;
                if ($site === null) {
                    continue;
                }
                $sites[] = [
                    'id' => (string) $site->id,
                    'anchor_site_id' => (string) $site->anchor_site_id,
                    'region' => (string) $site->region,
                ];
            }
        }

        return [
            ...$row,
            'sites' => $sites,
            'documents' => $documents,
        ];
    }
}
