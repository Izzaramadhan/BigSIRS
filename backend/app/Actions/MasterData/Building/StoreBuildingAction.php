<?php

namespace App\Actions\MasterData\Building;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Building;
use App\Support\DeletedMarker;
use App\Support\SimrsFacilityConnection;

final class StoreBuildingAction
{
    /**
     * Simpan gedung baru ke tabel SIMRS `ref_gedung` dengan status aktif dan penanda awal.
     *
     * @param  array{nama: string, deskripsi: ?string}  $columns
     */
    public function handle(array $columns): Building
    {
        return SimrsFacilityConnection::transaction(function () use ($columns): Building {
            $now = now()->format('Y-m-d H:i:s');

            return Building::create([
                ...$columns,
                'status' => ActiveFlag::Active,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            ]);
        });
    }
}
