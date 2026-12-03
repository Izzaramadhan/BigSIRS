<?php

namespace App\Actions\MasterData\Room;

use App\Models\MasterData\Room;
use App\Support\SimrsFacilityConnection;

final class UpdateRoomAction
{
    /**
     * Perbarui data kamar di `ref_kamar` tanpa mengubah penanda integrasi BPJS/SIRS.
     *
     * @param  array{id_bangsal: int, id_kelas: int, kode: ?string, nama: string, deskripsi: ?string}  $columns
     */
    public function handle(Room $room, array $columns): Room
    {
        return SimrsFacilityConnection::transaction(function () use ($room, $columns): Room {
            $lockedRoom = Room::query()
                ->whereKey($room->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedRoom->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $lockedRoom->save();

            return $lockedRoom->load(['ward.floor.building', 'roomClass']);
        });
    }
}
