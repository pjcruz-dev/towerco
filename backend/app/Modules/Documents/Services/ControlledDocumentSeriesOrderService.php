<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Modules\Documents\Models\ControlledDocument;
use App\Modules\Documents\Support\ControlledDocumentStatus;
use App\Modules\EApproval\Models\EApprovalFormValue;
use App\Modules\EApproval\Models\EApprovalNotification;
use App\Modules\EApproval\Models\EApprovalSubmission;
use App\Modules\Identity\Models\TenantUser;
use App\Modules\Tenancy\Support\TenantScopedCache;
use App\Modules\Workspace\Services\TenantActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Publication order fills a series. ATC-BDD-P-002 published while ATC-BDD-P-001
 * is still pending takes 001. The pending document moves to 002.
 */
final class ControlledDocumentSeriesOrderService
{
    public function __construct(
        private readonly TenantActivityLogger $activity,
    ) {}

    public function claimFirstPublishedCode(
        string $documentCode,
        ?EApprovalSubmission $submission = null,
        ?ControlledDocument $publishing = null,
        ?TenantUser $actor = null,
    ): string {
        $documentCode = trim($documentCode);
        $parsed = $this->parse($documentCode);
        if ($parsed === null) {
            return $documentCode;
        }

        return DB::connection('tenant')->transaction(function () use ($documentCode, $parsed, $submission, $publishing, $actor): string {
            if ($publishing instanceof ControlledDocument) {
                ControlledDocument::query()->whereKey($publishing->id)->lockForUpdate()->first();
                $publishing->refresh();
            } else {
                $publishing = ControlledDocument::query()
                    ->where('document_code', $documentCode)
                    ->lockForUpdate()
                    ->first();
            }

            if ($publishing instanceof ControlledDocument && $publishing->status !== ControlledDocumentStatus::PENDING) {
                return $documentCode;
            }

            /** @var list<ControlledDocument> $below */
            $below = ControlledDocument::query()
                ->where('status', ControlledDocumentStatus::PENDING)
                ->when(
                    $publishing instanceof ControlledDocument,
                    fn ($query) => $query->where('id', '!=', $publishing->id),
                )
                ->where('document_code', 'like', $parsed['prefix'].'-%')
                ->lockForUpdate()
                ->get()
                ->filter(function (ControlledDocument $document) use ($parsed): bool {
                    $row = $this->parse((string) $document->document_code);

                    return $row !== null
                        && $row['prefix'] === $parsed['prefix']
                        && $row['number'] < $parsed['number'];
                })
                ->sortBy(function (ControlledDocument $document): int {
                    $row = $this->parse((string) $document->document_code);

                    return $row['number'] ?? 0;
                })
                ->values()
                ->all();

            if ($below === []) {
                return $documentCode;
            }

            $lowestCode = (string) $below[0]->document_code;
            $slots = array_map(
                static fn (ControlledDocument $document): string => (string) $document->document_code,
                $below,
            );
            $slots[] = $documentCode;

            $hold = $this->holdCode($parsed['prefix']);
            $moves = [];

            if ($publishing instanceof ControlledDocument) {
                $this->rename($publishing, $documentCode, $hold, $submission);
            } else {
                $this->moveReferences($documentCode, $hold, $submission);
            }
            $moves[] = ['from' => $documentCode, 'to' => $hold];

            for ($index = count($below) - 1; $index >= 0; $index--) {
                $from = $slots[$index];
                $to = $slots[$index + 1];
                $this->rename($below[$index], $from, $to, null);
                $moves[] = ['from' => $from, 'to' => $to];
            }

            if ($publishing instanceof ControlledDocument) {
                $this->rename($publishing, $hold, $lowestCode, $submission);
            } else {
                $this->moveReferences($hold, $lowestCode, $submission);
            }
            $moves[] = ['from' => $hold, 'to' => $lowestCode];

            $this->activity->record(
                module: 'documents',
                action: 'controlled_document.code_order',
                summary: 'Published code order · '.$documentCode.' took '.$lowestCode,
                entityType: 'controlled_document',
                entityId: $publishing instanceof ControlledDocument ? (string) $publishing->id : (string) ($submission->id ?? ''),
                entityLabel: $lowestCode,
                actor: $actor,
                metadata: ['moves' => $moves],
                changes: ['document_code' => ['from' => $documentCode, 'to' => $lowestCode]],
            );

            $tenantId = (string) (tenant('id') ?? '');
            if ($tenantId !== '') {
                TenantScopedCache::forget("documents:controlled:open-revisions:{$tenantId}");
            }

            return $lowestCode;
        });
    }

    /**
     * @return array{prefix: string, number: int}|null
     */
    private function parse(string $documentCode): ?array
    {
        if (preg_match('/-R\d+$/i', $documentCode) === 1) {
            return null;
        }

        if (preg_match('/^(.*)-(\d+)$/', $documentCode, $matches) !== 1) {
            return null;
        }

        return [
            'prefix' => $matches[1],
            'number' => (int) $matches[2],
        ];
    }

    private function holdCode(string $prefix): string
    {
        $candidate = $prefix.'-HOLD-'.strtoupper(substr(str_replace('-', '', (string) Str::uuid()), 0, 12));
        $suffix = 2;
        while (ControlledDocument::query()->where('document_code', $candidate)->exists()
            || EApprovalSubmission::query()->where('document_no', $candidate)->exists()) {
            $candidate = $prefix.'-HOLD-'.strtoupper(substr(str_replace('-', '', (string) Str::uuid()), 0, 12)).'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    private function rename(
        ControlledDocument $document,
        string $from,
        string $to,
        ?EApprovalSubmission $preferred,
    ): void {
        if ($from === $to) {
            return;
        }

        if ((string) $document->document_code === $from) {
            $document->document_code = $to;
            $document->save();
        }

        $this->moveReferences($from, $to, $preferred);
    }

    private function moveReferences(string $from, string $to, ?EApprovalSubmission $preferred): void
    {
        if ($from === $to) {
            return;
        }

        $submission = null;
        if ($preferred instanceof EApprovalSubmission && trim((string) $preferred->document_no) === $from) {
            $submission = $preferred;
        } else {
            $submission = EApprovalSubmission::query()->where('document_no', $from)->lockForUpdate()->first();
        }

        if ($submission instanceof EApprovalSubmission) {
            $submission->document_no = $to;
            $submission->save();

            EApprovalFormValue::query()
                ->where('submission_id', $submission->id)
                ->where('value', $from)
                ->update(['value' => $to]);
        }

        EApprovalNotification::query()
            ->where('document_no', $from)
            ->update(['document_no' => $to]);
    }
}
