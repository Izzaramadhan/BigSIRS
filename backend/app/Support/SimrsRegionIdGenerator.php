<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Penghasil primary key string numerik yang unik untuk `ref_kabupaten` dan `ref_kecamatan`.
 */
final class SimrsRegionIdGenerator
{
    public static function nextId(string $table, ?string $connection = null): string
    {
        $resolvedConnection = $connection ?? SimrsRegionConnection::forTable($table);
        $ids = DB::connection($resolvedConnection)
            ->table($table)
            ->pluck('id');

        $max = 0;
        foreach ($ids as $id) {
            $raw = trim((string) $id);
            if (preg_match('/^\d+$/', $raw) === 1) {
                $numeric = (int) $raw;
                if ($numeric > $max) {
                    $max = $numeric;
                }
            }
        }

        return (string) ($max + 1);
    }
}
