<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Models\MasterData\Doctor;
use App\Models\MasterData\DoctorSchedule;
use App\Models\Polyclinic;
use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\SimrsSdmConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DoctorScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->admin()->create();
    }

    public function test_requires_authentication()
    {
        $response = $this->getJson('/api/v1/master-data/doctor-schedules');
        $response->assertStatus(401);
    }

    public function test_can_list_schedules()
    {
        DoctorSchedule::factory()->count(3)->create();

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/doctor-schedules');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id', 'doctor', 'polyclinic', 'day_of_week', 'start_time', 'end_time', 'is_holiday', 'online_quota',
                    ],
                ],
                'meta', 'links',
            ]);
    }

    public function test_can_create_schedule()
    {
        $doctor = Doctor::factory()->create();
        $polyclinic = Polyclinic::factory()->create();

        $data = [
            'doctor_id' => $doctor->id,
            'polyclinic_id' => $polyclinic->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'is_holiday' => false,
            'online_quota' => 20,
        ];

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/doctor-schedules', $data);

        $response->assertStatus(201);
        $this->assertDatabaseHas('trx_jadwal_dokter', [
            'id_dokter' => $doctor->id,
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '12:00:00',
        ]);
    }

    public function test_cannot_create_overlapping_schedule()
    {
        $doctor = Doctor::factory()->create();
        $polyclinic = Polyclinic::factory()->create();

        DoctorSchedule::factory()->create([
            'doctor_id' => $doctor->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
        ]);

        $data = [
            'doctor_id' => $doctor->id,
            'polyclinic_id' => $polyclinic->id,
            'day_of_week' => 1,
            'start_time' => '11:00',
            'end_time' => '15:00',
            'is_holiday' => false,
        ];

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/doctor-schedules', $data);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['start_time', 'end_time']);
    }

    public function test_can_create_consecutive_schedule()
    {
        $doctor = Doctor::factory()->create();
        $polyclinic = Polyclinic::factory()->create();

        DoctorSchedule::factory()->create([
            'doctor_id' => $doctor->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
        ]);

        $data = [
            'doctor_id' => $doctor->id,
            'polyclinic_id' => $polyclinic->id,
            'day_of_week' => 1,
            'start_time' => '12:00',
            'end_time' => '15:00',
            'is_holiday' => false,
        ];

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/doctor-schedules', $data);

        $response->assertStatus(201);
    }

    public function test_update_ignores_own_overlap()
    {
        $schedule = DoctorSchedule::factory()->create([
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
        ]);

        $data = [
            'doctor_id' => $schedule->doctor_id,
            'polyclinic_id' => $schedule->polyclinic_id,
            'day_of_week' => 1,
            'start_time' => '07:00',
            'end_time' => '13:00',
            'is_holiday' => false,
        ];

        $response = $this->actingAs($this->user)->putJson('/api/v1/master-data/doctor-schedules/'.$schedule->id, $data);

        $response->assertStatus(200);
        $this->assertDatabaseHas('trx_jadwal_dokter', [
            'id' => $schedule->id,
            'jam_mulai' => '07:00:00',
        ]);
    }

    public function test_can_delete_schedule()
    {
        $schedule = DoctorSchedule::factory()->create();

        $response = $this->actingAs($this->user)->deleteJson('/api/v1/master-data/doctor-schedules/'.$schedule->id);

        $response->assertStatus(204);
        $this->assertDatabaseHas('trx_jadwal_dokter', [
            'id' => $schedule->id,
            'status' => '0',
        ]);
        $this->assertNotNull(DB::table('trx_jadwal_dokter')->where('id', $schedule->id)->value('deleted_at'));
    }

    public function test_recap_requires_authentication()
    {
        $response = $this->getJson('/api/v1/master-data/doctor-schedules/recap');
        $response->assertStatus(401);
    }

    public function test_can_get_unpaginated_recap_schedules()
    {
        // Create 15 schedules (more than the standard 10 per page)
        DoctorSchedule::factory()->count(14)->create(['is_holiday' => false]);
        DoctorSchedule::factory()->create(['is_holiday' => true]);

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/doctor-schedules/recap');

        $response->assertStatus(200)
            ->assertJsonCount(15, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'doctor_id',
                        'doctor' => ['id', 'name'],
                        'polyclinic_id',
                        'polyclinic' => ['id', 'name'],
                        'day_of_week',
                        'start_time',
                        'end_time',
                        'is_holiday',
                    ],
                ],
            ]);

        // Assert that at least one holiday record is present in recap
        $hasHoliday = collect($response->json('data'))->contains('is_holiday', true);
        $this->assertTrue($hasHoliday);
    }

    public function test_partial_legacy_schema_without_ref_pegawai_keeps_doctor_schedule_validation_relations_and_storage_on_main_connection(): void
    {
        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('legacy');
        LegacyAccess::clearCache();

        try {
            $legacy = DB::connection('legacy');
            $legacy->statement('CREATE TABLE ref_poliklinik (id INTEGER PRIMARY KEY AUTOINCREMENT, kode VARCHAR(50) NULL, nama VARCHAR(100) NOT NULL, status VARCHAR(1) DEFAULT "1", deleted_at DATETIME NULL)');
            $legacy->statement('CREATE TABLE ref_spesialisasi (id INTEGER PRIMARY KEY AUTOINCREMENT, kode VARCHAR(50) NULL, nama_spesialisasi VARCHAR(100) NOT NULL, status VARCHAR(1) DEFAULT "1", deleted_at DATETIME NULL)');
            $legacy->statement('CREATE TABLE master_person_index (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(150) NOT NULL, status VARCHAR(1) DEFAULT "1", deleted_at DATETIME NULL)');
            $legacy->statement('CREATE TABLE ref_dokter (id INTEGER PRIMARY KEY AUTOINCREMENT, id_mpi INTEGER NULL, id_spesialisasi INTEGER NULL, status VARCHAR(1) DEFAULT "1", deleted_at DATETIME NULL)');
            $legacy->statement('CREATE TABLE trx_jadwal_dokter (id INTEGER PRIMARY KEY AUTOINCREMENT, id_dokter INTEGER NULL, hari_praktik VARCHAR(20) NOT NULL, jam_mulai TIME NULL, jam_selesai TIME NULL, id_poliklinik INTEGER NULL, index_hari SMALLINT NULL, libur INTEGER DEFAULT 0, status VARCHAR(1) DEFAULT "1", deleted_at DATETIME NULL)');

            // Sisipkan data umpan hanya di koneksi legacy dengan ID unik agar kebocoran lintas koneksi langsung terdeteksi.
            $legacy->table('ref_poliklinik')->insert(['id' => 777, 'kode' => 'LGC-777', 'nama' => 'Poli Legacy Umpan', 'status' => '1']);
            $legacy->table('ref_spesialisasi')->insert(['id' => 666, 'kode' => 'SP-LGC', 'nama_spesialisasi' => 'Spesialis Legacy', 'status' => '1']);
            $legacy->table('master_person_index')->insert(['id' => 555, 'nama' => 'dr. Legacy Umpan', 'status' => '1']);
            $legacy->table('ref_dokter')->insert(['id' => 888, 'id_mpi' => 555, 'id_spesialisasi' => 666, 'status' => '1']);

            foreach (SimrsSdmConnection::TABLES as $sdmTable) {
                $this->assertNull(
                    SimrsSdmConnection::forTable($sdmTable),
                    "Tabel {$sdmTable} harus tetap memakai koneksi utama saat ref_pegawai tidak ada di legacy."
                );
            }

            $doctor = Doctor::factory()->create();
            $polyclinic = Polyclinic::factory()->create([
                'name' => 'Poli Utama Terkonsolidasi',
            ]);

            // ID milik legacy (888/777) harus ditolak validasi FormRequest karena seluruh validasi berjalan di koneksi utama.
            $this->actingAs($this->user)->postJson('/api/v1/master-data/doctor-schedules', [
                'doctor_id' => 888,
                'polyclinic_id' => 777,
                'day_of_week' => 2,
                'start_time' => '08:00',
                'end_time' => '12:00',
            ])->assertStatus(422)->assertJsonValidationErrors(['doctor_id', 'polyclinic_id']);

            // Penyimpanan, relasi respon, serta pembacaan index/show/recap harus konsisten di koneksi utama.
            $createResponse = $this->actingAs($this->user)->postJson('/api/v1/master-data/doctor-schedules', [
                'doctor_id' => $doctor->id,
                'polyclinic_id' => $polyclinic->id,
                'day_of_week' => 2,
                'start_time' => '09:00',
                'end_time' => '13:00',
                'online_quota' => 12,
            ]);

            $createResponse->assertCreated()
                ->assertJsonPath('data.doctor_id', $doctor->id)
                ->assertJsonPath('data.doctor.id', $doctor->id)
                ->assertJsonPath('data.doctor.name', $doctor->person->nama)
                ->assertJsonPath('data.doctor.specialization.id', $doctor->specialization->id)
                ->assertJsonPath('data.polyclinic_id', $polyclinic->id)
                ->assertJsonPath('data.polyclinic.id', $polyclinic->id)
                ->assertJsonPath('data.polyclinic.name', 'Poli Utama Terkonsolidasi');

            $scheduleId = (int) $createResponse->json('data.id');
            $this->assertDatabaseHas('trx_jadwal_dokter', [
                'id' => $scheduleId,
                'id_dokter' => $doctor->id,
                'id_poliklinik' => $polyclinic->id,
            ]);
            $this->assertSame(0, $legacy->table('trx_jadwal_dokter')->count());

            $this->actingAs($this->user)->getJson('/api/v1/master-data/doctor-schedules')
                ->assertOk()
                ->assertJsonPath('data.0.id', $scheduleId)
                ->assertJsonPath('data.0.doctor.name', $doctor->person->nama)
                ->assertJsonPath('data.0.polyclinic.name', 'Poli Utama Terkonsolidasi');

            $this->actingAs($this->user)->getJson("/api/v1/master-data/doctor-schedules/{$scheduleId}")
                ->assertOk()
                ->assertJsonPath('data.doctor.name', $doctor->person->nama)
                ->assertJsonPath('data.polyclinic.name', 'Poli Utama Terkonsolidasi');
        } finally {
            DB::purge('legacy');
            LegacyAccess::clearCache();
        }
    }
}
