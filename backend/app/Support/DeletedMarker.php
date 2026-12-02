<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;

final class DeletedMarker
{
    public const string ACTIVE_DATETIME = '0000-00-00 00:00:00';

    public const string ACTIVE_DATE = '0000-00-00';

    /**
     * Apply SIMRS active-record filter where NULL or zero-date values indicate active rows.
     */
    public static function applyNotDeletedConstraint(
        QueryBuilder $query,
        string $table,
        string $column = 'deleted_at',
    ): void {
        $qualified = "{$table}.{$column}";

        $query->where(function (QueryBuilder $nested) use ($qualified): void {
            $nested->whereNull($qualified)
                ->orWhere($qualified, self::ACTIVE_DATETIME)
                ->orWhere($qualified, self::ACTIVE_DATE);
        });
    }

    public static function isMarkedDeleted(mixed $value): bool
    {
        return $value !== null
            && $value !== ''
            && $value !== self::ACTIVE_DATETIME
            && $value !== self::ACTIVE_DATE;
    }
}
