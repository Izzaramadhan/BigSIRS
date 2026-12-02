<?php

namespace App\Models\Concerns;

use App\Enums\ActiveFlag;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait HasDeletedMarker
{
    public static function bootHasDeletedMarker(): void
    {
        static::addGlobalScope('notDeleted', function (Builder $builder): void {
            /** @var self $model */
            $model = $builder->getModel();
            DeletedMarker::applyNotDeletedConstraint(
                $builder,
                $model->getTable(),
                $model->getDeletedAtMarkerColumn(),
            );
        });

        static::creating(function (Model $model): void {
            if (! in_array(HasDeletedMarker::class, class_uses_recursive($model), true)) {
                return;
            }

            /** @var self $model */
            $column = $model->getDeletedAtMarkerColumn();
            if (empty($model->getAttribute($column))) {
                $model->setAttribute($column, DeletedMarker::ACTIVE_DATETIME);
            }

            if ($model->hasActiveStatusColumn() && $model->getAttribute('status') === null) {
                $model->setAttribute('status', ActiveFlag::Active);
            }

            if ($model->getAttribute('created_at') === null) {
                $model->setAttribute('created_at', now()->format('Y-m-d H:i:s'));
            }
        });
    }

    public function getDeletedAtMarkerColumn(): string
    {
        return 'deleted_at';
    }

    public function hasActiveStatusColumn(): bool
    {
        return true;
    }

    /**
     * Soft delete SIMRS row by setting status = '0' and deleted_at = current timestamp.
     */
    protected function performDeleteOnModel(): void
    {
        $now = now()->format('Y-m-d H:i:s');
        $column = $this->getDeletedAtMarkerColumn();

        $updates = [
            $column => $now,
            'updated_at' => $now,
        ];

        if ($this->hasActiveStatusColumn()) {
            $updates['status'] = ActiveFlag::Inactive->value;
        }

        if (in_array(TracksEditor::class, class_uses_recursive(static::class), true)) {
            $editorId = $this->resolveEditorId();
            if ($editorId !== null) {
                $updates['id_user'] = $editorId;
            }
        }

        $this->newModelQuery()
            ->whereKey($this->getKey())
            ->update($updates);

        $this->forceFill($updates);
        $this->syncOriginal();
    }

    public function isMarkedDeleted(): bool
    {
        return DeletedMarker::isMarkedDeleted(
            $this->getAttribute($this->getDeletedAtMarkerColumn())
        );
    }

    public function trashed(): bool
    {
        return $this->isMarkedDeleted();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithDeletedMarkers(Builder $query): Builder
    {
        return $query->withoutGlobalScope('notDeleted');
    }

    /**
     * Alias kompatibilitas untuk pola query SoftDeletes standar.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithTrashed(Builder $query): Builder
    {
        return $this->scopeWithDeletedMarkers($query);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        $table = $this->getTable();

        return $query->where(function (Builder $nested) use ($table): void {
            $nested->where("{$table}.status", ActiveFlag::Active->value)
                ->orWhere("{$table}.status", 1);
        });
    }
}
