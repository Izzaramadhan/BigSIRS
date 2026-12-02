<?php

namespace App\Actions\MasterData\Building;

use App\Models\MasterData\Building;
use App\Support\SimrsFacilityConnection;

final class UpdateBuildingAction
{
    /**
     * Perbarui data gedung pada tabel SIMRS `ref_gedung`.
     *
     * @param  array{nama: string, deskripsi: ?string}  $columns
     */
    public function handle(Building $building, array $columns): Building
    {
        return SimrsFacilityConnection::transaction(function () use ($building, $columns): Building {
            $lockedBuilding = Building::query()
                ->whereKey($building->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBuilding->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $lockedBuilding->save();

            return $lockedBuilding;
        });
    }
}
