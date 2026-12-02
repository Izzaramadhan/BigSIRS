<?php

namespace App\Actions\MasterData\Floor;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Floor;
use App\Support\DeletedMarker;
use App\Support\SimrsFacilityConnection;

final class StoreFloorAction
{
    /**
     * Simpan lantai baru ke tabel SIMRS `ref_lantai` dengan status aktif dan penanda awal.
     *
     * @param  array{id_gedung: int, nama: string, deskripsi: ?string}  $columns
     */
    public function handle(array $columns): Floor
    {
        return SimrsFacilityConnection::transaction(function () use ($columns): Floor {
            $now = now()->format('Y-m-d H:i:s');

            $floor = Floor::create([
                ...$columns,
                'status' => ActiveFlag::Active,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            ]);

            return $floor->load('building');
        });
    }
}
