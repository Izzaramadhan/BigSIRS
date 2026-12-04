<?php

use App\Enums\ServiceType;
use App\Support\DeletedMarker;
use App\Support\SdmAndPolyclinicMigrationSafeguard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Satukan tabel Poliklinik, Pegawai/Person, Spesialisasi, Dokter, dan Jadwal Dokter
     * ke skema kanonik SIMRS (`ref_poliklinik`, `master_person_index`, `ref_pegawai`,
     * `ref_spesialisasi`, `ref_dokter`, `trx_jadwal_dokter`) tanpa kehilangan data.
     */
    public function up(): void
    {
        $safeguard = new SdmAndPolyclinicMigrationSafeguard;
        $safeguard->assertPreCopySafe();

        $this->createSimrsTables();
        $this->migrateExistingData();

        $safeguard->assertPostCopyIntegrity();

        $this->rebindExternalForeignKeysToSimrs();
        $this->dropLegacyEnglishTables();
    }

    public function down(): void
    {
        $this->recreateLegacyEnglishTables();
        $this->restoreLegacyEnglishData();
        $this->rebindExternalForeignKeysToEnglish();

        foreach ([
            'trx_jadwal_dokter',
            'ref_dokter',
            'ref_spesialisasi',
            'ref_pegawai',
            'master_person_index',
            'ref_poliklinik',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createSimrsTables(): void
    {
        if (! Schema::hasTable('ref_poliklinik')) {
            Schema::create('ref_poliklinik', function (Blueprint $table): void {
                $table->id();
                $table->string('kode', 50)->nullable()->index();
                $table->string('parent_id', 50)->nullable()->index();
                $table->unsignedBigInteger('id_gudang')->nullable()->index();
                $table->string('nama', 100);
                $table->enum('jenis', ServiceType::values())->default(ServiceType::RawatJalan->value);
                $table->text('deskripsi')->nullable();
                $table->enum('tampil', ['0', '1'])->default('1');
                $table->enum('status_gudang', ['0', '1'])->default('0');
                $table->enum('status', ['0', '1'])->default('1')->index();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable()->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->nullable()->index();
                $table->string('kode_bpjs', 255)->nullable()->index();
                $table->string('fhir_resource_id', 255)->nullable();
                $table->integer('kuota')->nullable()->default(0);
                $table->integer('kuota_jkn')->nullable()->default(0);
                $table->string('ihs_id_location', 255)->nullable();
                $table->string('ihs_id_organization', 255)->nullable();
                $table->enum('tampil_online', ['1', '0'])->nullable()->default('1');
                $table->integer('tampil_antrian')->nullable()->default(0);
                $table->string('kode_antrian', 10)->nullable();
                $table->string('fhir_id_location', 255)->nullable();
                $table->string('suara_antrian', 255)->nullable();
            });
        }

        if (! Schema::hasTable('master_person_index')) {
            Schema::create('master_person_index', function (Blueprint $table): void {
                $table->id();
                $table->string('no_ktp', 32)->nullable()->index();
                $table->string('nama', 150)->nullable()->index();
                $table->string('nama_ibu', 100)->nullable();
                $table->string('nama_pasangan', 100)->nullable();
                $table->enum('gender', ['L', 'P'])->nullable();
                $table->date('tgl_lahir')->nullable();
                $table->string('tempat_lahir', 100)->nullable();
                $table->text('alamat')->nullable();
                $table->string('id_provinsi', 20)->nullable()->index();
                $table->string('id_kabupaten', 20)->nullable()->index();
                $table->string('id_kecamatan', 20)->nullable()->index();
                $table->string('id_kelurahan', 20)->nullable()->index();
                $table->string('no_hp', 50)->default('');
                $table->string('email', 100)->nullable();
                $table->string('agama', 50)->nullable();
                $table->string('kebangsaan', 50)->nullable();
                $table->string('gol_darah', 20)->nullable();
                $table->string('status_perkawinan', 50)->nullable();
                $table->unsignedBigInteger('id_pendidikan')->nullable()->index();
                $table->unsignedBigInteger('id_pekerjaan')->nullable()->index();
                $table->string('jenis_person', 30)->nullable()->default('karyawan')->index();
                $table->enum('status', ['0', '1'])->default('1')->index();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable()->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->nullable()->index();
                $table->string('kode_pos', 50)->nullable();
                $table->string('foto', 255)->nullable();
                $table->string('photo_path', 255)->nullable();
                $table->text('alergi_obat')->nullable();
                $table->text('alergi_obat_reaksi')->nullable();
                $table->text('alergi_makanan')->nullable();
                $table->text('alergi_makanan_reaksi')->nullable();
                $table->text('alergi_minuman')->nullable();
                $table->text('alergi_minuman_reaksi')->nullable();
                $table->text('alergi_lainnya')->nullable();
                $table->text('alergi_lainnya_reaksi')->nullable();
                $table->string('ihs_id', 255)->nullable();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('nama_keluarga_dekat', 255)->nullable();
                $table->string('hubungan_keluarga_dekat', 255)->nullable();
                $table->string('nohp_keluarga_dekat', 50)->nullable();
                $table->text('alamat_keluarga_dekat')->nullable();
                $table->string('fhir_id', 255)->nullable();
                $table->string('hak_kelas', 100)->nullable();
            });
        }

        if (! Schema::hasTable('ref_pegawai')) {
            Schema::create('ref_pegawai', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('id_mpi')->nullable()->index();
                $table->string('nip', 50)->nullable()->index();
                $table->unsignedBigInteger('id_jabatan')->nullable()->index();
                $table->enum('status', ['0', '1'])->default('1')->index();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();
                $table->integer('id_user')->nullable()->index();
                $table->text('ttd')->nullable();
                $table->string('id_bangsal', 100)->nullable();

                $table->foreign('id_mpi')
                    ->references('id')
                    ->on('master_person_index')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('ref_spesialisasi')) {
            Schema::create('ref_spesialisasi', function (Blueprint $table): void {
                $table->id();
                $table->string('kode', 50)->nullable()->index();
                $table->string('parent_id', 50)->nullable();
                $table->string('nama_spesialisasi', 100);
                $table->string('title', 50)->nullable();
                $table->enum('status', ['0', '1'])->default('1')->index();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable()->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->nullable()->index();
                $table->string('kode_bpjs', 20)->nullable();
                $table->string('kode_poli_bpjs', 20)->nullable();
            });
        }

        if (! Schema::hasTable('ref_dokter')) {
            Schema::create('ref_dokter', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('id_mpi')->nullable()->index();
                $table->unsignedBigInteger('id_spesialisasi')->nullable()->index();
                $table->string('no_str', 50)->nullable()->index();
                $table->string('sip', 255)->nullable();
                $table->date('masa_berlaku')->nullable();
                $table->enum('status', ['0', '1'])->default('1')->index();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable()->default(DeletedMarker::ACTIVE_DATETIME)->index();
                $table->integer('id_user')->nullable()->index();
                $table->string('kode_dpjp', 255)->nullable();
                $table->text('ttd')->nullable();
                $table->string('ihs_id', 255)->nullable();
                $table->string('fhir_id', 255)->nullable();
                $table->string('kode_antrian', 20)->nullable();

                $table->foreign('id_mpi')
                    ->references('id')
                    ->on('master_person_index')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();

                $table->foreign('id_spesialisasi')
                    ->references('id')
                    ->on('ref_spesialisasi')
                    ->cascadeOnUpdate()
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasTable('trx_jadwal_dokter')) {
            Schema::create('trx_jadwal_dokter', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('id_dokter')->nullable()->index();
                $table->string('hari_praktik', 20);
                $table->time('jam_mulai')->nullable();
                $table->time('jam_selesai')->nullable();
                $table->unsignedBigInteger('id_poliklinik')->nullable()->index();
                $table->enum('status', ['0', '1'])->default('1')->index();
                $table->dateTime('created_at')->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('deleted_at')->nullable();
                $table->integer('id_user')->nullable()->index();
                $table->smallInteger('index_hari')->nullable()->index();
                $table->integer('kuota_online')->nullable()->default(0);
                $table->tinyInteger('libur')->nullable()->default(0);
                $table->integer('order_by_antrean')->nullable();
                $table->date('tanggal_mulai_libur')->nullable();
                $table->date('tanggal_selesai_libur')->nullable();

                $table->foreign('id_dokter')
                    ->references('id')
                    ->on('ref_dokter')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();

                $table->foreign('id_poliklinik')
                    ->references('id')
                    ->on('ref_poliklinik')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();
            });
        }
    }

    private function migrateExistingData(): void
    {
        $now = now()->format('Y-m-d H:i:s');

        if (Schema::hasTable('polyclinics')) {
            $rows = DB::table('polyclinics')->orderBy('id')->get();
            foreach ($rows as $row) {
                $isDeleted = ! empty($row->deleted_at);
                $isActive = ! $isDeleted && ((bool) ($row->is_active ?? true));
                $resolvedWarehouseId = $row->warehouse_id ?? ($row->legacy_default_warehouse_id ?? null);

                DB::table('ref_poliklinik')->insert([
                    'id' => $row->id,
                    'kode' => $row->code,
                    'parent_id' => $row->parent_id !== null ? (string) $row->parent_id : null,
                    'id_gudang' => $resolvedWarehouseId,
                    'nama' => (string) $row->name,
                    'jenis' => (string) ($row->service_type ?? ServiceType::RawatJalan->value),
                    'deskripsi' => $row->description,
                    'tampil' => ((bool) ($row->is_visible ?? true)) ? '1' : '0',
                    'status_gudang' => $resolvedWarehouseId !== null ? '1' : '0',
                    'status' => $isActive ? '1' : '0',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                    'kode_bpjs' => $row->bpjs_code ?? null,
                    'fhir_resource_id' => $row->satusehat_code ?? null,
                    'kuota' => (int) ($row->quota ?? 0),
                    'kuota_jkn' => (int) ($row->jkn_quota ?? 0),
                    'ihs_id_location' => $row->ihs_id_location ?? null,
                    'ihs_id_organization' => null,
                    'tampil_online' => ((bool) ($row->is_online_visible ?? true)) ? '1' : '0',
                    'tampil_antrian' => ((bool) ($row->is_visible ?? true)) ? 1 : 0,
                    'kode_antrian' => $row->kode_antrian ?? null,
                    'fhir_id_location' => $row->fhir_id_location ?? null,
                    'suara_antrian' => $row->suara_antrian ?? null,
                ]);
            }
        }

        if (Schema::hasTable('specializations')) {
            foreach (DB::table('specializations')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                $isActive = ! $isDeleted && ((bool) ($row->is_active ?? true));

                DB::table('ref_spesialisasi')->insert([
                    'id' => $row->id,
                    'kode' => $row->code ?? null,
                    'parent_id' => null,
                    'nama_spesialisasi' => (string) $row->name,
                    'title' => null,
                    'status' => $isActive ? '1' : '0',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                ]);
            }
        }

        /** @var array<int, int> $employeeMpiMap */
        $employeeMpiMap = [];
        if (Schema::hasTable('employees')) {
            foreach (DB::table('employees')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                $isActive = ! $isDeleted && ((bool) ($row->is_active ?? true));
                $bloodType = $row->blood_type ?? null;
                if ($bloodType === 'Unknown') {
                    $bloodType = '-';
                }

                $mpiId = (int) DB::table('master_person_index')->insertGetId([
                    'no_ktp' => $row->national_id ?? null,
                    'nama' => (string) $row->name,
                    'gender' => $row->gender ?? null,
                    'tgl_lahir' => $row->birth_date ?? null,
                    'tempat_lahir' => $row->birth_place ?? null,
                    'alamat' => $row->address ?? null,
                    'id_provinsi' => $row->province_id ?? null,
                    'id_kabupaten' => $row->regency_id ?? ($row->city_id ?? null),
                    'id_kecamatan' => $row->district_id ?? null,
                    'id_kelurahan' => $row->village_id ?? null,
                    'no_hp' => (string) ($row->phone ?? ''),
                    'agama' => $row->religion ?? null,
                    'kebangsaan' => $row->nationality ?? null,
                    'gol_darah' => $bloodType,
                    'status_perkawinan' => $row->marital_status ?? null,
                    'id_pendidikan' => $row->education_id ?? null,
                    'id_pekerjaan' => $row->occupation_id ?? null,
                    'jenis_person' => 'karyawan',
                    'status' => $isActive ? '1' : '0',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'kode_pos' => $row->postal_code ?? null,
                    'alergi_lainnya' => $row->allergies ?? null,
                    'ihs_id' => $row->ihs_number ?? null,
                ]);

                $employeeMpiMap[(int) $row->id] = $mpiId;

                $positionId = $row->position_id ?? null;
                if ($positionId === null && ! empty($row->profession) && Schema::hasTable('ref_jabatan')) {
                    $existingPosId = DB::table('ref_jabatan')
                        ->whereRaw('LOWER(TRIM(jabatan)) = ?', [mb_strtolower(trim((string) $row->profession))])
                        ->value('id');
                    $positionId = $existingPosId !== null
                        ? (int) $existingPosId
                        : (int) DB::table('ref_jabatan')->insertGetId([
                            'jabatan' => mb_substr(trim((string) $row->profession), 0, 50),
                            'status' => '1',
                            'created_at' => $now,
                            'updated_at' => $now,
                            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                            'id_user' => 0,
                        ]);
                }

                DB::table('ref_pegawai')->insert([
                    'id' => $row->id,
                    'id_mpi' => $mpiId,
                    'nip' => $row->code ?? null,
                    'id_jabatan' => $positionId,
                    'status' => $isActive ? '1' : '0',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : null,
                    'id_user' => null,
                    'ttd' => $row->signature_path ?? null,
                ]);
            }
        }

        if (Schema::hasTable('doctors')) {
            foreach (DB::table('doctors')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                $isActive = ! $isDeleted && ((bool) ($row->is_active ?? true));
                $mpiId = $employeeMpiMap[(int) ($row->employee_id ?? 0)] ?? null;

                if ($mpiId !== null) {
                    DB::table('master_person_index')
                        ->where('id', $mpiId)
                        ->update(['jenis_person' => 'dokter']);
                }

                DB::table('ref_dokter')->insert([
                    'id' => $row->id,
                    'id_mpi' => $mpiId,
                    'id_spesialisasi' => $row->specialization_id ?? null,
                    'no_str' => $row->str_number ?? null,
                    'sip' => $row->sip_number ?? null,
                    'masa_berlaku' => $row->sip_valid_until ?? null,
                    'status' => $isActive ? '1' : '0',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : DeletedMarker::ACTIVE_DATETIME,
                    'id_user' => null,
                    'kode_dpjp' => $row->bpjs_dpjp_code ?? null,
                    'ttd' => $row->signature_path ?? ($row->signature ?? null),
                    'ihs_id' => $row->ihs_number ?? null,
                ]);
            }
        }

        if (Schema::hasTable('doctor_schedules')) {
            foreach (DB::table('doctor_schedules')->orderBy('id')->get() as $row) {
                $isDeleted = ! empty($row->deleted_at);
                $dayIndex = (int) ($row->day_of_week ?? 1);

                DB::table('trx_jadwal_dokter')->insert([
                    'id' => $row->id,
                    'id_dokter' => $row->doctor_id,
                    'hari_praktik' => $this->dayNameFromIndex($dayIndex),
                    'jam_mulai' => $row->start_time,
                    'jam_selesai' => $row->end_time,
                    'id_poliklinik' => $row->polyclinic_id,
                    'status' => $isDeleted ? '0' : '1',
                    'created_at' => $row->created_at ?? $now,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $isDeleted ? (string) $row->deleted_at : null,
                    'id_user' => null,
                    'index_hari' => $dayIndex,
                    'kuota_online' => (int) ($row->online_quota ?? 0),
                    'libur' => ((bool) ($row->is_holiday ?? false)) ? 1 : 0,
                    'tanggal_mulai_libur' => $row->holiday_start_date ?? null,
                    'tanggal_selesai_libur' => $row->holiday_end_date ?? null,
                ]);
            }
        }
    }

    private function rebindExternalForeignKeysToSimrs(): void
    {
        $this->rebindForeignKey('medical_procedure_polyclinic', 'polyclinic_id', 'polyclinics', 'ref_poliklinik', 'cascade');
        $this->rebindForeignKey('procedure_employee', 'employee_id', 'employees', 'ref_pegawai', 'cascade');
        $this->rebindForeignKey('goods_issues', 'officer_id', 'employees', 'ref_pegawai', 'set null');
        $this->rebindForeignKey('pos_sales', 'customer_id', 'employees', 'ref_pegawai', 'set null');
    }

    private function rebindExternalForeignKeysToEnglish(): void
    {
        $this->rebindForeignKey('medical_procedure_polyclinic', 'polyclinic_id', 'ref_poliklinik', 'polyclinics', 'cascade');
        $this->rebindForeignKey('procedure_employee', 'employee_id', 'ref_pegawai', 'employees', 'cascade');
        $this->rebindForeignKey('goods_issues', 'officer_id', 'ref_pegawai', 'employees', 'set null');
        $this->rebindForeignKey('pos_sales', 'customer_id', 'ref_pegawai', 'employees', 'set null');
    }

    private function rebindForeignKey(
        string $table,
        string $column,
        string $fromReferencedTable,
        string $toReferencedTable,
        string $onDelete,
    ): void {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column) || ! Schema::hasTable($toReferencedTable)) {
            return;
        }

        $foreignKeys = Schema::getForeignKeys($table);
        foreach ($foreignKeys as $fk) {
            if (($fk['foreign_table'] ?? null) === $fromReferencedTable && in_array($column, $fk['columns'] ?? [], true)) {
                Schema::table($table, function (Blueprint $blueprint) use ($fk, $column): void {
                    $name = $fk['name'] ?? null;
                    if (is_string($name) && $name !== '') {
                        $blueprint->dropForeign($name);
                    } else {
                        $blueprint->dropForeign([$column]);
                    }
                });
                break;
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $toReferencedTable, $onDelete): void {
            $fk = $blueprint->foreign($column)->references('id')->on($toReferencedTable);
            if ($onDelete === 'cascade') {
                $fk->cascadeOnDelete();
            } else {
                $fk->nullOnDelete();
            }
        });
    }

    private function dropLegacyEnglishTables(): void
    {
        if (Schema::hasTable('polyclinics') && Schema::hasColumn('polyclinics', 'parent_id')) {
            DB::table('polyclinics')->update(['parent_id' => null]);
        }

        Schema::dropIfExists('doctor_schedules');
        Schema::dropIfExists('doctors');
        Schema::dropIfExists('specializations');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('polyclinics');
    }

    private function recreateLegacyEnglishTables(): void
    {
        if (! Schema::hasTable('polyclinics')) {
            Schema::create('polyclinics', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->string('code')->unique();
                $table->foreignId('parent_id')->nullable()->constrained('polyclinics')->nullOnDelete();
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->unsignedBigInteger('legacy_default_warehouse_id')->nullable();
                $table->string('name');
                $table->string('service_type')->default(ServiceType::RawatJalan->value);
                $table->text('description')->nullable();
                $table->string('bpjs_code')->nullable();
                $table->string('satusehat_code')->nullable();
                $table->boolean('is_visible')->default(true);
                $table->boolean('is_online_visible')->default(true);
                $table->integer('quota')->default(0);
                $table->integer('jkn_quota')->default(0);
                $table->string('ihs_id_location')->nullable();
                $table->string('fhir_id_location')->nullable();
                $table->string('kode_antrian')->nullable();
                $table->string('suara_antrian')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('employees')) {
            Schema::create('employees', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->index();
                $table->string('code')->nullable()->unique();
                $table->string('national_id', 32)->nullable()->unique();
                $table->string('ihs_number')->nullable();
                $table->string('name');
                $table->string('birth_place')->nullable();
                $table->date('birth_date')->nullable();
                $table->enum('gender', ['L', 'P'])->nullable();
                $table->string('nationality')->nullable();
                $table->string('blood_type', 20)->nullable();
                $table->text('allergies')->nullable();
                $table->string('religion')->nullable();
                $table->string('marital_status')->nullable();
                $table->text('address')->nullable();
                $table->string('postal_code')->nullable();
                $table->string('province_id', 20)->nullable();
                $table->string('regency_id', 20)->nullable();
                $table->string('district_id', 20)->nullable();
                $table->string('village_id', 20)->nullable();
                $table->string('phone')->nullable();
                $table->text('signature_path')->nullable();
                $table->unsignedBigInteger('education_id')->nullable();
                $table->unsignedBigInteger('occupation_id')->nullable();
                $table->unsignedBigInteger('position_id')->nullable();
                $table->string('profession')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('specializations')) {
            Schema::create('specializations', function (Blueprint $table): void {
                $table->id();
                $table->integer('legacy_id')->nullable()->index();
                $table->string('code')->nullable()->unique();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('doctors')) {
            Schema::create('doctors', function (Blueprint $table): void {
                $table->id();
                $table->integer('legacy_id')->nullable()->index();
                $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
                $table->foreignId('specialization_id')->nullable()->constrained('specializations')->nullOnDelete();
                $table->string('str_number')->nullable();
                $table->string('sip_number')->nullable();
                $table->date('sip_valid_until')->nullable();
                $table->string('bpjs_dpjp_code')->nullable();
                $table->string('ihs_number')->nullable();
                $table->text('signature_path')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('doctor_schedules')) {
            Schema::create('doctor_schedules', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
                $table->foreignId('polyclinic_id')->constrained('polyclinics')->cascadeOnDelete();
                $table->unsignedTinyInteger('day_of_week');
                $table->time('start_time');
                $table->time('end_time');
                $table->boolean('is_holiday')->default(false);
                $table->integer('online_quota')->default(0);
                $table->date('holiday_start_date')->nullable();
                $table->date('holiday_end_date')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    private function restoreLegacyEnglishData(): void
    {
        if (Schema::hasTable('ref_poliklinik')) {
            $rows = DB::table('ref_poliklinik')->orderBy('id')->get();
            foreach ($rows as $row) {
                DB::table('polyclinics')->insert([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'code' => $row->kode ?: 'POLI-'.$row->id,
                    'parent_id' => null,
                    'warehouse_id' => $row->id_gudang,
                    'legacy_default_warehouse_id' => $row->id_gudang,
                    'name' => (string) $row->nama,
                    'service_type' => (string) $row->jenis,
                    'description' => $row->deskripsi,
                    'bpjs_code' => $row->kode_bpjs,
                    'satusehat_code' => $row->fhir_resource_id,
                    'is_visible' => ((string) ($row->tampil ?? '1')) === '1',
                    'is_online_visible' => ((string) ($row->tampil_online ?? '1')) === '1',
                    'quota' => (int) ($row->kuota ?? 0),
                    'jkn_quota' => (int) ($row->kuota_jkn ?? 0),
                    'ihs_id_location' => $row->ihs_id_location,
                    'fhir_id_location' => $row->fhir_id_location,
                    'kode_antrian' => $row->kode_antrian,
                    'suara_antrian' => $row->suara_antrian,
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }

            foreach ($rows as $row) {
                if (is_numeric($row->parent_id) && (int) $row->parent_id > 0) {
                    DB::table('polyclinics')
                        ->where('id', $row->id)
                        ->update(['parent_id' => (int) $row->parent_id]);
                }
            }
        }

        if (Schema::hasTable('ref_spesialisasi')) {
            foreach (DB::table('ref_spesialisasi')->orderBy('id')->get() as $row) {
                DB::table('specializations')->insert([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'code' => $row->kode,
                    'name' => (string) $row->nama_spesialisasi,
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        /** @var array<int, int> $mpiEmployeeMap */
        $mpiEmployeeMap = [];
        if (Schema::hasTable('ref_pegawai') && Schema::hasTable('master_person_index')) {
            $people = DB::table('master_person_index')->get()->keyBy('id');
            foreach (DB::table('ref_pegawai')->orderBy('id')->get() as $row) {
                $person = $row->id_mpi !== null ? $people->get($row->id_mpi) : null;
                if ($row->id_mpi !== null) {
                    $mpiEmployeeMap[(int) $row->id_mpi] = (int) $row->id;
                }

                $bloodType = $person->gol_darah ?? null;
                if ($bloodType === '-') {
                    $bloodType = 'Unknown';
                }

                DB::table('employees')->insert([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'code' => $row->nip,
                    'national_id' => $person?->no_ktp,
                    'ihs_number' => $person?->ihs_id,
                    'name' => (string) ($person?->nama ?? 'Pegawai #'.$row->id),
                    'birth_place' => $person?->tempat_lahir,
                    'birth_date' => $person?->tgl_lahir,
                    'gender' => $person?->gender,
                    'nationality' => $person?->kebangsaan,
                    'blood_type' => $bloodType,
                    'allergies' => $person?->alergi_lainnya,
                    'religion' => $person?->agama,
                    'marital_status' => $person?->status_perkawinan,
                    'address' => $person?->alamat,
                    'postal_code' => $person?->kode_pos,
                    'province_id' => $person?->id_provinsi,
                    'regency_id' => $person?->id_kabupaten,
                    'district_id' => $person?->id_kecamatan,
                    'village_id' => $person?->id_kelurahan,
                    'phone' => $person?->no_hp !== '' ? $person?->no_hp : null,
                    'signature_path' => $row->ttd,
                    'education_id' => $person?->id_pendidikan,
                    'occupation_id' => $person?->id_pekerjaan,
                    'position_id' => $row->id_jabatan,
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('ref_dokter')) {
            foreach (DB::table('ref_dokter')->orderBy('id')->get() as $row) {
                $empId = $mpiEmployeeMap[(int) ($row->id_mpi ?? 0)] ?? null;
                if ($empId === null) {
                    continue;
                }

                DB::table('doctors')->insert([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'employee_id' => $empId,
                    'specialization_id' => $row->id_spesialisasi,
                    'str_number' => $row->no_str,
                    'sip_number' => $row->sip,
                    'sip_valid_until' => $row->masa_berlaku,
                    'bpjs_dpjp_code' => $row->kode_dpjp,
                    'ihs_number' => $row->ihs_id,
                    'signature_path' => $row->ttd,
                    'is_active' => ((string) ($row->status ?? '1')) === '1',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => $this->toNullableDeletedAt($row->deleted_at),
                ]);
            }
        }

        if (Schema::hasTable('trx_jadwal_dokter')) {
            foreach (DB::table('trx_jadwal_dokter')->orderBy('id')->get() as $row) {
                DB::table('doctor_schedules')->insert([
                    'id' => $row->id,
                    'legacy_id' => $row->id,
                    'doctor_id' => $row->id_dokter,
                    'polyclinic_id' => $row->id_poliklinik,
                    'day_of_week' => (int) ($row->index_hari ?? $this->indexFromDayName((string) $row->hari_praktik)),
                    'start_time' => $row->jam_mulai ?? '08:00:00',
                    'end_time' => $row->jam_selesai ?? '16:00:00',
                    'is_holiday' => (bool) ($row->libur ?? 0),
                    'online_quota' => (int) ($row->kuota_online ?? 0),
                    'holiday_start_date' => $row->tanggal_mulai_libur,
                    'holiday_end_date' => $row->tanggal_selesai_libur,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                    'deleted_at' => ((string) ($row->status ?? '1')) === '0' ? ($row->deleted_at ?? now()->format('Y-m-d H:i:s')) : null,
                ]);
            }
        }
    }

    private function dayNameFromIndex(int $dayIndex): string
    {
        return match ($dayIndex) {
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
            default => 'Senin',
        };
    }

    private function indexFromDayName(string $dayName): int
    {
        return match (mb_strtolower(trim($dayName))) {
            'senin' => 1,
            'selasa' => 2,
            'rabu' => 3,
            'kamis' => 4,
            'jumat' => 5,
            'sabtu' => 6,
            'minggu' => 7,
            default => 1,
        };
    }

    private function toNullableDeletedAt(mixed $deletedAt): ?string
    {
        if (empty($deletedAt) || $deletedAt === DeletedMarker::ACTIVE_DATETIME || $deletedAt === '0000-00-00') {
            return null;
        }

        return (string) $deletedAt;
    }
};
