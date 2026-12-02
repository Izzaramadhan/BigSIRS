<?php

namespace App\Actions\MasterData;

use App\Models\Occupation;
use App\Support\SimrsBasicDataConnection;

final class OccupationAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): Occupation
    {
        return $this->executor->create(
            Occupation::class,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_pekerjaan', $cb),
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(Occupation $occupation, array $columns): Occupation
    {
        return $this->executor->update(
            $occupation,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_pekerjaan', $cb),
        );
    }

    public function delete(Occupation $occupation): void
    {
        $this->executor->delete(
            $occupation,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_pekerjaan', $cb);
            },
            function (Occupation $locked): void {
                if (
                    $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'employees', 'column' => 'occupation_id'],
                        ['table' => 'master_person_index', 'column' => 'id_pekerjaan', 'legacy' => true],
                        ['table' => 'master_person_index', 'column' => 'id_pekerjaan'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Pekerjaan tidak dapat dihapus karena masih digunakan oleh data pegawai atau pasien.',
                        409,
                    );
                }
            },
        );
    }
}
