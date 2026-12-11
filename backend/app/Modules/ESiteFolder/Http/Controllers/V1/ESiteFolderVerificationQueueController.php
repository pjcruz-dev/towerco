<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ESiteFolderVerificationQueueController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderReviewService $review): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        $validated = $request->validate([
            'library' => ['nullable', 'in:general,restricted'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $result = $review->queue(
            isset($validated['library']) ? (string) $validated['library'] : null,
            (int) ($validated['page'] ?? 1),
            (int) ($validated['per_page'] ?? 25),
        );

        return $this->okWithMeta($result['data'], $result['meta']);
    }
}
