<?php

namespace App\Actions\MasterData\Room;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterData\Room;
use App\Support\SimrsFacilityConnection;

final class DeleteRoomAction
{
    /**
     * Periksa dependensi bed aktif lalu nonaktifkan & soft delete kamar dalam satu transaksi terkunci.
     */
    public function handle(Room $room): void
    {
        SimrsFacilityConnection::transaction(function () use ($room): void {
            $lockedRoom = Room::query()
                ->whereKey($room->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoom->beds()->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'Kamar tidak dapat dihapus karena masih digunakan oleh data tempat tidur (bed).'
                );
            }

            $lockedRoom->delete();
        });
    }
}
