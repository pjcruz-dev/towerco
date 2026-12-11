<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use App\Modules\ESiteFolder\Services\ESiteFolderWorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderSiteWorkspaceController extends AbstractApiController
{
    public function __invoke(
        Request $request,
        ESiteFolderSiteService $sites,
        ESiteFolderWorkspaceService $workspace,
        string $site,
    ): JsonResponse {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        return $this->ok($workspace->workspace($sites->find($site), $request->user()));
    }
}
