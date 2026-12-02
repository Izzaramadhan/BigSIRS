<?php

namespace App\Actions\MasterData;

use App\Models\Education;
use App\Support\SimrsBasicDataConnection;

final class EducationAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): Education
    {
        return $this->executor->create(
            Education::class,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_pendidikan', $cb),
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(Education $education, array $columns): Education
    {
        return $this->executor->update(
            $education,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_pendidikan', $cb),
        );
    }

    public function delete(Education $education): void
    {
        $this->executor->delete(
            $education,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_pendidikan', $cb);
            },
            function (Education $locked): void {
                if (
                    $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'employees', 'column' => 'education_id'],
                        ['table' => 'master_person_index', 'column' => 'id_pendidikan', 'legacy' => true],
                        ['table' => 'master_person_index', 'column' => 'id_pendidikan'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Data Pendidikan sedang digunakan oleh data Pegawai dan tidak dapat dihapus.',
                        409,
                    );
                }
            },
        );
    }
}
