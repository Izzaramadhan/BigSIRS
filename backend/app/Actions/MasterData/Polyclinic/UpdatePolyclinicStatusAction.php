<?php

namespace App\Actions\MasterData\Polyclinic;

use App\Enums\ActiveFlag;
use App\Models\Polyclinic;
use App\Support\SimrsSdmConnection;

final class UpdatePolyclinicStatusAction
{
    public function handle(Polyclinic $polyclinic, bool $isActive): Polyclinic
    {
        return SimrsSdmConnection::transactionFor('ref_poliklinik', function () use ($polyclinic, $isActive): Polyclinic {
            $locked = Polyclinic::query()
                ->whereKey($polyclinic->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->fill([
                'status' => ActiveFlag::fromBool($isActive)->value,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $locked->save();

            return $locked->load(Polyclinic::defaultEagerLoads());
        });
    }
}
