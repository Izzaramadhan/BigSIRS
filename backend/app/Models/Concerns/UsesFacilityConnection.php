<?php

namespace App\Models\Concerns;

use App\Support\SimrsFacilityConnection;

/**
 * Mengarahkan model cluster fasilitas (Gedung, Lantai, Bangsal, Kelas, Kamar, Bed) ke satu koneksi
 * aktif secara konsisten agar tidak terjadi split-brain antara `default` dan `legacy`.
 */
trait UsesFacilityConnection
{
    public function getConnectionName(): ?string
    {
        return SimrsFacilityConnection::name();
    }
}
