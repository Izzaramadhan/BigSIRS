<?php

namespace App\Actions\MasterData\Ward;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Ward;
use App\Support\DeletedMarker;
use App\Support\SimrsFacilityConnection;

final class StoreWardAction
{
    /**
     * Simpan bangsal baru ke tabel SIMRS `ref_bangsal` dengan status aktif dan penanda awal.
     *
     * @param  array{id_lantai: int, kode: ?string, nama: string, deskripsi: ?string}  $columns
     */
    public function handle(array $columns): Ward
    {
        return SimrsFacilityConnection::transaction(function () use ($columns): Ward {
            $now = now()->format('Y-m-d H:i:s');

            $ward = Ward::create([
                ...$columns,
                'status' => ActiveFlag::Active,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            ]);

            return $ward->load('floor.building');
        });
    }
}
