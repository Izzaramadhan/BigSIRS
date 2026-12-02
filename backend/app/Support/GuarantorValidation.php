<?php

namespace App\Support;

use App\Enums\GuarantorType;
use App\Models\Guarantor;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Validator;

class GuarantorValidation
{
    /**
     * Validasi ID penjamin terhadap tabel `ref_jenis_asuransi` (koneksi aplikasi atau legacy).
     * Mengizinkan ID historis yang tidak diubah pada operasi pembaruan data.
     */
    public static function validateGuarantorId(Validator $validator, mixed $guarantorId, ?int $currentGuarantorId = null): void
    {
        if ($guarantorId === null || $guarantorId === '') {
            return;
        }

        $targetId = (int) $guarantorId;
        $isHistoricalUnchanged = $currentGuarantorId !== null && $targetId === $currentGuarantorId;
        $connection = SimrsBasicDataConnection::forTable('ref_jenis_asuransi');

        if (! Schema::connection($connection)->hasTable('ref_jenis_asuransi')) {
            return;
        }

        $guarantor = Guarantor::withTrashed()->find($targetId);

        if (! $guarantor) {
            $validator->errors()->add('guarantor_id', 'Pilihan jenis jaminan tidak valid atau sudah nonaktif.');

            return;
        }

        if ($isHistoricalUnchanged) {
            return;
        }

        if ($guarantor->trashed() || ! $guarantor->is_active) {
            $validator->errors()->add('guarantor_id', 'Pilihan jenis jaminan tidak valid atau sudah nonaktif.');
        }
    }

    /**
     * Tentukan apakah ID penjamin bertipe bayar mandiri (SelfPay / UMUM).
     */
    public static function isSelfPay(int $guarantorId): bool
    {
        $connection = SimrsBasicDataConnection::forTable('ref_jenis_asuransi');
        if (Schema::connection($connection)->hasTable('ref_jenis_asuransi')) {
            $guarantor = Guarantor::withTrashed()->find($guarantorId);
            if ($guarantor) {
                return $guarantor->type === GuarantorType::SelfPay;
            }
        }

        return $guarantorId === 2;
    }

    /**
     * Dapatkan ID penjamin UMUM/SelfPay default dari Master Data bila tersedia.
     */
    public static function resolveDefaultSelfPayId(): int
    {
        $connection = SimrsBasicDataConnection::forTable('ref_jenis_asuransi');
        if (Schema::connection($connection)->hasTable('ref_jenis_asuransi')) {
            $id = Guarantor::query()
                ->activeStatus()
                ->where(function ($q): void {
                    $q->whereIn('type', Guarantor::typeFilterValues(GuarantorType::SelfPay))
                        ->orWhereRaw("UPPER(jenis_asuransi) LIKE '%UMUM%'");
                })
                ->orderBy('id')
                ->value('id');

            if ($id) {
                return (int) $id;
            }
        }

        return 2;
    }
}
