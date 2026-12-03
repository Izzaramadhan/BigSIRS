<?php

namespace App\Actions\MasterData\DoctorSchedule;

use App\Models\MasterData\DoctorSchedule;
use App\Support\SimrsSdmConnection;

final class DeleteDoctorScheduleAction
{
    public function handle(DoctorSchedule $schedule): void
    {
        SimrsSdmConnection::transactionFor('trx_jadwal_dokter', function () use ($schedule): void {
            $locked = DoctorSchedule::query()
                ->whereKey($schedule->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->delete();
        });
    }
}
