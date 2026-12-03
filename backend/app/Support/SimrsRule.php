<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

final class SimrsRule
{
    /**
     * Ensure the attribute references an active (non-deleted) row in a SIMRS or Laravel table.
     */
    public static function exists(
        string $table,
        string $column = 'id',
        string $message = 'Referensi yang dipilih tidak valid atau sudah dihapus.',
        ?string $connection = null,
        string $deletedAtColumn = 'deleted_at',
        bool $checkDeletedMarker = true,
        ?string $activeStatus = null,
    ): ValidationRule {
        return new class($table, $column, $message, $connection, $deletedAtColumn, $checkDeletedMarker, $activeStatus) implements ValidationRule
        {
            public function __construct(
                private readonly string $table,
                private readonly string $column,
                private readonly string $message,
                private readonly ?string $connection,
                private readonly string $deletedAtColumn,
                private readonly bool $checkDeletedMarker,
                private readonly ?string $activeStatus,
            ) {}

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                if ($value === null || $value === '') {
                    return;
                }

                $query = ($this->connection ? DB::connection($this->connection) : DB::connection())
                    ->table($this->table)
                    ->where($this->column, $value);

                if ($this->checkDeletedMarker) {
                    DeletedMarker::applyNotDeletedConstraint($query, $this->table, $this->deletedAtColumn);
                }

                if ($this->activeStatus !== null) {
                    $query->where("{$this->table}.status", $this->activeStatus);
                }

                if (! $query->exists()) {
                    $fail($this->message);
                }
            }
        };
    }

    /**
     * Ensure the attribute is unique among active (non-deleted) rows.
     */
    public static function unique(
        string $table,
        string $column,
        string $message = 'Nilai sudah digunakan.',
        ?string $scopeColumn = null,
        mixed $scopeValue = null,
        mixed $ignoreId = null,
        string $idColumn = 'id',
        bool $caseInsensitive = true,
        ?string $connection = null,
        string $deletedAtColumn = 'deleted_at',
        bool $checkDeletedMarker = true,
        ?string $activeStatus = null,
    ): ValidationRule {
        return new class($table, $column, $message, $scopeColumn, $scopeValue, $ignoreId, $idColumn, $caseInsensitive, $connection, $deletedAtColumn, $checkDeletedMarker, $activeStatus) implements ValidationRule
        {
            public function __construct(
                private readonly string $table,
                private readonly string $column,
                private readonly string $message,
                private readonly ?string $scopeColumn,
                private readonly mixed $scopeValue,
                private readonly mixed $ignoreId,
                private readonly string $idColumn,
                private readonly bool $caseInsensitive,
                private readonly ?string $connection,
                private readonly string $deletedAtColumn,
                private readonly bool $checkDeletedMarker,
                private readonly ?string $activeStatus,
            ) {}

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                if ($value === null || $value === '') {
                    return;
                }

                $query = ($this->connection ? DB::connection($this->connection) : DB::connection())
                    ->table($this->table);

                if ($this->checkDeletedMarker) {
                    DeletedMarker::applyNotDeletedConstraint($query, $this->table, $this->deletedAtColumn);
                }

                if ($this->activeStatus !== null) {
                    $query->where("{$this->table}.status", $this->activeStatus);
                }

                if ($this->scopeColumn !== null) {
                    if ($this->scopeValue === null || $this->scopeValue === '') {
                        return;
                    }
                    $query->where($this->scopeColumn, $this->scopeValue);
                }

                if ($this->ignoreId !== null && $this->ignoreId !== '') {
                    $query->where($this->idColumn, '!=', $this->ignoreId);
                }

                if ($this->caseInsensitive && is_string($value)) {
                    $normalized = mb_strtolower(preg_replace('/\s+/', ' ', trim($value)) ?? '');
                    $query->whereRaw("LOWER(TRIM({$this->column})) = ?", [$normalized]);
                } else {
                    $query->where($this->column, $value);
                }

                if ($query->exists()) {
                    $fail($this->message);
                }
            }
        };
    }
}
