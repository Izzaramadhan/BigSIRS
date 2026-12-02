<?php

namespace App\Actions\MasterData\Bed;

use App\Models\MasterData\Bed;
use App\Support\SimrsFacilityConnection;

final class UpdateBedAction
{
    /**
     * Perbarui data bed pada tabel SIMRS `ref_bed`.
     *
     * @param  array{id_kamar: int, nama: string, deskripsi: ?string}  $columns
     */
    public function handle(Bed $bed, array $columns): Bed
    {
        return SimrsFacilityConnection::transaction(function () use ($bed, $columns): Bed {
            $lockedBed = Bed::query()
                ->whereKey($bed->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBed->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $lockedBed->save();

            return $lockedBed->load(['room.ward.floor.building', 'room.roomClass']);
        });
    }
}
