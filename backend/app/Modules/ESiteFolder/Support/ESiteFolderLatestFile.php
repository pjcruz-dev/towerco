<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Support;

use App\Modules\ESiteFolder\Models\ESiteFolderFile;
use App\Modules\ESiteFolder\Models\ESiteFolderSite;

final class ESiteFolderLatestFile
{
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
}
