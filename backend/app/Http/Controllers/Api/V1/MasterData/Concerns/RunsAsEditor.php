<?php

namespace App\Http\Controllers\Api\V1\MasterData\Concerns;

use App\Support\Editor;

/**
 * Menjalankan Action tulis dalam konteks id_user legacy pemakai terautentikasi tanpa fallback ID 1.
 */
trait RunsAsEditor
{
    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function runAsEditor(?int $legacyUserId, callable $callback): mixed
    {
        if ($legacyUserId !== null) {
            return Editor::actAs($legacyUserId, $callback);
        }

        return $callback();
    }
}
