<?php

namespace App\Actions\MasterData\RoomClass;

use App\Enums\ActiveFlag;
use App\Models\MasterData\RoomClass;
use App\Support\DeletedMarker;
use App\Support\SimrsFacilityConnection;

final class StoreRoomClassAction
{
    /**
     * Simpan kelas perawatan baru ke tabel SIMRS `ref_kelas` dengan status aktif dan penanda awal.
     *
     * @param  array{kode: string, nama: string, harga: float|int, deskripsi: ?string, kode_aplicares: ?string, kode_sirs: ?string}  $columns
     */
    public function handle(array $columns): RoomClass
    {
        return SimrsFacilityConnection::transaction(function () use ($columns): RoomClass {
            $now = now()->format('Y-m-d H:i:s');

            return RoomClass::create([
                ...$columns,
                'status' => ActiveFlag::Active,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            ]);
        });
    }
}
