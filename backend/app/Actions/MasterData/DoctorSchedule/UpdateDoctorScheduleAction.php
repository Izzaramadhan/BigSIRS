<?php

namespace App\Actions\MasterData\DoctorSchedule;

use App\Models\MasterData\DoctorSchedule;
use App\Support\SimrsSdmConnection;

final class UpdateDoctorScheduleAction
{
    /**
     * Perbarui jadwal praktik dokter di `trx_jadwal_dokter` dengan pemeriksaan bentrok.
     *
     * @param  array<string, mixed>  $columns
     */
    public function handle(DoctorSchedule $schedule, array $columns): DoctorSchedule
    {
        return SimrsSdmConnection::transactionFor('trx_jadwal_dokter', function () use ($schedule, $columns): DoctorSchedule {
            $locked = DoctorSchedule::query()
                ->whereKey($schedule->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            StoreDoctorScheduleAction::assertNoOverlap($columns, (int) $locked->getKey());

            $locked->fill([
                ...$columns,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $locked->save();

            return $locked->load(['doctor.person', 'doctor.specialization', 'polyclinic']);
        });
    }
}
