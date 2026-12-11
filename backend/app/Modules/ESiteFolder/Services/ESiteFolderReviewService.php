<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderRemark;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Support\ESiteFolderFileRules;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Validation\ValidationException;

final class ESiteFolderReviewService extends AbstractDomainService
{
    public function __construct(
        Dispatcher $events,
        private readonly TenantActivityLogger $audit,
    ) {
        parent::__construct($events);
    }

    /**
     * @return array<string, mixed>
     */
    public function submit(ESiteFolderSite $site, string $code, ?Authenticatable $actor): array
    {
        return $this->transaction(function () use ($site, $code, $actor): array {
            $code = $this->normalizeCode($code);
            $this->reviewItem($code);
            $requirement = $this->lockedRequirement($site, $code);
            if ($requirement->status !== ESiteFolderSiteRequirement::STATUS_UPLOADED) {
                throw ValidationException::withMessages([
                    'code' => 'Only an uploaded document can be submitted.',
                ]);
            }
            if (! $this->hasFile($site, $code)) {
                throw ValidationException::withMessages([
                    'code' => 'Store a file before submitting this document.',
                ]);
            }

            $requirement->update([
                'status' => ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION,
            ]);

            $this->audit->record(
                module: 'esitefolder',
                action: 'requirement.submitted',
                summary: 'Submitted '.$code.' on '.$site->anchor_site_id.' for verification.',
                entityType: 'esf_site_requirement',
                entityId: (string) $requirement->id,
                entityLabel: $site->anchor_site_id.' '.$code,
                actor: $actor,
                metadata: ['register_code' => $code],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return $this->present($requirement);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(ESiteFolderSite $site, string $code, Authenticatable $actor): array
    {
        return $this->transaction(function () use ($site, $code, $actor): array {
            $code = $this->normalizeCode($code);
            $item = $this->reviewItem($code);
            $this->assertVerifier($actor, $item);
            $requirement = $this->lockedRequirement($site, $code);
            if ($requirement->status !== ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION) {
                throw ValidationException::withMessages([
                    'code' => 'Only a document pending verification can be verified.',
                ]);
            }

            $requirement->update([
                'status' => ESiteFolderSiteRequirement::STATUS_VERIFIED,
            ]);

            $this->audit->record(
                module: 'esitefolder',
                action: 'requirement.verified',
                summary: 'Verified '.$code.' on '.$site->anchor_site_id.'.',
                entityType: 'esf_site_requirement',
                entityId: (string) $requirement->id,
                entityLabel: $site->anchor_site_id.' '.$code,
                actor: $actor,
                metadata: ['register_code' => $code, 'verified_by_role' => (string) $item->verified_by_role],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return $this->present($requirement);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function reject(ESiteFolderSite $site, string $code, string $reason, Authenticatable $actor): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required.',
            ]);
        }

        return $this->transaction(function () use ($site, $code, $reason, $actor): array {
            $code = $this->normalizeCode($code);
            $item = $this->reviewItem($code);
            $this->assertVerifier($actor, $item);
            $requirement = $this->lockedRequirement($site, $code);
            if ($requirement->status !== ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION) {
                throw ValidationException::withMessages([
                    'code' => 'Only a document pending verification can be rejected.',
                ]);
            }

            $requirement->update([
                'status' => ESiteFolderSiteRequirement::STATUS_REJECTED,
            ]);
            ESiteFolderRemark::query()->create([
                'esf_site_id' => $site->id,
                'register_code' => $code,
                'body' => $reason,
                'created_by' => $actor->getAuthIdentifier(),
            ]);

            $this->audit->record(
                module: 'esitefolder',
                action: 'requirement.rejected',
                summary: 'Rejected '.$code.' on '.$site->anchor_site_id.'.',
                entityType: 'esf_site_requirement',
                entityId: (string) $requirement->id,
                entityLabel: $site->anchor_site_id.' '.$code,
                actor: $actor,
                metadata: ['register_code' => $code],
                reason: $reason,
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return $this->present($requirement);
        });
    }

    public function latestFile(ESiteFolderSite $site, string $code): ESiteFolderFile
    {
        $code = $this->normalizeCode($code);
        $this->reviewItem($code);
        $file = ESiteFolderFile::query()
            ->where('esf_site_id', $site->id)
            ->where('register_code', $code)
            ->orderByDesc('version')
            ->orderByDesc('created_at')
            ->first();
        abort_if($file === null, 404);

        return $file;
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, per_page: int, current_page: int, last_page: int}}
     */
    public function queue(?string $library, int $page, int $perPage): array
    {
        $query = ESiteFolderSiteRequirement::query()
            ->where('status', ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION);

        if ($library === 'general' || $library === 'restricted') {
            $codes = ESiteFolderRegisterItem::query()
                ->when(
                    $library === 'general',
                    static fn ($items) => $items->where('library', 'general'),
                    static fn ($items) => $items->where('library', 'like', 'restricted%'),
                )
                ->pluck('code');
            $query->whereIn('register_code', $codes);
        }

        $paginator = $query
            ->orderBy('updated_at')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $rows = $paginator->getCollection();
        $siteIds = $rows->pluck('esf_site_id')->unique()->values()->all();
        $sites = ESiteFolderSite::query()->whereIn('id', $siteIds)->get()->keyBy('id');
        $items = ESiteFolderRegisterItem::query()
            ->whereIn('code', $rows->pluck('register_code')->unique()->values()->all())
            ->get()
            ->keyBy('code');
        $files = ESiteFolderFile::query()
            ->whereIn('esf_site_id', $siteIds)
            ->orderByDesc('version')
            ->orderByDesc('created_at')
            ->get()
            ->groupBy(static fn (ESiteFolderFile $file): string => $file->esf_site_id.'|'.$file->register_code);

        $data = $rows->map(function (ESiteFolderSiteRequirement $requirement) use ($sites, $items, $files): array {
            $site = $sites->get($requirement->esf_site_id);
            $item = $items->get($requirement->register_code);
            $latest = $files->get($requirement->esf_site_id.'|'.$requirement->register_code)?->first();

            return [
                'requirement_id' => (string) $requirement->id,
                'site_id' => (string) $requirement->esf_site_id,
                'anchor_site_id' => $site === null ? null : (string) $site->anchor_site_id,
                'code' => (string) $requirement->register_code,
                'name' => $item === null ? '' : (string) $item->name,
                'library' => $item === null ? '' : (string) $item->library,
                'verified_by_role' => $item === null ? '' : (string) $item->verified_by_role,
                'latest_file' => ESiteFolderFileRules::summary($latest),
            ];
        })->values()->all();

        return [
            'data' => $data,
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    private function reviewItem(string $code): ESiteFolderRegisterItem
    {
        $item = ESiteFolderRegisterItem::query()->where('code', $code)->first();
        abort_if($item === null || $item->scope === 'batch', 404);
        if ($item->scope !== 'site' && $item->scope !== 'event') {
            abort(404);
        }

        return $item;
    }

    private function lockedRequirement(ESiteFolderSite $site, string $code): ESiteFolderSiteRequirement
    {
        $requirement = ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $site->id)
            ->where('register_code', $code)
            ->lockForUpdate()
            ->first();
        abort_if($requirement === null, 404);

        return $requirement;
    }

    private function hasFile(ESiteFolderSite $site, string $code): bool
    {
        return ESiteFolderFile::query()
            ->where('esf_site_id', $site->id)
            ->where('register_code', $code)
            ->exists();
    }

    private function assertVerifier(Authenticatable $actor, ESiteFolderRegisterItem $item): void
    {
        $expected = trim((string) $item->verified_by_role);
        $names = method_exists($actor, 'getRoleNames') ? $actor->getRoleNames()->all() : [];
        if ($expected === '' || ! in_array($expected, $names, true)) {
            abort(403, $expected === ''
                ? 'This document has no verifier role.'
                : 'Only '.$expected.' can review this document.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ESiteFolderSiteRequirement $requirement): array
    {
        return [
            'id' => (string) $requirement->id,
            'register_code' => (string) $requirement->register_code,
            'status' => (string) $requirement->status,
            'na_reason' => $requirement->na_reason,
        ];
    }
}
