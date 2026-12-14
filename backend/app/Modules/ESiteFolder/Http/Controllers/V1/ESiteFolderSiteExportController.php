<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Http\Controllers\V1;

use App\Core\Http\Concerns\ValidatesTenantListQuery;
use App\Core\Http\Controllers\AbstractApiController;
use App\Core\Support\ExcelWorkbookWriter;
use App\Core\Support\ModuleListExportQuery;
use App\Models\Tenant;
use App\Modules\ESiteFolder\Services\ESiteFolderSiteService;
use App\Modules\ESiteFolder\Support\ESiteFolderSiteRules;
use App\Modules\Identity\Models\ModuleListExport;
use App\Modules\Identity\Services\ModuleListExportService;
use App\Modules\Tenancy\Support\TenantAppUrlResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\HttpFoundation\Response;

class ESiteFolderSiteExportController extends AbstractApiController
{
    use ValidatesTenantListQuery;

    public function __invoke(
        Request $request,
        ESiteFolderSiteService $sites,
        ModuleListExportService $asyncExports,
    ): Response|JsonResponse {
        abort_unless($request->user()?->can('esitefolder:sites:view'), 403);

        ModuleListExportQuery::coerceArrayParams($request);
        $list = $this->validatedTenantListQuery($request);
        $validated = $request->validate([
            ...ESiteFolderSiteRules::listRules(),
            'format' => ['sometimes', 'string', 'in:csv,xlsx'],
            'columns' => ['sometimes', 'array'],
            'columns.*' => ['string', 'max:60'],
            'ids' => ['sometimes', 'array', 'max:500'],
            'ids.*' => ['uuid'],
            'async' => ['sometimes', 'boolean'],
        ]);

        $format = $validated['format'] ?? 'csv';
        $ids = ! empty($validated['ids'])
            ? array_values(array_unique(array_map('strval', $validated['ids'])))
            : [];
        $filters = [
            ...$list,
            'sort' => $validated['sort'] ?? 'anchor_site_id:asc',
            'region' => $validated['region'] ?? null,
            'territory' => $validated['territory'] ?? null,
            'status' => $validated['status'] ?? null,
            'mno' => $validated['mno'] ?? null,
            'ids' => $ids !== [] ? $ids : null,
            'app_origin' => $this->appOrigin($request),
        ];

        $matched = $sites->filtered($filters)->count();
        $stamp = now()->format('Y-m-d');
        $filename = 'esitefolder-sites-'.$stamp.'.'.$format;
        $queueFilters = array_filter(
            $filters,
            static fn ($value) => $value !== null && $value !== '' && $value !== [],
        );

        if ($asyncExports->shouldQueue($matched, (bool) ($validated['async'] ?? false))) {
            $export = $asyncExports->queue(
                $request->user(),
                'esitefolder',
                $filename,
                $format,
                $queueFilters,
                $matched,
            );

            return $this->ok([
                'async' => true,
                'export' => $asyncExports->present($export),
                'matched_rows' => $matched,
                'max_rows' => ModuleListExport::ASYNC_MAX_ROWS,
                'message' => 'Export queued. You will be notified when the download is ready.',
            ], 202);
        }

        $matrix = $sites->exportMatrix($filters, ModuleListExport::SYNC_MAX_ROWS);
        $exported = max(0, count($matrix) - 2);
        $truncated = $matched > $exported;
        $exportHeaders = [
            'X-Export-Truncated' => $truncated ? '1' : '0',
            'X-Export-Total-Rows' => (string) $matched,
            'X-Export-Max-Rows' => (string) ModuleListExport::SYNC_MAX_ROWS,
            'Access-Control-Expose-Headers' => 'X-Export-Truncated, X-Export-Total-Rows, X-Export-Max-Rows',
        ];

        if ($format === 'xlsx') {
            $writer = new ExcelWorkbookWriter;
            $writer->addSheet('Sites', $matrix, [
                'header_rows' => 2,
                'header_heights' => [72, 108],
            ]);
            $binary = $writer->toBinaryString();

            return response()->streamDownload(function () use ($binary): void {
                echo $binary;
            }, $filename, array_merge($exportHeaders, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]));
        }

        return response()->streamDownload(function () use ($matrix): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            foreach ($matrix as $line) {
                fputcsv($handle, array_map(
                    static fn (mixed $cell): string => ESiteFolderSiteService::exportPlainCell(is_array($cell) ? $cell : (string) $cell),
                    $line,
                ));
            }
            fclose($handle);
        }, $filename, array_merge($exportHeaders, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]));
    }

    /**
     * File links have to land on a hostname that belongs to this tenant.
     * The configured app URL is not always one of those hostnames.
     */
    private function appOrigin(Request $request): string
    {
        $fallback = rtrim(app(TenantAppUrlResolver::class)->urlForCurrentTenant('/'), '/');
        if ($fallback === '') {
            $fallback = rtrim((string) config('toweros.tenant_app_url'), '/');
        }

        $origin = $request->headers->get('Origin') ?: $request->headers->get('Referer');
        if (! is_string($origin) || $origin === '') {
            return $fallback;
        }

        $parts = parse_url(rtrim($origin, '/'));
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! isset($parts['host'])) {
            return $fallback;
        }

        $host = strtolower((string) $parts['host']);
        $tenant = tenant();
        if (! $tenant instanceof Tenant) {
            return $fallback;
        }

        $matched = Domain::query()
            ->where('tenant_id', $tenant->getTenantKey())
            ->where('domain', $host)
            ->exists();
        if (! $matched) {
            return $fallback;
        }

        return $parts['scheme'].'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
