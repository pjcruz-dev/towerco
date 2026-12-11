<?php

declare(strict_types=1);

namespace App\Modules\EApproval\Http\Controllers\V1;

use App\Core\Http\Concerns\ValidatesTenantListQuery;
use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\EApproval\Models\EApprovalRequestApproval;
use App\Modules\EApproval\Services\ApprovalDecisionService;
use App\Modules\EApproval\Services\EApprovalFormWorkspaceService;
use App\Modules\EApproval\Support\EApprovalRoleFieldAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EApprovalFormWorkspaceApprovalsController extends AbstractApiController
{
    use ValidatesTenantListQuery;

    public function __invoke(
        Request $request,
        string $slug,
        EApprovalFormWorkspaceService $workspaces,
        ApprovalDecisionService $approvals,
    ): JsonResponse {
        abort_unless($request->user()?->can('e_approval:approve') || $request->user()?->can('e_approval:submissions:view'), 403);

        $context = $workspaces->resolveWorkspaceContext($slug, $request->user());
        $query = $this->validatedTenantListQuery($request);
        $status = (string) $request->query('status', 'pending');
        $awaitingMe = filter_var($request->query('awaiting_me', false), FILTER_VALIDATE_BOOLEAN);

        $paginator = $approvals->paginate(
            $request->user(),
            $query['page'],
            $query['per_page'],
            $status,
            $awaitingMe,
            $query['sort'],
            null,
            $context['form_ids'],
        );

        $roleAccess = app(EApprovalRoleFieldAccess::class);
        abort_unless($roleAccess->allows($request->user(), 'view'), 403);

        return $this->okWithMeta(
            $paginator->getCollection()->map(function (EApprovalRequestApproval $approval) use ($roleAccess, $request) {
                $row = $approval->toListRow();
                if (isset($row['submission']) && is_array($row['submission'])) {
                    $row['submission'] = $roleAccess->redactListRow($request->user(), $row['submission']);
                }

                return $row;
            })->values()->all(),
            [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }
}
