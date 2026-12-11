<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderUploadStoreController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderUploadService $uploads): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        $validated = $request->validate([
            'site_id' => ['nullable', 'uuid'],
            'batch_id' => ['nullable', 'uuid'],
            'code' => ['required', 'string', 'max:16'],
            'sub_code' => ['nullable', 'string', 'max:32'],
            'size_bytes' => ['required', 'integer', 'min:1'],
        ]);

        return $this->created($uploads->open($validated, $request->user()));
    }
}
