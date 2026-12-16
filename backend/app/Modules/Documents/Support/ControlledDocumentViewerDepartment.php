<?php

declare(strict_types=1);

namespace App\Modules\Documents\Support;

/**
 * Maps a person's profile department onto the register's department names.
 * Profile labels (Finance and Accounting) and register labels (Financial Accounting Department) differ.
 */
final class ControlledDocumentViewerDepartment
{
    /** @var list<string> */
    private const STOP_WORDS = ['and', 'of', 'the', 'for', 'department', 'office', 'dept'];

    /**
     * @param  list<array{code: string, label: string}>  $catalog
     * @return list<string>
     */
    public static function filterValues(string $profileDepartment, array $catalog): array
    {
        $profile = trim($profileDepartment);
        if ($profile === '') {
            return [];
        }

        $values = [$profile];
        foreach (self::bestMatches($profile, $catalog) as $row) {
            if ($row['code'] !== '') {
                $values[] = $row['code'];
            }
            if ($row['label'] !== '') {
                $values[] = $row['label'];
            }
        }

        return array_values(array_unique($values));
    }

    /**
     * @param  list<array{code: string, label: string}>  $catalog
     * @return list<array{code: string, label: string}>
     */
    private static function bestMatches(string $profile, array $catalog): array
    {
        $bestScore = 0;
        $best = [];
        foreach ($catalog as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));
            if ($code === '' && $label === '') {
                continue;
            }
            $score = self::score($profile, $code, $label);
            if ($score < 1 || $score < $bestScore) {
                continue;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = [];
            }
            $best[] = ['code' => $code, 'label' => $label];
        }

        return $best;
    }

    private static function score(string $profile, string $code, string $label): int
    {
        $profileKey = self::exactKey($profile);
        if ($profileKey !== '' && ($profileKey === self::exactKey($label) || $profileKey === self::exactKey($code))) {
            return 1000;
        }

        $profileTokens = self::tokens($profile);
        $labelTokens = self::tokens($label);
        if ($profileTokens !== [] && $profileTokens === $labelTokens) {
            return 800 + count($profileTokens);
        }

        $codeKey = strtolower($code);
        if ($codeKey !== '' && in_array($codeKey, self::rawTokens($profile), true)) {
            return 700;
        }

        if ($profileTokens === [] || $labelTokens === []) {
            return 0;
        }

        $small = count($profileTokens) <= count($labelTokens) ? $profileTokens : $labelTokens;
        $large = count($profileTokens) <= count($labelTokens) ? $labelTokens : $profileTokens;
        if (count($small) < 2) {
            return 0;
        }

        $overlap = array_intersect($small, $large);
        if (count($overlap) !== count($small)) {
            return 0;
        }

        return 500 + count($overlap);
    }

    private static function exactKey(string $value): string
    {
        $value = strtolower(str_replace('&', ' and ', trim($value)));
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    /**
     * @return list<string>
     */
    private static function tokens(string $value): array
    {
        $tokens = [];
        foreach (self::rawTokens($value) as $token) {
            if (in_array($token, self::STOP_WORDS, true)) {
                continue;
            }
            $tokens[] = self::stem($token);
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @return list<string>
     */
    private static function rawTokens(string $value): array
    {
        $value = strtolower(str_replace('&', ' and ', $value));
        $parts = preg_split('/[^a-z0-9]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(
            $parts,
            static fn (string $token): bool => strlen($token) >= 2,
        ));
    }

    private static function stem(string $token): string
    {
        if (str_starts_with($token, 'financ')) {
            return 'finance';
        }
        if (str_ends_with($token, 's') && ! str_ends_with($token, 'ss') && strlen($token) > 4) {
            return substr($token, 0, -1);
        }

        return $token;
    }
}
