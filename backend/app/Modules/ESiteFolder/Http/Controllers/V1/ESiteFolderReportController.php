<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Controllers\AbstractApiController;
use App\Modules\ESiteFolder\Services\ESiteFolderReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ESiteFolderReportController extends AbstractApiController
{
    public function __invoke(Request $request, ESiteFolderReportService $reports): JsonResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        return $this->ok($reports->report($request->user(), $this->validated($request)));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'period' => ['sometimes', 'nullable', 'integer', Rule::in([1, 7, 30, 90])],
            'region' => ['sometimes', 'nullable', 'string', 'max:16'],
            'code' => ['sometimes', 'nullable', 'string', 'max:16'],
            'uploaded_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'uploaded_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:uploaded_from'],
        ]);
    }
}
