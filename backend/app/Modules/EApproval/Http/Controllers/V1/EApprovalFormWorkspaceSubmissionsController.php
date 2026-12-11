<?php

declare(strict_types=1);

namespace App\Modules\EApproval\Http\Controllers\V1;

use App\Core\Http\Concerns\ValidatesTenantListQuery;
use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\EApproval\Models\EApprovalForm;
use App\Modules\EApproval\Services\EApprovalFormWorkspaceInsightService;
use App\Modules\EApproval\Services\EApprovalFormWorkspaceService;
use App\Modules\EApproval\Services\EApprovalFormWorkspaceSubmissionService;
use App\Modules\EApproval\Support\EApprovalRoleFieldAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EApprovalFormWorkspaceSubmissionsController extends AbstractApiController
{
    use ValidatesTenantListQuery;

    public function __invoke(
        Request $request,
        string $slug,
        EApprovalFormWorkspaceService $workspaces,
        EApprovalFormWorkspaceSubmissionService $submissions,
    ): JsonResponse {
        abort_unless($request->user()?->can('e_approval:view'), 403);
        abort_unless($request->user()?->can('e_approval:submissions:view'), 403);
        abort_unless(app(EApprovalRoleFieldAccess::class)->allows($request->user(), 'view'), 403);

        $context = $workspaces->resolveWorkspaceContext($slug, $request->user());
        $query = $this->validatedTenantListQuery($request);
        $validated = $request->validate([
            'status' => ['sometimes', 'string', 'max:50'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'subsidiary' => ['sometimes', 'nullable', 'string', 'max:64'],
            'department' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        $forceOwn = filter_var($request->query('mine', false), FILTER_VALIDATE_BOOLEAN);
        $awaitingMe = filter_var($request->query('awaiting_me', false), FILTER_VALIDATE_BOOLEAN);
        $canViewAll = $workspaces->viewerCanSeeAllInWorkspace($request->user(), $context['workspace']) && ! $forceOwn;
        $status = (string) ($validated['status'] ?? $request->query('status', 'all'));
        $formIds = $context['form_ids'];
        $requestedFormId = trim((string) $request->query('form_id', ''));
        if ($requestedFormId !== '') {
            if (! in_array($requestedFormId, $formIds, true)) {
                abort(422, 'That form is not part of this app.');
            }
            $formIds = [$requestedFormId];
        }

        $onlyIds = null;
        $settlement = trim((string) $request->query('settlement', ''));
        if ($settlement === 'unliquidated') {
            $cashAdvanceIds = [];
            foreach (EApprovalForm::query()->whereIn('id', $context['form_ids'])->get() as $member) {
                $metadata = is_array($member->metadata_json) ? $member->metadata_json : [];
                if (strtolower(trim((string) ($metadata['form_family'] ?? ''))) === 'cash_advance') {
                    $cashAdvanceIds[] = (string) $member->id;
                }
            }
            $onlyIds = app(EApprovalFormWorkspaceInsightService::class)->unliquidatedCashAdvanceIds(
                $workspaces->scopedSubmissionsQuery(
                    $context['form_ids'],
                    $request->user(),
                    $canViewAll,
                    [],
                ),
                $cashAdvanceIds,
            );
        }

        $payload = $submissions->paginate(
            $context['form'],
            $context['workspace'],
            $formIds,
            $request->user(),
            $canViewAll,
            $query['page'],
            $query['per_page'],
            $query['search'],
            $status === 'all' ? null : $status,
            isset($validated['from']) ? (string) $validated['from'] : null,
            isset($validated['to']) ? (string) $validated['to'] : null,
            $query['sort'],
            isset($validated['subsidiary']) ? trim((string) $validated['subsidiary']) : null,
            isset($validated['department']) ? trim((string) $validated['department']) : null,
            $awaitingMe ? (string) $request->user()->id : null,
            $onlyIds,
        );

        return $this->okWithMeta($payload['data'], $payload['meta']);
    }
}
