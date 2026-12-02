<?php

namespace App\Actions\MasterData\Building;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterData\Building;
use App\Support\SimrsFacilityConnection;

final class DeleteBuildingAction
{
    /**
     * Periksa dependensi lantai aktif lalu soft delete gedung dalam satu transaksi terkunci.
     */
    public function handle(Building $building): void
    {
        SimrsFacilityConnection::transaction(function () use ($building): void {
            $lockedBuilding = Building::query()
                ->whereKey($building->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBuilding->floors()->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'Gedung tidak dapat dihapus karena masih digunakan oleh data lantai.'
                );
            }

            $lockedBuilding->delete();
        });
    }
}
