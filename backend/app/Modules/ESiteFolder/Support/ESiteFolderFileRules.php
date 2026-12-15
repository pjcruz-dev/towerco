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
     * @return list<array{tag: string, proposed: bool}>
     */
    public static function subCodeList(?string $subCodes): array
    {
        if ($subCodes === null || trim($subCodes) === '') {
            return [];
        }

        $chunks = preg_split('/[;,]/', $subCodes) ?: [];
        $items = [];
        foreach ($chunks as $chunk) {
            $raw = trim((string) $chunk);
            if ($raw === '') {
                continue;
            }
            $proposed = preg_match('/^proposed:\s*/i', $raw) === 1;
            $tag = trim((string) preg_replace('/^proposed:\s*/i', '', $raw));
            if ($tag === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,31}$/', $tag) !== 1) {
                continue;
            }
            $tag = strtoupper($tag);
            $items[$tag] = ['tag' => $tag, 'proposed' => $proposed];
        }

        return array_values($items);
    }

    /**
     * @param  list<array{tag: string, proposed: bool}>  $items
     */
    public static function formatSubCodes(array $items): ?string
    {
        if ($items === []) {
            return null;
        }

        $parts = [];
        foreach ($items as $item) {
            $parts[] = $item['proposed'] ? 'proposed: '.$item['tag'] : $item['tag'];
        }

        return implode(', ', $parts);
    }

    public static function renameDisplayName(string $displayName, string $code, string $from, string $to): string
    {
        $parsed = self::parseDisplayName($displayName);
        if (
            $parsed !== null
            && $parsed['code'] === strtoupper($code)
            && strtoupper((string) $parsed['sub_code']) === strtoupper($from)
        ) {
            return self::displayName($parsed['anchor'], $parsed['code'], strtoupper($to), $parsed['version'], $parsed['date']);
        }

        $pattern = '/_'.preg_quote(strtoupper($code), '/').'-'.preg_quote(strtoupper($from), '/').'_/i';
        $replaced = preg_replace($pattern, '_'.strtoupper($code).'-'.strtoupper($to).'_', $displayName, 1);

        return is_string($replaced) ? $replaced : $displayName;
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

    /**
     * Bulk upload reads the site id and the document code, then ignores the rest of the name.
     * SITEID_D08.pdf, SITEID_D08_X-X-X.pdf, and SITEID_D08_YYYYMMDD_v01.pdf all match D08.
     * A sub-code stays on the code: SITEID_D26-TITLE_X-X-X.pdf.
     *
     * @return array{anchor: string, code: string, sub_code: ?string, date: string, version: int}|null
     */
    public static function parseUploadName(string $name): ?array
    {
        $base = basename(str_replace('\\', '/', trim($name)));
        if (preg_match('/^(.+)\.pdf$/i', $base, $file) !== 1) {
            return null;
        }

        $parts = explode('_', (string) $file[1]);
        $codeIndex = null;
        $code = null;
        $subCode = null;
        foreach ($parts as $index => $part) {
            if ($index === 0 || preg_match('/^(D\d{2}|E\d{2})(?:-([A-Za-z0-9][A-Za-z0-9-]{0,31}))?$/i', $part, $match) !== 1) {
                continue;
            }

            $codeIndex = $index;
            $code = strtoupper((string) $match[1]);
            $subCode = isset($match[2]) && $match[2] !== '' ? strtoupper((string) $match[2]) : null;
            break;
        }

        if ($codeIndex === null || $code === null) {
            return null;
        }

        $anchor = implode('_', array_slice($parts, 0, $codeIndex));
        if ($anchor === '' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $anchor) !== 1) {
            return null;
        }

        return [
            'anchor' => $anchor,
            'code' => $code,
            'sub_code' => $subCode,
            'date' => '',
            'version' => 0,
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
