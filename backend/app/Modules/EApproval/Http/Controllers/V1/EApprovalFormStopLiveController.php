<?php

declare(strict_types=1);

namespace App\Modules\EApproval\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\EApproval\Models\EApprovalForm;
use App\Modules\EApproval\Services\EApprovalFormWorkspaceGoLiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EApprovalFormStopLiveController extends AbstractApiController
{
    public function __invoke(Request $request, EApprovalForm $form, EApprovalFormWorkspaceGoLiveService $goLive): JsonResponse
    {
        abort_unless($request->user()?->can('e_approval:forms:manage'), 403);

        return $this->ok($goLive->stopLive($form, $request->user()));
    }
}
