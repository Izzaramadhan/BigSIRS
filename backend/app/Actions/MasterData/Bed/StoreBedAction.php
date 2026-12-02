<?php

namespace App\Actions\MasterData\Bed;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Bed;
use App\Support\DeletedMarker;
use App\Support\SimrsFacilityConnection;

final class StoreBedAction
{
    /**
     * Simpan bed baru ke tabel SIMRS `ref_bed` dengan status aktif dan penanda awal.
     *
     * @param  array{id_kamar: int, nama: string, deskripsi: ?string}  $columns
     */
    public function handle(array $columns): Bed
    {
        return SimrsFacilityConnection::transaction(function () use ($columns): Bed {
            $now = now()->format('Y-m-d H:i:s');

            $bed = Bed::create([
                ...$columns,
                'tersedia' => 'kosong',
                'status' => ActiveFlag::Active,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            ]);

            return $bed->load(['room.ward.floor.building', 'room.roomClass']);
        });
    }
}
