<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Services\ESiteFolderRestrictedAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderFileAccessController extends AbstractApiController
{
    public function __invoke(
        Request $request,
        ESiteFolderFile $file,
        ESiteFolderRestrictedAccessService $access,
    ): JsonResponse {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        return $this->ok($access->fileAccess($file, $request->user()));
    }
}
