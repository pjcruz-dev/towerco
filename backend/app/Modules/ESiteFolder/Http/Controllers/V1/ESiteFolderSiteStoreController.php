<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use App\Modules\ESiteFolder\Support\ESiteFolderSiteRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderSiteStoreController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderSiteService $sites): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        ESiteFolderSiteRules::normalizeStrings($request, [
            'anchor_site_id',
            'tco_site_id',
            'search_ring',
            'region',
            'mno',
            'territory',
            'site_type',
            'city',
            'status',
        ]);

        $validated = $request->validate(ESiteFolderSiteRules::createRules());
        $site = $sites->create($validated, $request->user());

        return $this->created($sites->present($site, true));
    }
}
