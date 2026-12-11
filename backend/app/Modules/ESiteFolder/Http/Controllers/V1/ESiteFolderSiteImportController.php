<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderSiteImportController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderSiteService $sites): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        $validated = $request->validate([
            'anchor_site_ids' => ['required', 'array', 'min:1', 'max:500'],
            'anchor_site_ids.*' => ['required', 'string', 'max:128'],
        ]);

        return $this->ok($sites->importList(
            $validated['anchor_site_ids'],
            $request->user(),
        ));
    }
}
