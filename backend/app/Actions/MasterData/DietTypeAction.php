<?php

namespace App\Actions\MasterData;

use App\Models\DietType;
use App\Support\SimrsBasicDataConnection;

final class DietTypeAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): DietType
    {
        return $this->executor->create(
            DietType::class,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_diet', $cb),
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(DietType $dietType, array $columns): DietType
    {
        return $this->executor->update(
            $dietType,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_diet', $cb),
        );
    }

    public function delete(DietType $dietType): void
    {
        $this->executor->delete(
            $dietType,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_jenis_diet', $cb);
            },
        );
    }
}
