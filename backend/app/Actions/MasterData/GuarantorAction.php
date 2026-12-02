<?php

namespace App\Actions\MasterData;

use App\Enums\GuarantorType;
use App\Models\Guarantor;
use App\Support\SimrsBasicDataConnection;

final class GuarantorAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
        private readonly SimrsReferenceDependencies $dependencies,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): Guarantor
    {
        $defaultType = ! empty($columns['is_government'])
            ? GuarantorType::Bpjs->value
            : GuarantorType::Other->value;

        $payload = [
            ...$columns,
            'type' => $columns['type'] ?? $defaultType,
        ];

        return $this->executor->create(
            Guarantor::class,
            $payload,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_asuransi', $cb),
            intStatus: true,
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(Guarantor $guarantor, array $columns): Guarantor
    {
        return $this->executor->update(
            $guarantor,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_asuransi', $cb),
        );
    }

    public function updateStatus(Guarantor $guarantor, bool $isActive): Guarantor
    {
        return $this->executor->updateStatus(
            $guarantor,
            $isActive,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_asuransi', $cb),
        );
    }

    public function delete(Guarantor $guarantor): void
    {
        $this->executor->delete(
            $guarantor,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_jenis_asuransi', $cb);
            },
            function (Guarantor $locked): void {
                if (
                    $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'outpatient_admissions', 'column' => 'guarantor_id'],
                        ['table' => 'admissions', 'column' => 'guarantor_id'],
                        ['table' => 'patients', 'column' => 'guarantor_id'],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Penjamin tidak dapat dihapus karena sudah digunakan pada data pasien atau admisi.',
                        422,
                    );
                }

                if (
                    $this->dependencies->hasAnyReference($locked->id, [
                        ['table' => 'trx_admisi', 'column' => 'id_jenis_asuransi', 'legacy' => true],
                        ['table' => 'trx_admisi', 'column' => 'id_asuransi', 'legacy' => true],
                        ['table' => 'ref_pasien', 'column' => 'id_jenis_asuransi', 'legacy' => true],
                    ])
                ) {
                    SimrsReferenceAction::denyDelete(
                        'Penjamin tidak dapat dihapus karena sudah digunakan pada data admisi pasien.',
                        422,
                    );
                }
            },
        );
    }
}
