<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Modules\ESiteFolder\Models\ESiteFolderBatchSite;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderRemark;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Models\ESiteFolderSiteRequirement;
use App\Modules\ESiteFolder\Support\ESiteFolderFileRules;
use App\Modules\Identity\Models\TenantUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;

final class ESiteFolderWorkspaceService
{
    public function __construct(
        private readonly ESiteFolderSiteService $sites,
        private readonly ESiteFolderRequirementService $requirements,
        private readonly ESiteFolderRestrictedAccessService $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function workspace(ESiteFolderSite $site, ?Authenticatable $actor): array
    {
        $this->requirements->seed($site, $actor);

        $register = ESiteFolderRegisterItem::query()->orderBy('sort_order')->get();
        $registerByCode = $register->keyBy('code');
        $rows = ESiteFolderSiteRequirement::query()
            ->where('esf_site_id', $site->id)
            ->get()
            ->keyBy('register_code');
        $remarks = ESiteFolderRemark::query()
            ->where('esf_site_id', $site->id)
            ->orderBy('created_at')
            ->get()
            ->groupBy('register_code');
        $files = ESiteFolderFile::query()
            ->where('esf_site_id', $site->id)
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->get()
            ->groupBy('register_code');
        $names = $this->uploaderNames($files);

        $summary = $this->requirements->summarize($rows, $registerByCode);
        $presented = $this->sites->present($site->fresh() ?? $site, true, [
            (string) $site->id => $summary['percent'],
        ]);

        return [
            'site' => $presented,
            'completion' => $summary,
            'batches' => $this->batchesFor($site),
            'restricted_access' => $this->access->stateForSite($site, $actor),
            'milestones' => $this->milestones($site, $register, $rows, $remarks, $files, $names, $actor),
        ];
    }

    /**
     * @param  Collection<int, ESiteFolderRegisterItem>  $register
     * @param  Collection<string, ESiteFolderSiteRequirement>  $rows
     * @param  Collection<string, Collection<int, ESiteFolderRemark>>  $remarks
     * @param  Collection<string, Collection<int, ESiteFolderFile>>  $files
     * @param  Collection<string, string>  $names
     * @return list<array<string, mixed>>
     */
    private function milestones(ESiteFolderSite $site, Collection $register, Collection $rows, Collection $remarks, Collection $files, Collection $names, ?Authenticatable $actor): array
    {
        $cards = [];
        for ($number = 1; $number <= 7; $number++) {
            $items = $register->where('milestone', $number)->values();
            $first = $items->first();
            $label = $first instanceof ESiteFolderRegisterItem
                ? (string) preg_replace('/^\d+\s+/', '', (string) $first->milestone_label)
                : '';
            $kind = $number === 1 ? 'batch' : ($number === 7 ? 'event' : 'site');
            $gates = $items->pluck('gate')->unique()->values()->all();

            $verified = 0;
            $applicable = 0;
            $unconfirmed = 0;
            $added = 0;
            $documents = [];

            foreach ($items as $item) {
                $row = $rows->get($item->code);
                if ($kind === 'batch') {
                    $status = $this->filingStatus($row === null
                        ? ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD
                        : (string) $row->status);
                    $requirementId = $row === null ? null : (string) $row->id;
                } elseif ($kind === 'event') {
                    $status = $this->filingStatus($row === null ? 'not_added' : (string) $row->status);
                    $requirementId = $row === null ? null : (string) $row->id;
                    if ($row !== null) {
                        $added++;
                    }
                } else {
                    $status = $this->filingStatus($row === null
                        ? ESiteFolderSiteRequirement::STATUS_PENDING_UPLOAD
                        : (string) $row->status);
                    $requirementId = $row === null ? null : (string) $row->id;
                    if ($status === ESiteFolderSiteRequirement::STATUS_UNCONFIRMED) {
                        $unconfirmed++;
                    } elseif ($status !== ESiteFolderSiteRequirement::STATUS_NOT_APPLICABLE) {
                        $applicable++;
                        if ($status === ESiteFolderSiteRequirement::STATUS_VERIFIED) {
                            $verified++;
                        }
                    }
                }

                $documents[] = [
                    'code' => (string) $item->code,
                    'name' => (string) $item->name,
                    'gate' => (string) $item->gate,
                    'applies_to' => (string) $item->applies_to,
                    'library' => (string) $item->library,
                    'verified_by_role' => (string) $item->verified_by_role,
                    'sub_codes' => $item->sub_codes,
                    'subcodes_proposed' => (bool) $item->subcodes_proposed,
                    'status' => $status,
                    'requirement_id' => $requirementId,
                    'na_reason' => $row?->na_reason,
                    'remarks' => $remarks->get($item->code, collect())->map(static fn (ESiteFolderRemark $remark): array => [
                        'id' => (string) $remark->id,
                        'body' => (string) $remark->body,
                        'created_at' => $remark->created_at?->toIso8601String(),
                    ])->values()->all(),
                    'file_count' => $files->get($item->code, collect())->count(),
                    'restricted_access' => $this->access->stateForCode(
                        $actor,
                        (string) $item->library,
                        (string) $item->code,
                        (string) $site->id,
                        null,
                    ),
                    'latest_file' => $this->fileCard($files->get($item->code, collect())->first(), $names),
                    'previous_files' => $files->get($item->code, collect())->slice(1)->map(
                        fn (ESiteFolderFile $file): array => $this->fileCard($file, $names) ?? [],
                    )->values()->all(),
                ];
            }

            $cards[] = [
                'number' => $number,
                'label' => $label,
                'kind' => $kind,
                'gates' => $gates,
                'document_count' => $items->count(),
                'current' => (int) $site->current_milestone === $number,
                'verified' => $kind === 'site' ? $verified : null,
                'applicable' => $kind === 'site' ? $applicable : null,
                'unconfirmed' => $kind === 'site' ? $unconfirmed : null,
                'added' => $kind === 'event' ? $added : null,
                'documents' => $documents,
            ];
        }

        return $cards;
    }

    /**
     * @param  Collection<string, Collection<int, ESiteFolderFile>>  $grouped
     * @return Collection<string, string>
     */
    private function uploaderNames(Collection $grouped): Collection
    {
        $ids = $grouped->flatten(1)->pluck('uploaded_by')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return TenantUser::query()->whereIn('id', $ids->all())->pluck('name', 'id');
    }

    /**
     * @param  Collection<string, string>  $names
     * @return array<string, mixed>|null
     */
    private function fileCard(?ESiteFolderFile $file, Collection $names): ?array
    {
        if ($file === null) {
            return null;
        }
        $id = $file->uploaded_by !== null ? (string) $file->uploaded_by : null;
        $name = $id !== null ? $names->get($id) : null;

        return ESiteFolderFileRules::summary($file, is_string($name) && $name !== '' ? $name : null);
    }

    private function filingStatus(string $status): string
    {
        return $status === ESiteFolderSiteRequirement::STATUS_PENDING_VERIFICATION
            ? ESiteFolderSiteRequirement::STATUS_UPLOADED
            : $status;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function batchesFor(ESiteFolderSite $site): array
    {
        return ESiteFolderBatchSite::query()
            ->where('esf_site_id', $site->id)
            ->with('batch')
            ->get()
            ->map(static function (ESiteFolderBatchSite $link): ?array {
                $batch = $link->batch;
                if ($batch === null) {
                    return null;
                }

                return [
                    'id' => (string) $batch->id,
                    'mno' => (string) $batch->mno,
                    'reference' => $batch->reference,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
