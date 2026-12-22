<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Models\ESiteFolderBatch;
use App\Modules\ESiteFolder\Services\ESiteFolderRestrictedAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderRestrictedAccessBatchStoreController extends AbstractApiController
{
    public function __invoke(
        Request $request,
        ESiteFolderRestrictedAccessService $access,
        string $batch,
    ): JsonResponse {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $record = ESiteFolderBatch::query()->find($batch);
        abort_if($record === null, 404);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:16'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->created($access->requestForBatch(
            $record,
            $actor,
            (string) $validated['code'],
            isset($validated['reason']) ? (string) $validated['reason'] : null,
        ));
    }
}
