<?php

namespace App\Actions\MasterData\Polyclinic;

use App\Exceptions\BusinessRuleException;
use App\Models\Polyclinic;
use App\Support\DeletedMarker;
use App\Support\SimrsSdmConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DeletePolyclinicAction
{
    public function handle(Polyclinic $polyclinic): void
    {
        SimrsSdmConnection::transactionFor('ref_poliklinik', function () use ($polyclinic): void {
            $locked = Polyclinic::query()
                ->whereKey($polyclinic->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $parentKeys = array_values(array_filter([
                (string) $locked->getKey(),
                $locked->kode !== null && $locked->kode !== '' ? (string) $locked->kode : null,
            ]));

            if (Polyclinic::query()->whereIn('parent_id', $parentKeys)->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'Tidak dapat menghapus poliklinik karena memiliki sub-poliklinik aktif.',
                    409,
                );
            }

            if ($this->hasTransactionalDependencies($locked)) {
                throw new BusinessRuleException(
                    'Poliklinik tidak dapat dihapus karena sudah memiliki riwayat kunjungan, jadwal dokter, atau tarif terkait. Gunakan fitur nonaktifkan status jika poliklinik tidak lagi digunakan.',
                    409,
                );
            }

            $locked->delete();
        });
    }

    private function hasTransactionalDependencies(Polyclinic $locked): bool
    {
        $id = $locked->getKey();
        $isLegacy = SimrsSdmConnection::isUsingLegacyFor('ref_poliklinik');
        $conn = $isLegacy ? DB::connection('legacy') : DB::connection();

        if ($conn->getSchemaBuilder()->hasTable('trx_jadwal_dokter')) {
            $scheduleQuery = $conn->table('trx_jadwal_dokter')->where('id_poliklinik', $id);
            if ($conn->getSchemaBuilder()->hasColumn('trx_jadwal_dokter', 'status')) {
                $scheduleQuery->where('status', '1');
            }
            if ($scheduleQuery->exists()) {
                return true;
            }
        }

        if (! $isLegacy && Schema::hasTable('medical_procedure_polyclinic')) {
            if (DB::table('medical_procedure_polyclinic')->where('polyclinic_id', $id)->exists()) {
                return true;
            }
        }

        if ($isLegacy) {
            foreach ([
                'trx_visit' => 'id_poliklinik',
                'map_tarif_tindakan_poliklinik' => 'id_poliklinik',
                'trx_antrian' => 'id_poliklinik',
                'trx_pendaftaran_online' => 'id_poliklinik',
                'trx_admisi' => 'id_poliklinik_kontrol',
            ] as $table => $column) {
                if (! Schema::connection('legacy')->hasTable($table)) {
                    continue;
                }

                $q = DB::connection('legacy')->table($table)->where($column, $id);
                if (Schema::connection('legacy')->hasColumn($table, 'deleted_at')) {
                    DeletedMarker::applyNotDeletedConstraint($q, $table);
                }
                if ($q->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
