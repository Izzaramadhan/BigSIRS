<?php

namespace App\Models\Concerns;

use App\Support\SimrsSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Shared helpers for SIMRS `ref_*` Data Dasar & Wilayah Eloquent models:
 * status mapping (`'1'`/`'0'` vs `1`/`0`), `legacy_id` accessor, and safe wildcard search.
 */
trait InteractsWithSimrsReference
{
    protected function storesIntegerStatus(): bool
    {
        return false;
    }

    /**
     * @return Attribute<int|string, mixed>
     */
    protected function legacyId(): Attribute
    {
        return Attribute::make(
            get: function (): int|string {
                $raw = $this->attributes['id'] ?? null;

                return $this->incrementing ? (int) ($raw ?? 0) : (string) ($raw ?? '');
            },
            set: fn (mixed $value): array => [],
        );
    }

    /**
     * @return Attribute<bool, mixed>
     */
    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: function (): bool {
                $default = $this->storesIntegerStatus() ? 1 : '1';
                $raw = $this->attributes['status'] ?? $default;

                return $raw === true || $raw === 1 || (string) $raw === '1';
            },
            set: function (mixed $value): array {
                $active = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? (bool) $value;

                return [
                    'status' => $this->storesIntegerStatus()
                        ? ($active ? 1 : 0)
                        : ($active ? '1' : '0'),
                ];
            },
        );
    }

    /**
     * @template TQuery of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TQuery>  $query
     * @return Builder<TQuery>
     */
    public function scopeActiveStatus(Builder $query): Builder
    {
        return $query->where(
            $this->qualifyColumn('status'),
            $this->storesIntegerStatus() ? 1 : '1',
        );
    }

    /**
     * @template TQuery of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TQuery>  $query
     * @param  list<string>  $columns
     * @return Builder<TQuery>
     */
    protected function scopeSearchColumns(Builder $query, string $search, array $columns): Builder
    {
        $like = SimrsSearch::pattern($search);
        if ($like === null || $columns === []) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($like, $columns): void {
            foreach ($columns as $index => $column) {
                $qualified = $this->qualifyColumn($column);
                if ($index === 0) {
                    $q->whereRaw("{$qualified} LIKE ? ESCAPE '!'", [$like]);
                } else {
                    $q->orWhereRaw("{$qualified} LIKE ? ESCAPE '!'", [$like]);
                }
            }
        });
    }

    protected static function toNullableString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
