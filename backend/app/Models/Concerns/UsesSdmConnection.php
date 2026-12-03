<?php

namespace App\Models\Concerns;

use App\Support\SimrsSdmConnection;

/**
 * Mengarahkan model cluster Poliklinik & SDM SIMRS ke koneksi aktif subclusternya secara konsisten.
 */
trait UsesSdmConnection
{
    public function getConnectionName(): ?string
    {
        return SimrsSdmConnection::forTable($this->getTable());
    }
}
