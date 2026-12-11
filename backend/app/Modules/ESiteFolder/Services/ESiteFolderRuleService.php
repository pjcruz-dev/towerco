<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderEvent;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderRemark;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class ESiteFolderRuleService extends AbstractDomainService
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
    public function markNotApplicable(ESiteFolderSite $site, string $code, string $reason, ?Authenticatable $actor): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required.',
            ]);
        }

        return $this->transaction(function () use ($site, $code, $reason, $actor): array {
            $item = $this->siteItem($code);
            if ($item->applies_to === 'All') {
                throw ValidationException::withMessages([
                    'code' => 'A required document cannot be marked not applicable.',
                ]);
            }

            $requirement = $this->requirement($site, $code);
            if ($requirement->status === ESiteFolderSiteRequirement::STATUS_NOT_APPLICABLE) {
                throw ValidationException::withMessages([
                    'code' => 'This document is already not applicable.',
                ]);
            }

            $requirement->update([
                'status' => ESiteFolderSiteRequirement::STATUS_NOT_APPLICABLE,
                'na_reason' => $reason,
            ]);

            $this->audit->record(
                module: 'esitefolder',
                action: 'requirement.not_applicable',
                summary: 'Marked '.$code.' not applicable on '.$site->anchor_site_id.'.',
                entityType: 'esf_site_requirement',
                entityId: (string) $requirement->id,
                entityLabel: $site->anchor_site_id.' '.$code,
                actor: $actor,
                metadata: ['register_code' => $code],
                reason: $reason,
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return $this->presentRequirement($requirement);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function reinstate(ESiteFolderSite $site, string $code, ?Authenticatable $actor): array
    {
        return $this->transaction(function () use ($site, $code, $actor): array {
            $this->siteItem($code);
            $requirement = $this->requirement($site, $code);
            if ($requirement->status !== ESiteFolderSiteRequirement::STATUS_NOT_APPLICABLE) {
                throw ValidationException::withMessages([
                    'code' => 'Only a not applicable document can be reinstated.',
                ]);
            }

            $requirement->update([
                'status' => ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD,
                'na_reason' => null,
            ]);

            $this->audit->record(
                module: 'esitefolder',
                action: 'requirement.reinstated',
                summary: 'Reinstated '.$code.' on '.$site->anchor_site_id.'.',
                entityType: 'esf_site_requirement',
                entityId: (string) $requirement->id,
                entityLabel: $site->anchor_site_id.' '.$code,
                actor: $actor,
                metadata: ['register_code' => $code],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return $this->presentRequirement($requirement);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function addEvent(ESiteFolderSite $site, string $code, ?Authenticatable $actor): array
    {
        return $this->transaction(function () use ($site, $code, $actor): array {
            $item = ESiteFolderRegisterItem::query()->where('code', $code)->first();
            if ($item === null || $item->scope !== 'event') {
                throw ValidationException::withMessages([
                    'code' => 'Choose an event document.',
                ]);
            }

            if (ESiteFolderEvent::query()->where('esf_site_id', $site->id)->where('register_code', $code)->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'This event document is already on the site.',
                ]);
            }

            try {
                $event = ESiteFolderEvent::query()->create([
                    'esf_site_id' => $site->id,
                    'register_code' => $code,
                ]);
                ESiteFolderSiteRequirement::query()->create([
                    'esf_site_id' => $site->id,
                    'register_code' => $code,
                    'status' => ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'code' => 'This event document is already on the site.',
                ]);
            }

            $this->audit->record(
                module: 'esitefolder',
                action: 'event.added',
                summary: 'Added event '.$code.' on '.$site->anchor_site_id.'.',
                entityType: 'esf_event',
                entityId: (string) $event->id,
                entityLabel: $site->anchor_site_id.' '.$code,
                actor: $actor,
                metadata: ['register_code' => $code],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return [
                'id' => (string) $event->id,
                'register_code' => $code,
                'status' => ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function addRemark(ESiteFolderSite $site, string $code, string $body, ?Authenticatable $actor): array
    {
        $body = trim($body);
        if ($body === '') {
            throw ValidationException::withMessages([
                'body' => 'A remark is required.',
            ]);
        }

        return $this->transaction(function () use ($site, $code, $body, $actor): array {
            $this->requirement($site, $code);
            $remark = ESiteFolderRemark::query()->create([
                'esf_site_id' => $site->id,
                'register_code' => $code,
                'body' => $body,
                'created_by' => $actor?->getAuthIdentifier(),
            ]);

            $this->audit->record(
                module: 'esitefolder',
                action: 'remark.added',
                summary: 'Added a remark on '.$code.' for '.$site->anchor_site_id.'.',
                entityType: 'esf_remark',
                entityId: (string) $remark->id,
                entityLabel: $site->anchor_site_id.' '.$code,
                actor: $actor,
                metadata: ['register_code' => $code],
                category: WorkspaceAuditTaxonomy::CATEGORY_DATA_CHANGE,
                severity: WorkspaceAuditTaxonomy::SEVERITY_LOW,
            );

            return [
                'id' => (string) $remark->id,
                'register_code' => $code,
                'body' => $body,
                'created_at' => $remark->created_at?->toIso8601String(),
            ];
        });
    }

    private function siteItem(string $code): ESiteFolderRegisterItem
    {
        $item = ESiteFolderRegisterItem::query()->where('code', $code)->first();
        abort_if($item === null || $item->scope === 'batch', 404);
        if ($item->scope !== 'site' && $item->scope !== 'event') {
            abort(404);
        }

        return $item;
    }

    private function requirement(ESiteFolderSite $site, string $code): ESiteFolderSiteRequirement
    {
        $requirement = ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $site->id)
            ->where('register_code', $code)
            ->first();
        abort_if($requirement === null, 404);

        return $requirement;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRequirement(ESiteFolderSiteRequirement $requirement): array
    {
        return [
            'id' => (string) $requirement->id,
            'register_code' => (string) $requirement->register_code,
            'status' => (string) $requirement->status,
            'na_reason' => $requirement->na_reason,
        ];
    }
}
