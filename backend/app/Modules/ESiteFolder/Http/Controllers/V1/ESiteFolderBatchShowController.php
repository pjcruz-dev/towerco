<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderBatchShowController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderBatchService $batches, string $batch): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        return $this->ok($batches->show($batch, $request->user()));
    }
}
