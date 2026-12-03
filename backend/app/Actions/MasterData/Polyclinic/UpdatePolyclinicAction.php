<?php

namespace App\Actions\MasterData\Polyclinic;

use App\Models\Polyclinic;
use App\Support\SimrsSdmConnection;

final class UpdatePolyclinicAction
{
    /**
     * Perbarui data poliklinik pada `ref_poliklinik`.
     *
     * @param  array<string, mixed>  $columns
     */
    public function handle(Polyclinic $polyclinic, array $columns): Polyclinic
    {
        return SimrsSdmConnection::transactionFor('ref_poliklinik', function () use ($polyclinic, $columns): Polyclinic {
            $locked = Polyclinic::query()
                ->whereKey($polyclinic->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $locked->save();

            return $locked->load(Polyclinic::defaultEagerLoads());
        });
    }
}
