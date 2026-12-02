<?php

namespace App\Models\Concerns;

use App\Support\Editor;
use App\Support\ResolvesLegacyAuditUser;

trait TracksEditor
{
    public static function bootTracksEditor(): void
    {
        static::creating(function (self $model): void {
            $model->stampEditorColumn();
        });

        static::updating(function (self $model): void {
            $model->stampEditorColumn();
        });
    }

    public function stampEditorColumn(): void
    {
        if (Editor::hasOverride()) {
            $this->setAttribute($this->getEditorColumn(), Editor::currentId());

            return;
        }

        $editorId = $this->resolveEditorId();
        if ($editorId !== null) {
            $this->setAttribute($this->getEditorColumn(), $editorId);
        }
    }

    public function resolveEditorId(): ?int
    {
        if (Editor::hasOverride()) {
            return Editor::currentId();
        }

        return ResolvesLegacyAuditUser::resolveNullable();
    }

    public function getEditorColumn(): string
    {
        return 'id_user';
    }
}
