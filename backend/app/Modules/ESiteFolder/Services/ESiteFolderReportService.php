<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Services;

use App\Core\Services\AbstractDomainService;
use App\Modules\ESiteFolder\Models\ESiteFolderBatch;
use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderRegisterItem;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;
use App\Modules\ESiteFolder\Support\ESiteFolderLatestFile;
use App\Modules\Identity\Models\TenantUser;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ESiteFolderReportService extends AbstractDomainService
{
    /** Upload days follow the office day, not UTC midnight. */
    public const TIMEZONE = 'Asia/Manila';

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function report(?Authenticatable $actor, array $filters): array
    {
        [$from, $to] = $this->window($filters);
        $visible = $this->visibleFiles($actor);
        $current = $this->currentFiles($visible, $filters);
        $files = $this->inWindow($current, $from, $to);

        $sites = $this->sitesFor($files);
        $batches = $this->batchesFor($files);
        $names = $this->uploaderNames($files);
        $documents = $this->documentNames();

        return [
            'timezone' => self::TIMEZONE,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'facets' => $this->facets($visible),
            'counts' => [
                'today' => $this->inWindow($current, $this->today()->startOfDay(), $this->today())->count(),
                'days_7' => $this->inWindow($current, $this->today()->subDays(6)->startOfDay(), $this->today())->count(),
                'days_30' => $this->inWindow($current, $this->today()->subDays(29)->startOfDay(), $this->today())->count(),
                'period' => $files->count(),
                'sites' => $files->pluck('esf_site_id')->filter()->unique()->count(),
                'people' => $files->pluck('uploaded_by')->filter()->unique()->count(),
            ],
            'days' => $this->dayRows($files, $from, $to),
            'by_region' => $this->regionRows($files, $sites),
            'by_document' => $this->documentRows($files, $documents),
            'recent' => $this->recentRows($files->take(25), $sites, $batches, $names, $documents),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportCsv(?Authenticatable $actor, array $filters): string
    {
        $report = $this->report($actor, $filters);
        $lines = ['Date,Uploads,Sites,People'];
        foreach ($report['days'] as $day) {
            $lines[] = implode(',', [
                $this->csv((string) $day['date']),
                (string) $day['uploads'],
                (string) $day['sites'],
                (string) $day['people'],
            ]);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    private function window(array $filters): array
    {
        $fromRaw = $filters['uploaded_from'] ?? null;
        $toRaw = $filters['uploaded_to'] ?? null;
        $today = $this->today();

        if ((is_string($fromRaw) && $fromRaw !== '') || (is_string($toRaw) && $toRaw !== '')) {
            $to = is_string($toRaw) && $toRaw !== ''
                ? Carbon::parse($toRaw, self::TIMEZONE)->startOfDay()
                : $today->copy();
            $from = is_string($fromRaw) && $fromRaw !== ''
                ? Carbon::parse($fromRaw, self::TIMEZONE)->startOfDay()
                : $to->copy()->subDays(29);
        } else {
            $period = (int) ($filters['period'] ?? 30);
            if (! in_array($period, [1, 7, 30, 90], true)) {
                $period = 30;
            }
            $to = $today->copy();
            $from = $today->copy()->subDays($period - 1);
        }

        $span = (int) abs($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()));
        if ($from->greaterThan($to) || $span > 365) {
            throw ValidationException::withMessages([
                'period' => [__('Choose a period of 366 days or less.')],
            ]);
        }

        return [$from, $to];
    }

    private function today(): Carbon
    {
        return Carbon::now(self::TIMEZONE)->startOfDay();
    }

    /**
     * @return Builder<ESiteFolderFile>
     */
    private function visibleFiles(?Authenticatable $actor): Builder
    {
        $query = ESiteFolderFile::query();
        if ($this->canSeeRestricted($actor)) {
            return $query;
        }

        return $query->where('disk', '!=', (string) config('toweros.esitefolder.restricted_disk'));
    }

    private function canSeeRestricted(?Authenticatable $actor): bool
    {
        return $actor?->can('esitefolder:sites:manage') === true
            || $actor?->can('esitefolder:libraries:restricted') === true;
    }

    /**
     * Current files only. An older version is dropped before the date window,
     * so a replaced file does not add a second count.
     *
     * @param  Builder<ESiteFolderFile>  $visible
     * @param  array<string, mixed>  $filters
     * @return Collection<int, ESiteFolderFile>
     */
    private function currentFiles(Builder $visible, array $filters): Collection
    {
        $query = clone $visible;
        $code = trim((string) ($filters['code'] ?? ''));
        if ($code !== '') {
            $query->where('register_code', $code);
        }

        $region = trim((string) ($filters['region'] ?? ''));
        if ($region !== '') {
            $query->whereIn('esf_site_id', ESiteFolderSite::query()->where('region', $region)->select('id'));
        }

        $files = collect(ESiteFolderLatestFile::current($query->get([
            'id',
            'esf_site_id',
            'esf_batch_id',
            'register_code',
            'sub_code',
            'version',
            'display_name',
            'disk',
            'uploaded_by',
            'created_at',
        ])));

        return $files->sortByDesc(fn (ESiteFolderFile $file): string => $this->uploadedAt($file)->format('Y-m-d H:i:s'))->values();
    }

    /**
     * @param  Collection<int, ESiteFolderFile>  $files
     * @return Collection<int, ESiteFolderFile>
     */
    private function inWindow(Collection $files, Carbon $from, Carbon $to): Collection
    {
        $start = $from->copy()->timezone(self::TIMEZONE)->startOfDay()->utc();
        $end = $to->copy()->timezone(self::TIMEZONE)->startOfDay()->addDay()->utc();

        return $files
            ->filter(function (ESiteFolderFile $file) use ($start, $end): bool {
                $at = $this->uploadedAt($file);

                return $at->greaterThanOrEqualTo($start) && $at->lessThan($end);
            })
            ->values();
    }

    /**
     * @param  Collection<int, ESiteFolderFile>  $files
     * @return list<array{key: string, label: string, date: string, uploads: int, sites: int, people: int, value: int}>
     */
    private function dayRows(Collection $files, Carbon $from, Carbon $to): array
    {
        $buckets = [];
        $cursor = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();
        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $buckets[$key] = ['uploads' => 0, 'sites' => [], 'people' => []];
            $cursor->addDay();
        }

        foreach ($files as $file) {
            $key = $this->uploadedAt($file)->timezone(self::TIMEZONE)->toDateString();
            if (! isset($buckets[$key])) {
                continue;
            }
            $buckets[$key]['uploads']++;
            $place = $file->esf_site_id ?: $file->esf_batch_id;
            if (is_string($place) && $place !== '') {
                $buckets[$key]['sites'][$place] = true;
            }
            if (is_string($file->uploaded_by) && $file->uploaded_by !== '') {
                $buckets[$key]['people'][$file->uploaded_by] = true;
            }
        }

        $rows = [];
        foreach (array_reverse($buckets, true) as $date => $bucket) {
            $rows[] = [
                'key' => $date,
                'label' => Carbon::parse($date, self::TIMEZONE)->format('j M'),
                'date' => $date,
                'uploads' => $bucket['uploads'],
                'sites' => count($bucket['sites']),
                'people' => count($bucket['people']),
                'value' => $bucket['uploads'],
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, ESiteFolderFile>  $files
     * @param  Collection<string, ESiteFolderSite>  $sites
     * @return list<array{key: string, label: string, value: int}>
     */
    private function regionRows(Collection $files, Collection $sites): array
    {
        $counts = [];
        foreach ($files as $file) {
            $site = $file->esf_site_id ? $sites->get((string) $file->esf_site_id) : null;
            $label = $site !== null && trim((string) $site->region) !== ''
                ? (string) $site->region
                : ($file->esf_batch_id ? 'Batch' : 'Unassigned');
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }
        arsort($counts);

        $rows = [];
        foreach ($counts as $label => $value) {
            $rows[] = ['key' => $label, 'label' => $label, 'value' => $value];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, ESiteFolderFile>  $files
     * @param  array<string, string>  $documents
     * @return list<array{key: string, label: string, value: int}>
     */
    private function documentRows(Collection $files, array $documents): array
    {
        $counts = [];
        foreach ($files as $file) {
            $code = (string) $file->register_code;
            $counts[$code] = ($counts[$code] ?? 0) + 1;
        }
        arsort($counts);

        $rows = [];
        $other = 0;
        $index = 0;
        foreach ($counts as $code => $value) {
            if ($index >= 8) {
                $other += $value;
                $index++;

                continue;
            }
            $name = $documents[$code] ?? '';
            $rows[] = [
                'key' => $code,
                'label' => $name !== '' ? $code.' · '.$name : $code,
                'value' => $value,
            ];
            $index++;
        }
        if ($other > 0) {
            $rows[] = ['key' => '__other__', 'label' => 'Other', 'value' => $other];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, ESiteFolderFile>  $files
     * @param  Collection<string, ESiteFolderSite>  $sites
     * @param  Collection<string, ESiteFolderBatch>  $batches
     * @param  array<string, string>  $names
     * @param  array<string, string>  $documents
     * @return list<array<string, mixed>>
     */
    private function recentRows(
        Collection $files,
        Collection $sites,
        Collection $batches,
        array $names,
        array $documents,
    ): array {
        $rows = [];
        foreach ($files as $file) {
            $site = $file->esf_site_id ? $sites->get((string) $file->esf_site_id) : null;
            $batch = $file->esf_batch_id ? $batches->get((string) $file->esf_batch_id) : null;
            $code = (string) $file->register_code;
            $rows[] = [
                'id' => (string) $file->id,
                'uploaded_at' => $this->uploadedAt($file)->timezone(self::TIMEZONE)->toIso8601String(),
                'site_id' => $site?->id,
                'site' => $site !== null
                    ? (string) $site->anchor_site_id
                    : ($batch !== null ? 'Batch '.$batch->reference : '—'),
                'region' => $site !== null ? (string) $site->region : null,
                'code' => $code,
                'document' => $documents[$code] ?? $code,
                'version' => (int) $file->version,
                'file_name' => (string) $file->display_name,
                'uploaded_by' => $names[(string) $file->uploaded_by] ?? '—',
            ];
        }

        return $rows;
    }

    /**
     * @param  Builder<ESiteFolderFile>  $visible
     * @return array{regions: list<string>, codes: list<array{code: string, name: string}>}
     */
    private function facets(Builder $visible): array
    {
        $siteIds = (clone $visible)->whereNotNull('esf_site_id')->distinct()->pluck('esf_site_id');
        $regions = ESiteFolderSite::query()
            ->whereIn('id', $siteIds)
            ->whereNotNull('region')
            ->where('region', '!=', '')
            ->distinct()
            ->orderBy('region')
            ->pluck('region')
            ->map(fn ($region): string => (string) $region)
            ->values()
            ->all();

        $names = $this->documentNames();
        $codes = (clone $visible)->distinct()->orderBy('register_code')->pluck('register_code')
            ->map(fn ($code): array => [
                'code' => (string) $code,
                'name' => $names[(string) $code] ?? (string) $code,
            ])
            ->values()
            ->all();

        return ['regions' => $regions, 'codes' => $codes];
    }

    /**
     * @param  Collection<int, ESiteFolderFile>  $files
     * @return Collection<string, ESiteFolderSite>
     */
    private function sitesFor(Collection $files): Collection
    {
        $ids = $files->pluck('esf_site_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return ESiteFolderSite::query()->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * @param  Collection<int, ESiteFolderFile>  $files
     * @return Collection<string, ESiteFolderBatch>
     */
    private function batchesFor(Collection $files): Collection
    {
        $ids = $files->pluck('esf_batch_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return ESiteFolderBatch::query()->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * @param  Collection<int, ESiteFolderFile>  $files
     * @return array<string, string>
     */
    private function uploaderNames(Collection $files): array
    {
        $ids = $files->pluck('uploaded_by')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return TenantUser::query()->whereIn('id', $ids)->pluck('name', 'id')
            ->map(fn ($name): string => (string) $name)
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function documentNames(): array
    {
        return ESiteFolderRegisterItem::query()->pluck('name', 'code')
            ->map(fn ($name): string => (string) $name)
            ->all();
    }

    /**
     * Stored timestamps are UTC. The datetime cast can shift them, so the day
     * bucket reads the raw value.
     */
    private function uploadedAt(ESiteFolderFile $file): Carbon
    {
        $raw = $file->getRawOriginal('created_at');
        if (is_string($raw) && $raw !== '') {
            return Carbon::parse($raw, 'UTC');
        }

        return Carbon::parse($file->created_at)->utc();
    }

    private function csv(string $value): string
    {
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }
}
