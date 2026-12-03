<?php

namespace App\Actions\MasterData\Sdm;

use App\Enums\ActiveFlag;
use App\Models\MasterData\MasterPersonIndex;
use App\Models\MasterData\Position;
use App\Support\DeletedMarker;
use App\Support\SimrsSdmConnection;

final class UpsertMasterPersonAction
{
    /**
     * Buat atau perbarui baris `master_person_index` dengan aman tanpa menghapus kolom klinis lain.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function upsert(?MasterPersonIndex $existing, array $attributes, string $jenisPerson = 'karyawan'): MasterPersonIndex
    {
        $now = now()->format('Y-m-d H:i:s');
        if (isset($attributes['agama']) && is_string($attributes['agama']) && strcasecmp(trim($attributes['agama']), 'Buddha') === 0) {
            $attributes['agama'] = 'Budha';
        }
        if (array_key_exists('gol_darah', $attributes) && $attributes['gol_darah'] === 'Unknown') {
            $attributes['gol_darah'] = '-';
        }

        if ($existing !== null) {
            $updateData = [
                ...$attributes,
                'updated_at' => $now,
            ];
            if ($jenisPerson === 'dokter' || $existing->jenis_person === null) {
                $updateData['jenis_person'] = $jenisPerson;
            }

            $existing->fill(SimrsSdmConnection::filterWritableColumns('master_person_index', $updateData));
            $existing->save();

            return $existing;
        }

        return MasterPersonIndex::create(SimrsSdmConnection::filterWritableColumns('master_person_index', [
            'no_hp' => '',
            ...$attributes,
            'jenis_person' => $jenisPerson,
            'status' => $attributes['status'] ?? ActiveFlag::Active->value,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]));
    }

    /**
     * Selesaikan `id_jabatan` dari input ID atau nama profesi secara terpusat.
     */
    public function resolvePositionId(?int $positionId, ?string $profession): ?int
    {
        if ($positionId !== null) {
            return $positionId;
        }

        $trimmed = is_string($profession) ? trim($profession) : '';
        if ($trimmed === '') {
            return null;
        }

        $existingId = Position::query()
            ->whereRaw('LOWER(TRIM(jabatan)) = ?', [mb_strtolower($trimmed)])
            ->value('id');

        if ($existingId !== null) {
            return (int) $existingId;
        }

        $now = now()->format('Y-m-d H:i:s');
        $created = Position::create([
            'jabatan' => mb_substr($trimmed, 0, 50),
            'status' => ActiveFlag::Active->value,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);

        return (int) $created->id;
    }
}
