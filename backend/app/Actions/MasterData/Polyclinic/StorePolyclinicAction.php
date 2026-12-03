<?php

namespace App\Actions\MasterData\Polyclinic;

use App\Enums\ActiveFlag;
use App\Models\Polyclinic;
use App\Support\DeletedMarker;
use App\Support\SimrsSdmConnection;

final class StorePolyclinicAction
{
    /**
     * Simpan poliklinik baru ke `ref_poliklinik`.
     *
     * @param  array<string, mixed>  $columns
     */
    public function handle(array $columns): Polyclinic
    {
        return SimrsSdmConnection::transactionFor('ref_poliklinik', function () use ($columns): Polyclinic {
            $now = now()->format('Y-m-d H:i:s');

            $polyclinic = Polyclinic::create([
                ...$columns,
                'status' => $columns['status'] ?? ActiveFlag::Active->value,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            ]);

            return $polyclinic->load(Polyclinic::defaultEagerLoads());
        });
    }
}
