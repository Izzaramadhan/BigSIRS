<?php

namespace App\Actions\MasterData;

use App\Models\Regency;
use App\Support\SimrsRegionConnection;

final class RegencyAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): Regency
    {
        return $this->executor->create(
            Regency::class,
            $columns,
            static fn (callable $cb) => SimrsRegionConnection::transactionFor('ref_kabupaten', $cb),
            intStatus: true,
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(Regency $regency, array $columns): Regency
    {
        return $this->executor->update(
            $regency,
            $columns,
            static fn (callable $cb) => SimrsRegionConnection::transactionFor('ref_kabupaten', $cb),
        );
    }

    public function delete(Regency $regency): void
    {
        $this->executor->delete(
            $regency,
            static function (callable $cb): void {
                SimrsRegionConnection::transactionFor('ref_kabupaten', $cb);
            },
            function (Regency $locked): void {
                if (
                    $locked->districts()->lockForUpdate()->exists()
                    || $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'employees', 'column' => 'regency_id'],
                        ['table' => 'master_person_index', 'column' => 'id_kabupaten', 'legacy' => true],
                        ['table' => 'master_person_index', 'column' => 'id_kabupaten'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Kabupaten/Kota tidak dapat dihapus karena masih memiliki data kecamatan atau digunakan pada data pegawai/pasien.',
                        409,
                    );
                }
            },
        );
    }
}
