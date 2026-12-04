<?php

namespace App\Models\Concerns;

use App\Support\LegacyAccess;
use App\Support\SimrsSdmConnection;
use Illuminate\Database\Eloquent\Model;

/**
 * Mengarahkan model cluster Poliklinik & SDM SIMRS ke koneksi aktif subclusternya secara konsisten,
 * termasuk menyamakan koneksi saat membaca model relasi SDM terkait.
 */
trait UsesSdmConnection
{
    public function getConnectionName(): ?string
    {
        return $this->connection ?? SimrsSdmConnection::forTable($this->getTable());
    }

    /**
     * @template TRelated of Model
     *
     * @param  class-string<TRelated>  $class
     * @return TRelated
     */
    protected function newRelatedInstance($class)
    {
        return tap(new $class, function ($instance): void {
            if (in_array(self::class, class_uses_recursive($instance), true)) {
                $conn = $this->getConnectionName() ?? (string) config('database.default');
                if ($conn !== 'legacy' || LegacyAccess::hasTable($instance->getTable())) {
                    $instance->setConnection($conn);
                }

                return;
            }

            if (! $instance->getConnectionName()) {
                $instance->setConnection($this->connection);
            }
        });
    }
}
