<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Support;

use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;

final class ESiteFolderLatestFile
{
    /**
     * One current file per site or batch, document, and sub-code.
     * The highest version wins. A tie keeps the later upload.
     *
     * @param  iterable<int, ESiteFolderFile>  $files
     * @return list<ESiteFolderFile>
     */
    public static function current(iterable $files): array
    {
        $best = [];
        foreach ($files as $file) {
            $place = (string) ($file->esf_site_id ?: $file->esf_batch_id);
            $subCode = strtoupper(trim((string) ($file->sub_code ?? '')));
            $key = $place.'|'.(string) $file->register_code.'|'.$subCode;
            $held = $best[$key] ?? null;
            if (! $held instanceof ESiteFolderFile || self::isNewer($file, $held)) {
                $best[$key] = $file;
            }
        }

        return array_values($best);
    }

    public static function forRemoval(ESiteFolderSite $site, string $code, bool $scoped, ?string $subCode): ESiteFolderFile
    {
        $query = ESiteFolderFile::query()->where('esf_site_id', $site->id)->where('register_code', $code);
        if ($scoped && $subCode === null) {
            $query->where(function ($inner): void {
                $inner->whereNull('sub_code')->orWhere('sub_code', '');
            });
        } elseif ($scoped) {
            $query->whereRaw('UPPER(sub_code) = ?', [$subCode]);
        }
        $file = $query->orderByDesc('version')->orderByDesc('id')->lockForUpdate()->first();
        abort_if(! $file instanceof ESiteFolderFile, 404);

        return $file;
    }

    private static function isNewer(ESiteFolderFile $candidate, ESiteFolderFile $held): bool
    {
        if ((int) $candidate->version !== (int) $held->version) {
            return (int) $candidate->version > (int) $held->version;
        }

        $candidateAt = self::stamp($candidate);
        $heldAt = self::stamp($held);
        if ($candidateAt !== $heldAt) {
            return $candidateAt > $heldAt;
        }

        return strcmp((string) $candidate->id, (string) $held->id) > 0;
    }

    private static function stamp(ESiteFolderFile $file): string
    {
        $raw = $file->getRawOriginal('created_at');

        return is_string($raw) && $raw !== '' ? $raw : (string) $file->created_at;
    }
}
