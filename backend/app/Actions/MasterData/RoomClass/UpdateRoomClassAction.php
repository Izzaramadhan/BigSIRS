<?php

namespace App\Actions\MasterData\RoomClass;

use App\Models\MasterData\RoomClass;
use App\Support\SimrsFacilityConnection;

final class UpdateRoomClassAction
{
    /**
     * Perbarui data kelas perawatan pada tabel SIMRS `ref_kelas`.
     *
     * @param  array{kode: string, nama: string, harga: float|int, deskripsi: ?string, kode_aplicares: ?string, kode_sirs: ?string}  $columns
     */
    public function handle(RoomClass $roomClass, array $columns): RoomClass
    {
        return SimrsFacilityConnection::transaction(function () use ($roomClass, $columns): RoomClass {
            $lockedRoomClass = RoomClass::query()
                ->whereKey($roomClass->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedRoomClass->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $lockedRoomClass->save();

            return $lockedRoomClass;
        });
    }
}
