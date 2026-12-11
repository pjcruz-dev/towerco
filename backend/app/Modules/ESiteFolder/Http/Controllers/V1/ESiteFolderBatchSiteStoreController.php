<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderBatchSiteStoreController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderBatchService $batches, string $batch): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        $validated = $request->validate([
            'site_ids' => ['required', 'array', 'min:1', 'max:100'],
            'site_ids.*' => ['required', 'uuid'],
        ]);

        return $this->ok($batches->attachSites($batch, $validated['site_ids'], $request->user()));
    }
}
