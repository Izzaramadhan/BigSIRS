<?php

namespace App\Actions\MasterData\Ward;

use App\Models\MasterData\Ward;
use App\Support\SimrsFacilityConnection;

final class UpdateWardAction
{
    /**
     * Perbarui data bangsal pada tabel SIMRS `ref_bangsal`.
     *
     * @param  array{id_lantai: int, kode: ?string, nama: string, deskripsi: ?string}  $columns
     */
    public function handle(Ward $ward, array $columns): Ward
    {
        return SimrsFacilityConnection::transaction(function () use ($ward, $columns): Ward {
            $lockedWard = Ward::query()
                ->whereKey($ward->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedWard->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $lockedWard->save();

            return $lockedWard->load('floor.building');
        });
    }
}
