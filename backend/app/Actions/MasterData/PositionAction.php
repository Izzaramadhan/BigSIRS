<?php

namespace App\Actions\MasterData;

use App\Models\MasterData\Position;
use App\Support\SimrsBasicDataConnection;

final class PositionAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): Position
    {
        return $this->executor->create(
            Position::class,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jabatan', $cb),
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(Position $position, array $columns): Position
    {
        return $this->executor->update(
            $position,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jabatan', $cb),
        );
    }

    public function delete(Position $position): void
    {
        $this->executor->delete(
            $position,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_jabatan', $cb);
            },
            function (Position $locked): void {
                if (
                    $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'employees', 'column' => 'position_id'],
                        ['table' => 'ref_pegawai', 'column' => 'id_jabatan', 'legacy' => true],
                        ['table' => 'ref_pegawai', 'column' => 'id_jabatan'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Data jabatan tidak dapat dihapus karena sedang digunakan oleh data pegawai.',
                        422,
                    );
                }
            },
        );
    }
}
