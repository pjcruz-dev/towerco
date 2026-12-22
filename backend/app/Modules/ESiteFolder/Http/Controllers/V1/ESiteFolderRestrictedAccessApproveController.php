<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderRestrictedAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRestrictedAccessApproveController extends AbstractApiController
{
    public function __invoke(
        Request $request,
        ESiteFolderRestrictedAccessService $access,
        string $accessRequest,
    ): JsonResponse {
        abort_unless($request->user()?->can('esitefolder:restricted:approve'), 403);
        $actor = $request->user();
        abort_if($actor === null, 403);

        return $this->ok($access->approve($access->find($accessRequest), $actor));
    }
}
