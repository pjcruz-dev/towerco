<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Support;

use App\Modules\ESiteFolder\Models\ESiteFolderFile;

final class ESiteFolderFileRules
{
    /**
     * @return list<string>
     */
    public static function tags(?string $subCodes): array
    {
        if ($subCodes === null || trim($subCodes) === '') {
            return [];
        }

        $chunks = preg_split('/[;,]/', $subCodes) ?: [];
        $tags = [];
        foreach ($chunks as $chunk) {
            $tag = trim((string) preg_replace('/^proposed:\s*/i', '', trim((string) $chunk)));
            if ($tag !== '' && preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,31}$/', $tag) === 1) {
                $tags[] = strtoupper($tag);
            }
        }

        return array_values(array_unique($tags));
    }

    /**
     * @return array{anchor: string, code: string, sub_code: ?string, date: string, version: int}|null
     */
    public static function parseDisplayName(string $name): ?array
    {
        $base = basename(str_replace('\\', '/', trim($name)));
        if (preg_match('/^(.+)_(D\d{2}|E\d{2})(?:-([A-Za-z0-9][A-Za-z0-9-]{0,31}))?_(\d{8})_v(\d+)\.pdf$/i', $base, $match) !== 1) {
            return null;
        }

        $anchor = (string) $match[1];
        if ($anchor === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $anchor) !== 1) {
            return null;
        }

        return [
            'anchor' => $anchor,
            'code' => strtoupper((string) $match[2]),
            'sub_code' => isset($match[3]) && $match[3] !== '' ? strtoupper((string) $match[3]) : null,
            'date' => (string) $match[4],
            'version' => (int) $match[5],
        ];
    }

    public static function displayName(string $key, string $code, ?string $subCode, int $version, string $date): string
    {
        $tag = $subCode !== null && $subCode !== '' ? '-'.$subCode : '';
        $padded = str_pad((string) $version, 2, '0', STR_PAD_LEFT);

        return $key.'_'.$code.$tag.'_'.$date.'_v'.$padded.'.pdf';
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function summary(?ESiteFolderFile $file, ?string $uploadedByName = null): ?array
    {
        if ($file === null) {
            return null;
        }

        return [
            'id' => (string) $file->id,
            'display_name' => (string) $file->display_name,
            'version' => (int) $file->version,
            'sub_code' => $file->sub_code,
            'scan_state' => (string) $file->scan_state,
            'created_at' => $file->created_at?->toIso8601String(),
            'uploaded_by_name' => $uploadedByName,
        ];
    }
}
