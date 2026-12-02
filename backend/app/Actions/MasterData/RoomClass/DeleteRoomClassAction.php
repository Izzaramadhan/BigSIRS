<?php

namespace App\Actions\MasterData\RoomClass;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterData\RoomClass;
use App\Support\SimrsFacilityConnection;

final class DeleteRoomClassAction
{
    /**
     * Periksa dependensi kamar aktif lalu soft delete kelas perawatan dalam satu transaksi terkunci.
     */
    public function handle(RoomClass $roomClass): void
    {
        SimrsFacilityConnection::transaction(function () use ($roomClass): void {
            $lockedRoomClass = RoomClass::query()
                ->whereKey($roomClass->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoomClass->rooms()->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'Data kelas tidak dapat dihapus karena masih digunakan oleh data kamar.'
                );
            }

            $lockedRoomClass->delete();
        });
    }
}
