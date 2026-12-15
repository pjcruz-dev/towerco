<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Modules\ESiteFolder\Models\ESiteFolderAuditEvent;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\Workspace\Services\TenantActivityLogger;
use App\Modules\Workspace\Support\WorkspaceAuditTaxonomy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;

final class ESiteFolderLibraryGuard
{
    public function __construct(
        private readonly TenantActivityLogger $audit,
    ) {}

    public function assertAllowed(
        ?Authenticatable $actor,
        string $library,
        ?string $siteId,
        ?string $batchId,
        string $code,
    ): void {
        if ($library === 'general') {
            return;
        }

        // Filing a site includes the restricted folder. A viewer can open the page and still cannot store or read these files.
        if ($actor?->can('esitefolder:sites:manage') === true || $actor?->can('esitefolder:libraries:restricted') === true) {
            return;
        }

        ESiteFolderAuditEvent::query()->create([
            'action' => 'access.denied',
            'esf_site_id' => $siteId,
            'esf_batch_id' => $batchId,
            'register_code' => $code,
            'actor_id' => $actor?->getAuthIdentifier(),
            'detail' => 'Restricted library',
        ]);

        $this->audit->record(
            module: 'esitefolder',
            action: 'access.denied',
            summary: 'Denied restricted library access for '.$code.'.',
            entityType: $siteId !== null ? 'esf_site' : 'esf_batch',
            entityId: $siteId ?? $batchId,
            actor: $actor,
            metadata: ['register_code' => $code, 'library' => 'restricted'],
            category: WorkspaceAuditTaxonomy::CATEGORY_ACCESS,
            severity: WorkspaceAuditTaxonomy::SEVERITY_MEDIUM,
        );

        abort(403, 'Restricted library.');
    }

    public function assertFile(?Authenticatable $actor, ESiteFolderFile $file): void
    {
        $state = (string) $file->scan_state;
        if (! in_array($state, [ESiteFolderFile::SCAN_NOT_CONFIGURED, ESiteFolderFile::SCAN_CLEAN], true)) {
            throw ValidationException::withMessages([
                'file' => 'This file is not cleared for download.',
            ]);
        }

        $library = (string) $file->disk === (string) config('toweros.esitefolder.restricted_disk')
            ? 'restricted'
            : 'general';

        $this->assertAllowed(
            $actor,
            $library,
            $file->esf_site_id !== null ? (string) $file->esf_site_id : null,
            $file->esf_batch_id !== null ? (string) $file->esf_batch_id : null,
            (string) $file->register_code,
        );
    }
}
