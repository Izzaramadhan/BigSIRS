<?php

namespace App\Actions\MasterData;

use App\Models\Village;
use App\Support\SimrsRegionConnection;

final class VillageAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): Village
    {
        return $this->executor->create(
            Village::class,
            $columns,
            static fn (callable $cb) => SimrsRegionConnection::transactionFor('ref_kelurahan', $cb),
            intStatus: true,
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(Village $village, array $columns): Village
    {
        return $this->executor->update(
            $village,
            $columns,
            static fn (callable $cb) => SimrsRegionConnection::transactionFor('ref_kelurahan', $cb),
        );
    }

    public function delete(Village $village): void
    {
        $this->executor->delete(
            $village,
            static function (callable $cb): void {
                SimrsRegionConnection::transactionFor('ref_kelurahan', $cb);
            },
            function (Village $locked): void {
                if (
                    $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'employees', 'column' => 'village_id'],
                        ['table' => 'master_person_index', 'column' => 'id_kelurahan', 'legacy' => true],
                        ['table' => 'master_person_index', 'column' => 'id_kelurahan'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Kelurahan/Desa tidak dapat dihapus karena masih digunakan pada data pegawai atau pasien.',
                        409,
                    );
                }
            },
        );
    }
}
