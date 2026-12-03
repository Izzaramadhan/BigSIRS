<?php

use App\Support\BasicDataAndRegionMigrationSafeguard;
use App\Support\BasicDataAndRegionSchemaLengthAudit;
use App\Support\DeletedMarker;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $audit = (new BasicDataAndRegionSchemaLengthAudit)->auditPreMigration();
        if ($audit['overflow_count'] > 0 || $audit['collision_risks'] !== []) {
            Log::warning('Audit panjang kolom Data Dasar & Wilayah menemukan data melebihi batas SIMRS sebelum migrasi.', [
                'overflow_count' => $audit['overflow_count'],
                'collision_risks' => $audit['collision_risks'],
                'overflows' => $audit['overflows'],
            ]);
        }

        $safeguard = new BasicDataAndRegionMigrationSafeguard;
        $safeguard->assertSafeToMigrate();

        $this->createSimrsTables();

        DB::transaction(function () use ($safeguard): void {
            $safeguard->copyAllTablesWithoutIgnoring();
            $safeguard->verifyMigratedRowsAndRelations();
        });

        $this->dropLegacyActivityTypeForeignKey();
        $this->dropLegacyEnglishTables();
    }

    public function down(): void
    {
        $this->recreateLegacyEnglishTables();
        $this->restoreLegacyEnglishRows();

        if (Schema::hasTable('ref_jenis_kegiatan') && Schema::hasColumn('ref_jenis_kegiatan', 'parent_id')) {
            DB::table('ref_jenis_kegiatan')->update(['parent_id' => null]);
        }

        Schema::dropIfExists('ref_kelurahan');
        Schema::dropIfExists('ref_kecamatan');
        Schema::dropIfExists('ref_kabupaten');
        Schema::dropIfExists('ref_provinsi');
        Schema::dropIfExists('ref_jenis_asuransi');
        Schema::dropIfExists('ref_penanganan_lanjutan');
        Schema::dropIfExists('ref_jenis_surat');
        Schema::dropIfExists('ref_jenis_kegiatan');
        Schema::dropIfExists('ref_jenis_diet');
        Schema::dropIfExists('ref_jenis_layanan');
        Schema::dropIfExists('ref_jabatan');
        Schema::dropIfExists('ref_pekerjaan');
        Schema::dropIfExists('ref_pendidikan');
    }

    private function createSimrsTables(): void
    {
        if (! Schema::hasTable('ref_pendidikan')) {
            Schema::create('ref_pendidikan', function (Blueprint $table): void {
                $table->id();
                $table->string('pendidikan', 50);
                $table->string('status', 2)->default('1');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->default(0);
            });
        }

        if (! Schema::hasTable('ref_pekerjaan')) {
            Schema::create('ref_pekerjaan', function (Blueprint $table): void {
                $table->id();
                $table->string('pekerjaan', 50);
                $table->string('status', 2)->default('1');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->default(0);
            });
        }

        if (! Schema::hasTable('ref_jabatan')) {
            Schema::create('ref_jabatan', function (Blueprint $table): void {
                $table->id();
                $table->string('jabatan', 50);
                $table->string('deskripsi', 50)->nullable();
                $table->string('status', 2)->default('1');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->nullable()->index();
                $table->integer('id_user')->default(0);
                $table->string('kode', 20)->nullable()->index();
            });
        }

        if (! Schema::hasTable('ref_jenis_layanan')) {
            Schema::create('ref_jenis_layanan', function (Blueprint $table): void {
                $table->id();
                $table->string('nama', 45)->nullable();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->nullable()->index();
                $table->integer('id_user')->nullable();
                $table->string('status', 2)->nullable()->default('1');
                $table->string('tipe', 10)->nullable();
            });
        }

        if (! Schema::hasTable('ref_jenis_diet')) {
            Schema::create('ref_jenis_diet', function (Blueprint $table): void {
                $table->id();
                $table->string('nama', 50);
                $table->string('deskripsi', 255)->nullable();
                $table->string('status', 2)->default('1');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->nullable()->index();
                $table->integer('id_user')->default(0);
            });
        }

        if (! Schema::hasTable('ref_jenis_kegiatan')) {
            Schema::create('ref_jenis_kegiatan', function (Blueprint $table): void {
                $table->id();
                $table->integer('id_user')->nullable();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->string('nama', 100);
                $table->integer('status')->default(1);
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->nullable()->index();
                $table->string('tipe', 255)->nullable();

                $table->foreign('parent_id')
                    ->references('id')
                    ->on('ref_jenis_kegiatan')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('ref_jenis_surat')) {
            Schema::create('ref_jenis_surat', function (Blueprint $table): void {
                $table->id();
                $table->string('nama', 50);
                $table->string('deskripsi', 255)->nullable();
                $table->string('status', 2)->default('1');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->nullable()->index();
                $table->integer('id_user')->default(0);
                $table->string('resource', 255)->nullable();
            });
        }

        if (! Schema::hasTable('ref_penanganan_lanjutan')) {
            Schema::create('ref_penanganan_lanjutan', function (Blueprint $table): void {
                $table->id();
                $table->string('kode', 10)->nullable()->index();
                $table->string('nama', 250);
                $table->integer('status')->default(1);
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->default(0);
                $table->integer('kode_inacbg')->nullable();
            });
        }

        if (! Schema::hasTable('ref_jenis_asuransi')) {
            Schema::create('ref_jenis_asuransi', function (Blueprint $table): void {
                $table->id();
                $table->string('jenis_asuransi', 50);
                $table->boolean('pemerintah')->default(false);
                $table->integer('status')->default(1)->index();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->default(0);
                $table->string('type', 30)->nullable()->index();
                $table->string('id_inacbg', 10)->default('');
                $table->string('kode', 50)->nullable()->index();
            });
        }

        if (! Schema::hasTable('ref_provinsi')) {
            Schema::create('ref_provinsi', function (Blueprint $table): void {
                $table->id();
                $table->string('nama', 255);
                $table->string('kode_provinsi', 50)->default('');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('status')->default(1);
                $table->integer('id_user')->default(0);
            });
        }

        if (! Schema::hasTable('ref_kabupaten')) {
            Schema::create('ref_kabupaten', function (Blueprint $table): void {
                $table->string('id', 20)->primary();
                $table->string('id_provinsi', 16)->index();
                $table->string('nama', 255);
                $table->string('kode_kabupaten', 50)->default('');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->default(0);
                $table->integer('status')->default(1);
            });
        }

        if (! Schema::hasTable('ref_kecamatan')) {
            Schema::create('ref_kecamatan', function (Blueprint $table): void {
                $table->string('id', 20)->primary();
                $table->string('id_kabupaten', 20)->index();
                $table->string('nama', 255);
                $table->string('kode_kecamatan', 50)->default('');
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->default(0);
                $table->integer('status')->default(1);

                $table->foreign('id_kabupaten')
                    ->references('id')
                    ->on('ref_kabupaten')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('ref_kelurahan')) {
            Schema::create('ref_kelurahan', function (Blueprint $table): void {
                $table->id();
                $table->string('kode_kelurahan', 50)->nullable()->index();
                $table->string('id_kecamatan', 20)->nullable()->index();
                $table->string('nama', 255)->nullable();
                $table->integer('status')->default(1);
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->nullable();
            });
        }
    }

    private function dropLegacyActivityTypeForeignKey(): void
    {
        if (! Schema::hasTable('radiology_groups') || ! Schema::hasColumn('radiology_groups', 'activity_type_id')) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys('radiology_groups');
        foreach ($foreignKeys as $foreignKey) {
            if (($foreignKey['foreign_table'] ?? null) === 'activity_types'
                && in_array('activity_type_id', $foreignKey['columns'] ?? [], true)) {
                Schema::table('radiology_groups', function (Blueprint $table) use ($foreignKey): void {
                    $name = $foreignKey['name'] ?? null;
                    if (is_string($name) && $name !== '') {
                        $table->dropForeign($name);
                    } else {
                        $table->dropForeign(['activity_type_id']);
                    }
                });
                break;
            }
        }
    }

    private function dropLegacyEnglishTables(): void
    {
        if (Schema::hasTable('activity_types') && Schema::hasColumn('activity_types', 'parent_id')) {
            DB::table('activity_types')->update(['parent_id' => null]);
        }

        Schema::dropIfExists('villages');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('regencies');
        Schema::dropIfExists('provinces');
        Schema::dropIfExists('guarantors');
        Schema::dropIfExists('follow_up_handlings');
        Schema::dropIfExists('letter_types');
        Schema::dropIfExists('activity_types');
        Schema::dropIfExists('diet_types');
        Schema::dropIfExists('service_types');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('occupations');
        Schema::dropIfExists('educations');
    }

    private function recreateLegacyEnglishTables(): void
    {
        if (! Schema::hasTable('educations')) {
            Schema::create('educations', function (Blueprint $table): void {
                $table->id();
                $table->string('legacy_id')->nullable()->unique();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('occupations')) {
            Schema::create('occupations', function (Blueprint $table): void {
                $table->id();
                $table->string('legacy_id')->nullable()->unique();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('positions')) {
            Schema::create('positions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->index();
                $table->string('name');
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('service_types')) {
            Schema::create('service_types', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('diet_types')) {
            Schema::create('diet_types', function (Blueprint $table): void {
                $table->id();
                $table->integer('legacy_id')->nullable()->unique();
                $table->string('name')->unique();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('activity_types')) {
            Schema::create('activity_types', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('parent_id')->references('id')->on('activity_types')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('letter_types')) {
            Schema::create('letter_types', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('legacy_resource')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('follow_up_handlings')) {
            Schema::create('follow_up_handlings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('code')->nullable();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('guarantors')) {
            Schema::create('guarantors', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('code', 30)->unique();
                $table->string('name', 150);
                $table->boolean('is_government')->default(false);
                $table->string('inacbg_id', 10)->nullable();
                $table->string('type', 30)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('provinces')) {
            Schema::create('provinces', function (Blueprint $table): void {
                $table->id();
                $table->string('legacy_id')->nullable()->unique();
                $table->string('name');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('regencies')) {
            Schema::create('regencies', function (Blueprint $table): void {
                $table->id();
                $table->string('legacy_id')->nullable()->unique();
                $table->string('code')->nullable()->unique();
                $table->string('name');
                $table->foreignId('province_id')->constrained('provinces')->onDelete('cascade');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('districts')) {
            Schema::create('districts', function (Blueprint $table): void {
                $table->id();
                $table->string('legacy_id')->nullable()->unique();
                $table->string('code')->nullable();
                $table->string('name');
                $table->foreignId('regency_id')->constrained('regencies')->onDelete('cascade');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('villages')) {
            Schema::create('villages', function (Blueprint $table): void {
                $table->id();
                $table->string('legacy_id')->nullable()->unique();
                $table->string('code')->nullable()->unique();
                $table->string('name');
                $table->foreignId('district_id')->constrained('districts')->onDelete('cascade');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    private function restoreLegacyEnglishRows(): void
    {
        if (Schema::hasTable('ref_pendidikan')) {
            foreach (DB::table('ref_pendidikan')->orderBy('id')->get() as $row) {
                DB::table('educations')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => (string) $row->id,
                    'name' => (string) ($row->pendidikan ?? ''),
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_pekerjaan')) {
            foreach (DB::table('ref_pekerjaan')->orderBy('id')->get() as $row) {
                DB::table('occupations')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => (string) $row->id,
                    'name' => (string) ($row->pekerjaan ?? ''),
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_jabatan')) {
            foreach (DB::table('ref_jabatan')->orderBy('id')->get() as $row) {
                DB::table('positions')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'name' => (string) ($row->jabatan ?? ''),
                    'description' => $row->deskripsi,
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_jenis_layanan')) {
            foreach (DB::table('ref_jenis_layanan')->orderBy('id')->get() as $row) {
                DB::table('service_types')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'name' => (string) ($row->nama ?? ''),
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_jenis_diet')) {
            foreach (DB::table('ref_jenis_diet')->orderBy('id')->get() as $row) {
                DB::table('diet_types')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'name' => (string) ($row->nama ?? ''),
                    'description' => $row->deskripsi,
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_jenis_kegiatan')) {
            $activityRows = DB::table('ref_jenis_kegiatan')->orderBy('id')->get()->all();
            foreach ($this->orderParentBeforeChild($activityRows) as $row) {
                DB::table('activity_types')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'parent_id' => $row->parent_id,
                    'name' => (string) ($row->nama ?? ''),
                    'is_active' => (bool) ($row->status ?? true),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_jenis_surat')) {
            foreach (DB::table('ref_jenis_surat')->orderBy('id')->get() as $row) {
                DB::table('letter_types')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'name' => (string) ($row->nama ?? ''),
                    'description' => $row->deskripsi,
                    'legacy_resource' => $row->resource,
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_penanganan_lanjutan')) {
            foreach (DB::table('ref_penanganan_lanjutan')->orderBy('id')->get() as $row) {
                DB::table('follow_up_handlings')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'code' => $row->kode,
                    'name' => (string) ($row->nama ?? ''),
                    'is_active' => (bool) ($row->status ?? true),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_jenis_asuransi')) {
            foreach (DB::table('ref_jenis_asuransi')->orderBy('id')->get() as $row) {
                DB::table('guarantors')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'code' => (string) ($row->kode ?: 'INS-'.$row->id),
                    'name' => (string) ($row->jenis_asuransi ?? ''),
                    'is_government' => (bool) ($row->pemerintah ?? false),
                    'inacbg_id' => $row->id_inacbg !== '' ? $row->id_inacbg : null,
                    'type' => (string) ($row->type ?: 'other'),
                    'is_active' => (bool) ($row->status ?? true),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_provinsi')) {
            foreach (DB::table('ref_provinsi')->orderBy('id')->get() as $row) {
                DB::table('provinces')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => (string) $row->id,
                    'name' => (string) ($row->nama ?? ''),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
        }

        if (Schema::hasTable('ref_kabupaten')) {
            foreach (DB::table('ref_kabupaten')->orderBy('id')->get() as $row) {
                if (! is_numeric($row->id) || ! is_numeric($row->id_provinsi)) {
                    continue;
                }

                DB::table('regencies')->insertOrIgnore([
                    'id' => (int) $row->id,
                    'legacy_id' => (string) $row->id,
                    'code' => $row->kode_kabupaten !== '' ? $row->kode_kabupaten : null,
                    'name' => (string) ($row->nama ?? ''),
                    'province_id' => (int) $row->id_provinsi,
                    'is_active' => (bool) ($row->status ?? true),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_kecamatan')) {
            foreach (DB::table('ref_kecamatan')->orderBy('id')->get() as $row) {
                if (! is_numeric($row->id) || ! is_numeric($row->id_kabupaten)) {
                    continue;
                }

                DB::table('districts')->insertOrIgnore([
                    'id' => (int) $row->id,
                    'legacy_id' => (string) $row->id,
                    'code' => $row->kode_kecamatan !== '' ? $row->kode_kecamatan : null,
                    'name' => (string) ($row->nama ?? ''),
                    'regency_id' => (int) $row->id_kabupaten,
                    'is_active' => (bool) ($row->status ?? true),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_kelurahan')) {
            foreach (DB::table('ref_kelurahan')->orderBy('id')->get() as $row) {
                if (! is_numeric($row->id_kecamatan)) {
                    continue;
                }

                DB::table('villages')->insertOrIgnore([
                    'id' => $row->id,
                    'legacy_id' => (string) $row->id,
                    'code' => $row->kode_kelurahan !== '' ? $row->kode_kelurahan : null,
                    'name' => (string) ($row->nama ?? ''),
                    'district_id' => (int) $row->id_kecamatan,
                    'is_active' => (bool) ($row->status ?? true),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }
    }

    /**
     * @param  array<int, object>  $rows
     * @return array<int, object>
     */
    private function orderParentBeforeChild(array $rows): array
    {
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row->id] = $row;
        }

        $ordered = [];
        $visited = [];

        $visit = static function (int $id) use (&$visit, &$ordered, &$visited, $byId): void {
            if (isset($visited[$id]) || ! isset($byId[$id])) {
                return;
            }

            $visited[$id] = true;
            $parentId = $byId[$id]->parent_id ?? null;
            if ($parentId !== null && isset($byId[(int) $parentId])) {
                $visit((int) $parentId);
            }

            $ordered[] = $byId[$id];
        };

        foreach ($rows as $row) {
            $visit((int) $row->id);
        }

        return $ordered;
    }

    private function toNullableDeletedAt(mixed $deletedAt): ?string
    {
        if (empty($deletedAt) || $deletedAt === DeletedMarker::ACTIVE_DATETIME || $deletedAt === '0000-00-00') {
            return null;
        }

        return (string) $deletedAt;
    }
};
