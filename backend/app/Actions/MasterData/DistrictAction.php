<?php

namespace App\Actions\MasterData;

use App\Models\District;
use App\Support\SimrsRegionConnection;

final class DistrictAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): District
    {
        return $this->executor->create(
            District::class,
            $columns,
            static fn (callable $cb) => SimrsRegionConnection::transactionFor('ref_kecamatan', $cb),
            intStatus: true,
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(District $district, array $columns): District
    {
        return $this->executor->update(
            $district,
            $columns,
            static fn (callable $cb) => SimrsRegionConnection::transactionFor('ref_kecamatan', $cb),
        );
    }

    public function delete(District $district): void
    {
        $this->executor->delete(
            $district,
            static function (callable $cb): void {
                SimrsRegionConnection::transactionFor('ref_kecamatan', $cb);
            },
            function (District $locked): void {
                if (
                    $locked->villages()->lockForUpdate()->exists()
                    || $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'employees', 'column' => 'district_id'],
                        ['table' => 'master_person_index', 'column' => 'id_kecamatan', 'legacy' => true],
                        ['table' => 'master_person_index', 'column' => 'id_kecamatan'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Kecamatan tidak dapat dihapus karena masih memiliki data kelurahan/desa atau digunakan pada data pegawai/pasien.',
                        409,
                    );
                }
            },
        );
    }
}
