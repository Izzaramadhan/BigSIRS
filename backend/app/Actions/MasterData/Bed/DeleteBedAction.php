<?php

namespace App\Actions\MasterData\Bed;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterData\Bed;
use App\Support\SimrsFacilityConnection;

final class DeleteBedAction
{
    /**
     * Periksa keterpakai bed pada transaksi rawat inap lalu soft delete bed dalam satu transaksi terkunci.
     */
    public function handle(Bed $bed): void
    {
        SimrsFacilityConnection::transaction(function () use ($bed): void {
            $lockedBed = $bed->exists
                ? $bed->newQuery()->whereKey($bed->getKey())->lockForUpdate()->firstOrFail()
                : $bed;

            if ($lockedBed->isUsedInTransactions()) {
                throw new BusinessRuleException(
                    'Bed tidak dapat dihapus karena masih digunakan pada transaksi rawat inap.'
                );
            }

            if ($lockedBed->exists) {
                $lockedBed->delete();
            }
        });
    }
}
