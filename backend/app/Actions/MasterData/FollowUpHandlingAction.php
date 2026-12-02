<?php

namespace App\Actions\MasterData;

use App\Models\MasterData\FollowUpHandling;
use App\Support\SimrsBasicDataConnection;

final class FollowUpHandlingAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): FollowUpHandling
    {
        return $this->executor->create(
            FollowUpHandling::class,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_penanganan_lanjutan', $cb),
            intStatus: true,
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(FollowUpHandling $handling, array $columns): FollowUpHandling
    {
        return $this->executor->update(
            $handling,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_penanganan_lanjutan', $cb),
        );
    }

    public function delete(FollowUpHandling $handling): void
    {
        $this->executor->delete(
            $handling,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_penanganan_lanjutan', $cb);
            },
            function (FollowUpHandling $locked): void {
                if (
                    $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'trx_visit', 'column' => 'id_penanganan_lanjutan', 'connection' => SimrsBasicDataConnection::forTable('ref_penanganan_lanjutan')],
                        ['table' => 'trx_visit', 'column' => 'id_penanganan_lanjutan', 'legacy' => true],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Penanganan lanjutan tidak dapat dihapus karena sudah digunakan pada data pelayanan pasien.',
                        422,
                    );
                }
            },
        );
    }
}
