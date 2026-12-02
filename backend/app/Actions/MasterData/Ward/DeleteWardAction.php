<?php

namespace App\Actions\MasterData\Ward;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterData\Ward;
use App\Support\SimrsFacilityConnection;

final class DeleteWardAction
{
    /**
     * Periksa dependensi kamar aktif lalu soft delete bangsal dalam satu transaksi terkunci.
     */
    public function handle(Ward $ward): void
    {
        SimrsFacilityConnection::transaction(function () use ($ward): void {
            $lockedWard = Ward::query()
                ->whereKey($ward->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedWard->rooms()->lockForUpdate()->exists()) {
                throw new BusinessRuleException(
                    'Bangsal tidak dapat dihapus karena masih digunakan oleh data kamar.'
                );
            }

            $lockedWard->delete();
        });
    }
}
