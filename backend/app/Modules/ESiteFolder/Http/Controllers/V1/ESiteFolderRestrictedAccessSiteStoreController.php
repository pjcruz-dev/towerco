<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderRestrictedAccessService;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRestrictedAccessSiteStoreController extends AbstractApiController
{
    public function __invoke(
        Request $request,
        ESiteFolderSiteService $sites,
        ESiteFolderRestrictedAccessService $access,
        string $site,
    ): JsonResponse {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->created($access->requestForSite(
            $sites->find($site),
            $actor,
            (string) $validated['code'],
            isset($validated['reason']) ? (string) $validated['reason'] : null,
        ));
    }
}
