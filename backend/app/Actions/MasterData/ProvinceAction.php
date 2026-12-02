<?php

namespace App\Actions\MasterData;

use App\Models\Province;
use App\Support\SimrsRegionConnection;

final class ProvinceAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): Province
    {
        return $this->executor->create(
            Province::class,
            $columns,
            static fn (callable $cb) => SimrsRegionConnection::transactionFor('ref_provinsi', $cb),
            intStatus: true,
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(Province $province, array $columns): Province
    {
        return $this->executor->update(
            $province,
            $columns,
            static fn (callable $cb) => SimrsRegionConnection::transactionFor('ref_provinsi', $cb),
        );
    }

    public function delete(Province $province): void
    {
        $this->executor->delete(
            $province,
            static function (callable $cb): void {
                SimrsRegionConnection::transactionFor('ref_provinsi', $cb);
            },
            function (Province $locked): void {
                if (
                    $locked->regencies()->lockForUpdate()->exists()
                    || $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'employees', 'column' => 'province_id'],
                        ['table' => 'master_person_index', 'column' => 'id_provinsi', 'legacy' => true],
                        ['table' => 'master_person_index', 'column' => 'id_provinsi'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Provinsi masih digunakan dan tidak dapat dihapus.',
                        409,
                    );
                }
            },
        );
    }
}
