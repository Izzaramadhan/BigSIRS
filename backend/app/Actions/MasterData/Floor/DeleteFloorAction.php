<?php

namespace App\Actions\MasterData\Floor;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterData\Floor;
use App\Support\SimrsFacilityConnection;

final class DeleteFloorAction
{
    /**
     * Periksa dependensi bangsal aktif lalu soft delete lantai dalam satu transaksi terkunci.
     */
    public function handle(Floor $floor): void
    {
        SimrsFacilityConnection::transaction(function () use ($floor): void {
            $lockedFloor = Floor::query()
                ->whereKey($floor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedFloor->wards()->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'Lantai tidak dapat dihapus karena masih digunakan oleh data bangsal.'
                );
            }

            $lockedFloor->delete();
        });
    }
}
