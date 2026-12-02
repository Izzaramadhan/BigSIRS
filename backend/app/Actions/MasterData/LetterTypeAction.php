<?php

namespace App\Actions\MasterData;

use App\Models\LetterType;
use App\Support\SimrsBasicDataConnection;

final class LetterTypeAction
{
    public function __construct(
        private readonly SimrsReferenceAction $executor,
    ) {}

    /**
     * @param  array<string, mixed>  $columns
     */
    public function store(array $columns): LetterType
    {
        return $this->executor->create(
            LetterType::class,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_surat', $cb),
        );
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    public function update(LetterType $letterType, array $columns): LetterType
    {
        return $this->executor->update(
            $letterType,
            $columns,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_surat', $cb),
        );
    }

    public function updateStatus(LetterType $letterType, bool $isActive): LetterType
    {
        return $this->executor->updateStatus(
            $letterType,
            $isActive,
            static fn (callable $cb) => SimrsBasicDataConnection::transactionFor('ref_jenis_surat', $cb),
        );
    }

    public function delete(LetterType $letterType): void
    {
        $this->executor->delete(
            $letterType,
            static function (callable $cb): void {
                SimrsBasicDataConnection::transactionFor('ref_jenis_surat', $cb);
            },
        );
    }
}
