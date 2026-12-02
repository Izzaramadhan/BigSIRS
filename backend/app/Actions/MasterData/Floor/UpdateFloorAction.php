<?php

namespace App\Actions\MasterData\Floor;

use App\Models\MasterData\Floor;
use App\Support\SimrsFacilityConnection;

final class UpdateFloorAction
{
    /**
     * Perbarui data lantai pada tabel SIMRS `ref_lantai`.
     *
     * @param  array{id_gedung: int, nama: string, deskripsi: ?string}  $columns
     */
    public function handle(Floor $floor, array $columns): Floor
    {
        return SimrsFacilityConnection::transaction(function () use ($floor, $columns): Floor {
            $lockedFloor = Floor::query()
                ->whereKey($floor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedFloor->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $lockedFloor->save();

            return $lockedFloor->load('building');
        });
    }
}
