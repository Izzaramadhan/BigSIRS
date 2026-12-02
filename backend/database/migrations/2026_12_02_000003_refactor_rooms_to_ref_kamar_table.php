<?php

use App\Support\DeletedMarker;
use App\Support\FacilitySchemaLengthAudit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satukan tabel Master Kamar ke struktur SIMRS `ref_kamar` sebagai skema tunggal.
     */
    public function up(): void
    {
        if (Schema::hasTable('rooms')) {
            (new FacilitySchemaLengthAudit)->auditAndGuardPreMigration(
                $this->getConnection(),
                ['rooms'],
                'Migrasi 000003 memotong nilai kolom `rooms` yang melebihi batas panjang `ref_kamar`.',
                'Migrasi 000003 (`rooms` -> `ref_kamar`)',
                ['rooms', 'room_classes'],
            );
        }

        if (Schema::hasTable('beds')) {
            Schema::table('beds', function (Blueprint $table): void {
                $table->dropForeign(['room_id']);
            });
        }

        if (! Schema::hasTable('ref_kamar')) {
            Schema::create('ref_kamar', function (Blueprint $table): void {
                $table->id();
                $table->string('kode', 10)->nullable();
                $table->bigInteger('id_bangsal')->nullable()->index('id_bangsal');
                $table->integer('id_kelas')->nullable()->index('id_kelas');
                $table->string('nama', 100)->nullable();
                $table->text('deskripsi')->nullable();
                $table->enum('status', ['0', '1'])->default('1');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->nullable()->useCurrentOnUpdate();
                $table->dateTime('deleted_at');
                $table->integer('id_user')->nullable()->index('id_user');
                $table->smallInteger('status_update_aplicares')->nullable()->default(0);
                $table->integer('total_bed')->nullable();
                $table->integer('total_bed_terpakai')->nullable();
                $table->integer('total_bed_kosong')->nullable();
                $table->smallInteger('status_update_sirs')->nullable()->default(0);
            });
        }

        if (Schema::hasTable('rooms')) {
            $rows = DB::table('rooms')->orderBy('id')->get();
            foreach ($rows as $row) {
                $isDeleted = ! empty($row->deleted_at);
                $classId = $row->room_class_id ?? $row->class_id ?? null;

                DB::table('ref_kamar')->insert([
                    'id' => $row->id,
                    'kode' => $row->code !== null ? mb_substr((string) $row->code, 0, 10, 'UTF-8') : null,
                    'id_bangsal' => $row->ward_id,
                    'id_kelas' => $classId,
                    'nama' => $row->name !== null ? mb_substr((string) $row->name, 0, 100, 'UTF-8') : null,
                    'deskripsi' => $row->description,
                    'status' => $isDeleted ? '0' : '1',
                    'created_at' => $row->created_at ?? now()->format('Y-m-d H:i:s'),
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                    'status_update_aplicares' => 0,
                    'total_bed' => null,
                    'total_bed_terpakai' => null,
                    'total_bed_kosong' => null,
                    'status_update_sirs' => 0,
                ]);
            }

            Schema::drop('rooms');
        }

        if (Schema::hasTable('beds')) {
            Schema::table('beds', function (Blueprint $table): void {
                $table->foreign('room_id')
                    ->references('id')
                    ->on('ref_kamar')
                    ->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('beds')) {
            Schema::table('beds', function (Blueprint $table): void {
                $table->dropForeign(['room_id']);
            });
        }

        if (! Schema::hasTable('rooms')) {
            Schema::create('rooms', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ward_id')
                    ->constrained('wards')
                    ->restrictOnDelete();
                $table->unsignedBigInteger('class_id')->nullable();
                $table->unsignedBigInteger('room_class_id')->nullable()->constrained('room_classes')->restrictOnDelete();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('code');
                $table->string('name');
                $table->text('description')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['ward_id', 'name']);
                $table->index('class_id');
            });
        }

        if (Schema::hasTable('ref_kamar')) {
            $rows = DB::table('ref_kamar')->orderBy('id')->get();
            foreach ($rows as $row) {
                $isDeleted = ! empty($row->deleted_at)
                    && $row->deleted_at !== DeletedMarker::ACTIVE_DATETIME
                    && $row->deleted_at !== '0000-00-00';

                DB::table('rooms')->insert([
                    'id' => $row->id,
                    'ward_id' => $row->id_bangsal,
                    'class_id' => $row->id_kelas,
                    'room_class_id' => $row->id_kelas,
                    'legacy_id' => $row->id,
                    'code' => (string) ($row->kode ?? ''),
                    'name' => (string) ($row->nama ?? ''),
                    'description' => $row->deskripsi,
                    'created_at' => $row->created_at ?? now()->format('Y-m-d H:i:s'),
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? $row->deleted_at : null,
                ]);
            }

            Schema::drop('ref_kamar');
        }

        if (Schema::hasTable('beds')) {
            Schema::table('beds', function (Blueprint $table): void {
                $table->foreign('room_id')
                    ->references('id')
                    ->on('rooms')
                    ->restrictOnDelete();
            });
        }
    }
};
