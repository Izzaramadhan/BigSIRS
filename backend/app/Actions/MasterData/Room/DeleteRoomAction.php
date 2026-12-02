<?php

namespace App\Actions\MasterData\Room;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterData\Room;
use Illuminate\Support\Facades\DB;

final class DeleteRoomAction
{
    /**
     * Periksa dependensi bed aktif lalu nonaktifkan & soft delete kamar dalam satu transaksi terkunci.
     */
    public function handle(Room $room): void
    {
        DB::transaction(function () use ($room): void {
            $lockedRoom = Room::query()
                ->whereKey($room->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRoom->beds()->whereNull('deleted_at')->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'Kamar tidak dapat dihapus karena masih digunakan oleh data tempat tidur (bed).'
                );
            }

            $lockedRoom->delete();
        });
    }
}
