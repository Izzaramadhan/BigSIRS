<?php

namespace App\Actions\MasterData\Doctor;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterData\Doctor;
use App\Support\SimrsSdmConnection;

final class DeleteDoctorAction
{
    public function handle(Doctor $doctor): void
    {
        SimrsSdmConnection::transactionFor('ref_dokter', function () use ($doctor): void {
            $locked = Doctor::query()
                ->whereKey($doctor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->schedules()->exists()) {
                throw new BusinessRuleException(
                    'Data dokter tidak dapat dihapus karena masih memiliki jadwal praktik aktif.',
                    409,
                );
            }

            $locked->delete();
        });
    }
}
