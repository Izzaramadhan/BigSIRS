<?php

namespace App\Actions\MasterData\DoctorSchedule;

use App\Models\MasterData\DoctorSchedule;
use App\Support\SimrsSdmConnection;
use Illuminate\Validation\ValidationException;

final class StoreDoctorScheduleAction
{
    /**
     * Simpan jadwal praktik dokter ke `trx_jadwal_dokter` dengan validasi bentrok terkunci.
     *
     * @param  array<string, mixed>  $columns
     */
    public function handle(array $columns): DoctorSchedule
    {
        return SimrsSdmConnection::transactionFor('trx_jadwal_dokter', function () use ($columns): DoctorSchedule {
            self::assertNoOverlap($columns);

            $now = now()->format('Y-m-d H:i:s');
            $schedule = DoctorSchedule::create([
                ...$columns,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $schedule->load(['doctor.person', 'doctor.specialization', 'polyclinic']);
        });
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public static function assertNoOverlap(array $columns, ?int $ignoreId = null): void
    {
        if ((int) ($columns['libur'] ?? 0) === 1) {
            return;
        }

        $query = DoctorSchedule::query()
            ->where('id_dokter', $columns['id_dokter'])
            ->whereDayIndex((int) $columns['index_hari'])
            ->where('libur', 0)
            ->where('jam_mulai', '<', $columns['jam_selesai'])
            ->where('jam_selesai', '>', $columns['jam_mulai'])
            ->lockForUpdate();

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'start_time' => ['Jadwal bertabrakan dengan jadwal yang sudah ada.'],
                'end_time' => ['Jadwal bertabrakan dengan jadwal yang sudah ada.'],
            ]);
        }
    }
}
