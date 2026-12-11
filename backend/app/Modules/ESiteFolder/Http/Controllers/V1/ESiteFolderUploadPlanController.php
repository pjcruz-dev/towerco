<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderUploadPlanController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderUploadService $uploads): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:manage'), 403);

        $validated = $request->validate([
            'milestone' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:7'],
            'files' => ['required', 'array', 'min:1', 'max:2000'],
            'files.*.name' => ['required', 'string', 'max:255'],
        ]);

        $milestone = isset($validated['milestone']) ? (int) $validated['milestone'] : null;

        return $this->ok($uploads->plan(
            array_map(static fn (array $file): string => (string) $file['name'], $validated['files']),
            $milestone,
        ));
    }
}
