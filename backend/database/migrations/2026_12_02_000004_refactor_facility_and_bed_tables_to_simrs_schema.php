<?php

use App\Support\DeletedMarker;
use App\Support\FacilitySchemaLengthAudit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satukan tabel Gedung, Lantai, Bangsal, Kelas, dan Bed ke skema tunggal SIMRS (`ref_*`).
     */
    public function up(): void
    {
        $this->createSimrsFacilityTables();
        $this->migrateExistingFacilityData();
        $this->dropLegacyEnglishTables();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->recreateEnglishFacilityTables();
        $this->restoreEnglishFacilityData();

        foreach (['ref_bed', 'ref_bangsal', 'ref_lantai', 'ref_gedung', 'ref_kelas'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createSimrsFacilityTables(): void
    {
        if (! Schema::hasTable('ref_gedung')) {
            Schema::create('ref_gedung', function (Blueprint $table): void {
                $table->id();
                $table->string('nama', 100)->nullable();
                $table->text('deskripsi')->nullable();
                $table->enum('status', ['1', '0'])->default('1');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->nullable()->useCurrentOnUpdate();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME);
                $table->integer('id_user')->nullable()->index();
            });
        }

        if (! Schema::hasTable('ref_lantai')) {
            Schema::create('ref_lantai', function (Blueprint $table): void {
                $table->id();
                $table->bigInteger('id_gedung')->nullable()->index();
                $table->string('nama', 100)->nullable();
                $table->text('deskripsi')->nullable();
                $table->enum('status', ['1', '0'])->default('1');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->nullable()->useCurrentOnUpdate();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME);
                $table->integer('id_user')->nullable()->index();
            });
        }

        if (! Schema::hasTable('ref_bangsal')) {
            Schema::create('ref_bangsal', function (Blueprint $table): void {
                $table->id();
                $table->bigInteger('id_lantai')->nullable()->index();
                $table->string('kode', 10)->nullable();
                $table->string('nama', 100)->nullable();
                $table->text('deskripsi')->nullable();
                $table->enum('status', ['0', '1'])->default('1');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->nullable()->useCurrentOnUpdate();
                $table->dateTime('deleted_at');
                $table->integer('id_user')->nullable()->index();
            });
        }

        if (! Schema::hasTable('ref_kelas')) {
            Schema::create('ref_kelas', function (Blueprint $table): void {
                $table->id();
                $table->string('nama', 50)->nullable();
                $table->string('deskripsi', 50)->nullable();
                $table->decimal('harga', 10, 0)->nullable();
                $table->enum('status', ['0', '1'])->default('1');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->nullable()->useCurrentOnUpdate();
                $table->dateTime('deleted_at');
                $table->integer('id_user')->nullable()->index();
                $table->string('kode_aplicares', 5)->nullable();
                $table->string('kode', 10)->nullable();
                $table->string('kode_sirs', 100)->nullable();
            });
        }

        if (! Schema::hasTable('ref_bed')) {
            Schema::create('ref_bed', function (Blueprint $table): void {
                $table->id();
                $table->integer('id_kamar')->nullable()->index();
                $table->string('nama', 100)->nullable();
                $table->text('deskripsi')->nullable();
                $table->enum('tersedia', ['kosong', 'terpakai'])->nullable()->default('kosong');
                $table->enum('status', ['0', '1'])->default('1');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->nullable()->useCurrentOnUpdate();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME);
                $table->integer('id_user')->nullable()->index();
            });
        }
    }

    private function migrateExistingFacilityData(): void
    {
        $audit = (new FacilitySchemaLengthAudit)->auditPreMigration(
            null,
            ['buildings', 'floors', 'wards', 'room_classes', 'beds'],
        );
        if ($audit['overflow_count'] > 0) {
            Log::warning(
                'Migrasi 000004 memotong nilai kolom fasilitas yang melebihi batas panjang SIMRS.',
                $audit
            );
        }

        $now = now()->format('Y-m-d H:i:s');

        if (Schema::hasTable('buildings')) {
            foreach (DB::table('buildings')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                DB::table('ref_gedung')->insertOrIgnore([
                    'id' => $row->id,
                    'nama' => $this->clip($row->name, 100),
                    'deskripsi' => $row->description,
                    'status' => $isDeleted ? '0' : '1',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                ]);
            }
        }

        if (Schema::hasTable('floors')) {
            foreach (DB::table('floors')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                DB::table('ref_lantai')->insertOrIgnore([
                    'id' => $row->id,
                    'id_gedung' => $row->building_id,
                    'nama' => $this->clip($row->name, 100),
                    'deskripsi' => $row->description,
                    'status' => $isDeleted ? '0' : '1',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                ]);
            }
        }

        if (Schema::hasTable('wards')) {
            foreach (DB::table('wards')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                DB::table('ref_bangsal')->insertOrIgnore([
                    'id' => $row->id,
                    'id_lantai' => $row->floor_id,
                    'kode' => null,
                    'nama' => $this->clip($row->name, 100),
                    'deskripsi' => $row->description,
                    'status' => $isDeleted ? '0' : '1',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                ]);
            }
        }

        if (Schema::hasTable('room_classes')) {
            foreach (DB::table('room_classes')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                DB::table('ref_kelas')->insertOrIgnore([
                    'id' => $row->id,
                    'nama' => $this->clip($row->name, 50),
                    'deskripsi' => $this->clip($row->description, 50),
                    'harga' => $row->price !== null ? (int) round((float) $row->price) : 0,
                    'status' => $isDeleted ? '0' : '1',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                    'kode_aplicares' => $this->clip($row->aplicare_code ?? null, 5),
                    'kode' => $this->clip($row->code ?? null, 10),
                    'kode_sirs' => $this->clip($row->sirs_code ?? null, 100),
                ]);
            }
        }

        if (Schema::hasTable('beds')) {
            foreach (DB::table('beds')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                DB::table('ref_bed')->insertOrIgnore([
                    'id' => $row->id,
                    'id_kamar' => $row->room_id,
                    'nama' => $this->clip($row->name, 100),
                    'deskripsi' => $row->description,
                    'tersedia' => 'kosong',
                    'status' => $isDeleted ? '0' : '1',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                ]);
            }
        }
    }

    private function dropLegacyEnglishTables(): void
    {
        foreach (['beds', 'wards', 'floors', 'room_classes', 'buildings'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function recreateEnglishFacilityTables(): void
    {
        if (! Schema::hasTable('buildings')) {
            Schema::create('buildings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('floors')) {
            Schema::create('floors', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('building_id')->constrained('buildings')->restrictOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('wards')) {
            Schema::create('wards', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('floor_id')->constrained('floors')->restrictOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('room_classes')) {
            Schema::create('room_classes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('code')->unique();
                $table->string('name');
                $table->decimal('price', 15, 2)->default(0);
                $table->text('description')->nullable();
                $table->string('aplicare_code', 50)->nullable();
                $table->string('sirs_code', 50)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('beds')) {
            Schema::create('beds', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('room_id')->constrained('ref_kamar')->restrictOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    private function restoreEnglishFacilityData(): void
    {
        if (Schema::hasTable('ref_gedung')) {
            foreach (DB::table('ref_gedung')->orderBy('id')->get() as $row) {
                DB::table('buildings')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'name' => (string) ($row->nama ?? ''),
                    'description' => $row->deskripsi,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_lantai')) {
            foreach (DB::table('ref_lantai')->orderBy('id')->get() as $row) {
                DB::table('floors')->insertOrIgnore([
                    'id' => $row->id,
                    'building_id' => $row->id_gedung,
                    'name' => (string) ($row->nama ?? ''),
                    'description' => $row->deskripsi,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_bangsal')) {
            foreach (DB::table('ref_bangsal')->orderBy('id')->get() as $row) {
                DB::table('wards')->insertOrIgnore([
                    'id' => $row->id,
                    'floor_id' => $row->id_lantai,
                    'name' => (string) ($row->nama ?? ''),
                    'description' => $row->deskripsi,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_kelas')) {
            foreach (DB::table('ref_kelas')->orderBy('id')->get() as $row) {
                DB::table('room_classes')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'code' => (string) ($row->kode ?? 'KLS-'.$row->id),
                    'name' => (string) ($row->nama ?? ''),
                    'price' => $row->harga ?? 0,
                    'description' => $row->deskripsi,
                    'aplicare_code' => $row->kode_aplicares,
                    'sirs_code' => $row->kode_sirs,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_bed')) {
            foreach (DB::table('ref_bed')->orderBy('id')->get() as $row) {
                DB::table('beds')->insertOrIgnore([
                    'id' => $row->id,
                    'room_id' => $row->id_kamar,
                    'name' => (string) ($row->nama ?? ''),
                    'description' => $row->deskripsi,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }
    }

    private function clip(mixed $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_substr((string) $value, 0, $maxLength);
    }

    private function toNullableDeletedAt(mixed $deletedAt): ?string
    {
        if (empty($deletedAt) || $deletedAt === DeletedMarker::ACTIVE_DATETIME || $deletedAt === '0000-00-00') {
            return null;
        }

        return (string) $deletedAt;
    }
};
