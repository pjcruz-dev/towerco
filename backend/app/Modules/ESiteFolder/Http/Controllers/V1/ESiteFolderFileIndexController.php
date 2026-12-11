<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderFileIndexController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderUploadService $uploads): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        $validated = $request->validate([
            'site_id' => ['nullable', 'uuid'],
            'batch_id' => ['nullable', 'uuid'],
            'code' => ['required', 'string', 'max:16'],
        ]);

        return $this->ok($uploads->history(
            isset($validated['site_id']) ? (string) $validated['site_id'] : null,
            isset($validated['batch_id']) ? (string) $validated['batch_id'] : null,
            (string) $validated['code'],
        ));
    }
}
