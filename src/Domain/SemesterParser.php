<?php

declare(strict_types=1);

namespace LmsMigrator\Domain;

/**
 * Normalizes legacy academic semester/level descriptors (Roman numerals or digits)
 * and selects canonical curriculum versions deterministically.
 */
final class SemesterParser
{
    /** @var array<string, int> */
    private const ROMAN_MAP = [
        'I' => 1,
        'II' => 2,
        'III' => 3,
        'IV' => 4,
        'V' => 5,
        'VI' => 6,
        'VII' => 7,
        'VIII' => 8,
        'IX' => 9,
        'X' => 10,
        'XI' => 11,
        'XII' => 12,
    ];

    public function parseTermNumber(string $rawLevel): int
    {
        $clean = trim($rawLevel);
        if ($clean === '') {
            return 1;
        }

        if (preg_match('/(?:Semestre|Semester|Term|Period)\s+([IVXLCDM]+|[0-9]+)/i', $clean, $m) === 1) {
            $token = strtoupper($m[1]);
            if (isset(self::ROMAN_MAP[$token])) {
                return self::ROMAN_MAP[$token];
            }
            $num = (int) $token;
            return $num > 0 ? $num : 1;
        }

        if (preg_match('/([0-9]+)/', $clean, $m) === 1) {
            $num = (int) $m[1];
            return $num > 0 ? $num : 1;
        }

        return 1;
    }

    /**
     * Select the canonical curriculum version by preferring the highest 4-digit year
     * and deprioritizing transitional/legacy versions.
     *
     * @param list<string> $versionNames
     */
    public function selectCanonicalVersion(array $versionNames): ?string
    {
        if ($versionNames === []) {
            return null;
        }

        $scored = [];
        foreach ($versionNames as $name) {
            $year = 0;
            if (preg_match('/(20\d{2})/', $name, $m) === 1) {
                $year = (int) $m[1];
            }
            $isTransitional = preg_match('/(transitorio|legacy|deprecated|draft)/i', $name) === 1;
            $scored[] = [
                'name' => $name,
                'year' => $year,
                'penalty' => $isTransitional ? 1 : 0,
            ];
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['penalty'] !== $b['penalty']) {
                return $a['penalty'] <=> $b['penalty'];
            }
            if ($a['year'] !== $b['year']) {
                return $b['year'] <=> $a['year'];
            }
            return strcmp($a['name'], $b['name']);
        });

        return $scored[0]['name'];
    }
}
