<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use App\Modules\ESiteFolder\Support\ESiteFolderSiteRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderSiteImportController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderSiteService $sites): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        $validated = $request->validate(ESiteFolderSiteRules::importRequestRules());

        return $this->ok($sites->importList(
            ESiteFolderSiteRules::importRows($validated),
            $request->user(),
        ));
    }
}
