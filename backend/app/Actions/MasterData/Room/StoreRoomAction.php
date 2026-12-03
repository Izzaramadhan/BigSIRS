<?php

namespace App\Actions\MasterData\Room;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Room;
use App\Support\DeletedMarker;
use App\Support\SimrsFacilityConnection;

final class StoreRoomAction
{
    /**
     * Simpan kamar baru ke tabel SIMRS `ref_kamar` dengan status aktif dan penanda awal.
     *
     * @param  array{id_bangsal: int, id_kelas: int, kode: ?string, nama: string, deskripsi: ?string}  $columns
     */
    public function handle(array $columns): Room
    {
        return SimrsFacilityConnection::transaction(function () use ($columns): Room {
            $now = now()->format('Y-m-d H:i:s');

            $room = Room::create([
                ...$columns,
                'status' => ActiveFlag::Active,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                'status_update_aplicares' => 0,
                'status_update_sirs' => 0,
            ]);

            return $room->load(['ward.floor.building', 'roomClass']);
        });
    }
}
