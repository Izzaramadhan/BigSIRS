<?php

namespace App\Support;

/**
 * Helper konsisten untuk menghasilkan pola LIKE yang aman terhadap wildcard SQL (`%`, `_`).
 */
final class SimrsSearch
{
    public static function pattern(?string $term): ?string
    {
        $trimmed = trim((string) $term);
        if ($trimmed === '') {
            return null;
        }

        $escaped = strtr($trimmed, [
            '!' => '!!',
            '%' => '!%',
            '_' => '!_',
        ]);

        return "%{$escaped}%";
    }
}
