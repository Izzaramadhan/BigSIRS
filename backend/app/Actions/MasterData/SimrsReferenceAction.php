<?php

namespace App\Actions\MasterData;

use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\HasDeletedMarker;
use App\Support\DeletedMarker;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Eksekutor transaksi bersama untuk operasi tulis, perubahan status,
 * dan pemeriksaan dependensi + soft delete pada entitas referensi SIMRS `ref_*`.
 */
final class SimrsReferenceAction
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $columns
     * @param  Closure(Closure(): TModel): TModel  $transaction
     * @return TModel
     */
    public function create(string $modelClass, array $columns, Closure $transaction, bool $intStatus = false): Model
    {
        return $transaction(function () use ($modelClass, $columns, $intStatus): Model {
            $now = now()->format('Y-m-d H:i:s');
            $isActive = (bool) ($columns['is_active'] ?? true);
            $defaultStatus = $intStatus ? ($isActive ? 1 : 0) : ($isActive ? '1' : '0');

            /** @var TModel $created */
            $created = $modelClass::query()->create([
                ...$columns,
                'status' => $columns['status'] ?? $defaultStatus,
                'created_at' => $columns['created_at'] ?? $now,
                'updated_at' => $columns['updated_at'] ?? $now,
                'deleted_at' => $columns['deleted_at'] ?? DeletedMarker::ACTIVE_DATETIME,
            ]);

            return $created;
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $columns
     * @param  Closure(Closure(): TModel): TModel  $transaction
     * @return TModel
     */
    public function update(Model $model, array $columns, Closure $transaction): Model
    {
        return $transaction(function () use ($model, $columns): Model {
            /** @var TModel $locked */
            $locked = $model->newQuery()
                ->whereKey($model->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $locked->save();

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  Closure(Closure(): TModel): TModel  $transaction
     * @return TModel
     */
    public function updateStatus(Model $model, bool $isActive, Closure $transaction): Model
    {
        return $this->update($model, ['is_active' => $isActive], $transaction);
    }

    /**
     * Periksa dependensi di bawah penguncian baris lalu lakukan soft delete dalam satu transaksi.
     *
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  Closure(Closure(): void): void  $transaction
     * @param  (Closure(TModel): void)|null  $assertCanDelete
     */
    public function delete(Model $model, Closure $transaction, ?Closure $assertCanDelete = null): void
    {
        $transaction(function () use ($model, $assertCanDelete): void {
            /** @var TModel $locked */
            $locked = $model->newQuery()
                ->whereKey($model->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($assertCanDelete !== null) {
                $assertCanDelete($locked);
            }

            if (in_array(HasDeletedMarker::class, class_uses_recursive($locked), true)) {
                $locked->delete();

                return;
            }

            $locked->delete();
        });
    }

    public static function denyDelete(string $message, int $statusCode = 422): never
    {
        throw new BusinessRuleException($message, $statusCode);
    }
}
