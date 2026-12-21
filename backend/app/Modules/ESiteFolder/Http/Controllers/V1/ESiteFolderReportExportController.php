<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Modules\ESiteFolder\Services\ESiteFolderReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ESiteFolderReportExportController
{
    public function __invoke(Request $request, ESiteFolderReportService $reports): StreamedResponse
    {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        $data = $request->validate([
            'period' => ['sometimes', 'nullable', 'integer', Rule::in([1, 7, 30, 90])],
            'region' => ['sometimes', 'nullable', 'string', 'max:16'],
            'code' => ['sometimes', 'nullable', 'string', 'max:16'],
            'uploaded_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'uploaded_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:uploaded_from'],
        ]);

        $csv = $reports->exportCsv($request->user(), $data);

        return response()->streamDownload(static function () use ($csv): void {
            echo $csv;
        }, 'esitefolder-uploads-by-day.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
