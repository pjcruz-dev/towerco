<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderUploadCompleteController extends AbstractApiController
{
    public function __invoke(Request $request, string $token, ESiteFolderUploadService $uploads): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        return $this->created($uploads->complete($token, $request->user()));
    }
}
