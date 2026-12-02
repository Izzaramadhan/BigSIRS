<?php

namespace App\Actions\MasterData;

use App\Models\ServiceType;
use App\Support\SimrsBasicDataConnection;

final class ServiceTypeAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): ServiceType
    {
        return $this->executor->create(
            ServiceType::class,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_layanan', $cb),
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(ServiceType $serviceType, array $columns): ServiceType
    {
        return $this->executor->update(
            $serviceType,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_layanan', $cb),
        );
    }

    public function delete(ServiceType $serviceType): void
    {
        $this->executor->delete(
            $serviceType,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_jenis_layanan', $cb);
            },
            function (ServiceType $locked): void {
                if (
                    $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'trx_visit', 'column' => 'id_jenis_layanan', 'legacy' => true],
                        ['table' => 'trx_visit', 'column' => 'id_jenis_layanan'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Jenis layanan tidak dapat dihapus karena sudah digunakan pada data kunjungan.',
                        422,
                    );
                }
            },
        );
    }
}
