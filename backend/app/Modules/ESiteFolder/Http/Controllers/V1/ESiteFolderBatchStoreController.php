<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderBatchStoreController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderBatchService $batches): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        $validated = $request->validate([
            'mno' => ['required', 'string'],
            'reference' => ['nullable', 'string', 'max:128'],
        ]);

        return $this->created($batches->create($validated, $request->user()));
    }
}
