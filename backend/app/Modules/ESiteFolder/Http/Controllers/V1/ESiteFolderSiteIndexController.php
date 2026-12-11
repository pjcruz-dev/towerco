<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Concerns\ValidatesTenantListQuery;
use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use App\Modules\ESiteFolder\Support\ESiteFolderSiteRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderSiteIndexController extends AbstractApiController
{
    use ValidatesTenantListQuery;

    public function __invoke(Request $request, ESiteFolderSiteService $sites): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        $list = $this->validatedTenantListQuery($request);
        $validated = $request->validate(ESiteFolderSiteRules::listRules());
        $filters = [
            ...$list,
            'sort' => $validated['sort'] ?? 'anchor_site_id:asc',
            'region' => $validated['region'] ?? null,
            'territory' => $validated['territory'] ?? null,
            'status' => $validated['status'] ?? null,
            'mno' => $validated['mno'] ?? null,
        ];

        $paginator = $sites->paginate($filters);

        return $this->okWithMeta(
            $sites->presentMany($paginator->getCollection()),
            [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'territories' => $sites->territories(),
            ],
        );
    }
}
