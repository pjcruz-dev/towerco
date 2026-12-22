<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderRestrictedAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRestrictedAccessIndexController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderRestrictedAccessService $access): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:restricted:approve'), 403);

        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $result = $access->queue(
            (int) ($validated['page'] ?? 1),
            (int) ($validated['per_page'] ?? 25),
        );

        return $this->okWithMeta($result['data'], $result['meta']);
    }
}
