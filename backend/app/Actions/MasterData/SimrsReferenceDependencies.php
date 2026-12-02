<?php

namespace App\Actions\MasterData;

use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Helper bersama untuk memeriksa keterpakaian ID referensi pada tabel internal dan SIMRS legacy.
 */
final class SimrsReferenceDependencies
{
    /**
     * @param  array<int, array{table: string, column: string, connection?: string|null, legacy?: bool}>  $checks
     */
    public function hasAnyReference(int|string $id, array $checks): bool
    {
        foreach ($checks as $check) {
            $isLegacy = $check['legacy'] ?? false;
            $table = $check['table'];
            $column = $check['column'];

            if ($isLegacy) {
                if (! LegacyAccess::isAvailable($table)) {
                    continue;
                }
                $connection = 'legacy';
            } else {
                $connection = $check['connection'] ?? null;
            }

            $schema = Schema::connection($connection);
            if (! $schema->hasTable($table) || ! $schema->hasColumn($table, $column)) {
                continue;
            }

            $query = DB::connection($connection)->table($table)->where($column, $id);

            if ($schema->hasColumn($table, 'deleted_at')) {
                $query->where(static function ($q): void {
                    $q->whereNull('deleted_at')
                        ->orWhere('deleted_at', DeletedMarker::ACTIVE_DATETIME);
                });
            }

            if ($query->lockForUpdate()->exists()) {
                return true;
            }
        }

        return false;
    }
}
