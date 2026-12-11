<?php

declare(strict_types=1);

namespace App\Modules\EApproval\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\EApproval\Models\EApprovalForm;
use App\Modules\EApproval\Services\EApprovalFormWorkspaceGoLiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EApprovalFormGoLiveController extends AbstractApiController
{
    public function __invoke(Request $request, EApprovalForm $form, EApprovalFormWorkspaceGoLiveService $goLive): JsonResponse
    {
        abort_unless($request->user()?->can('e_approval:forms:manage'), 403);

        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:64'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'pages' => ['sometimes', 'array'],
            'pages.overview' => ['sometimes', 'boolean'],
            'pages.submissions' => ['sometimes', 'boolean'],
            'pages.approvals' => ['sometimes', 'boolean'],
            'pages.reports' => ['sometimes', 'boolean'],
            'create_roles' => ['sometimes', 'boolean'],
            'member_form_ids' => ['sometimes', 'array'],
            'member_form_ids.*' => ['uuid'],
            'preset' => ['sometimes', 'nullable', 'string', 'in:cash_expenses'],
        ]);

        return $this->ok($goLive->goLive($form, $data, $request->user()));
    }
}
