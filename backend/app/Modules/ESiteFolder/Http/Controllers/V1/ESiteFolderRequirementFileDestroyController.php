<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use App\Modules\ESiteFolder\Services\ESiteFolderUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRequirementFileDestroyController extends AbstractApiController
{
    public function __invoke(
        Request $request,
        ESiteFolderSiteService $sites,
        ESiteFolderUploadService $uploads,
        string $site,
        string $code,
    ): JsonResponse {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        return $this->ok($uploads->removeLatest($sites->find($site), $code, $request->user()));
    }
}
