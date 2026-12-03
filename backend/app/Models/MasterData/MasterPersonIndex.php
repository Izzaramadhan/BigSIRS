<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesSdmConnection;
use App\Models\District;
use App\Models\Education;
use App\Models\Employee;
use App\Models\Occupation;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Database\Factories\MasterData\MasterPersonIndexFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string|null $no_ktp
 * @property string|null $nama
 * @property string|null $gender
 * @property string|null $tgl_lahir
 * @property string|null $tempat_lahir
 * @property string|null $alamat
 * @property string|null $id_provinsi
 * @property string|null $id_kabupaten
 * @property string|null $id_kecamatan
 * @property string|null $id_kelurahan
 * @property string $no_hp
 * @property string|null $email
 * @property string|null $agama
 * @property string|null $kebangsaan
 * @property string|null $gol_darah
 * @property string|null $status_perkawinan
 * @property int|null $id_pendidikan
 * @property int|null $id_pekerjaan
 * @property string|null $jenis_person
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $id_user
 * @property string|null $kode_pos
 * @property string|null $alergi_obat
 * @property string|null $alergi_obat_reaksi
 * @property string|null $alergi_makanan
 * @property string|null $alergi_makanan_reaksi
 * @property string|null $alergi_minuman
 * @property string|null $alergi_minuman_reaksi
 * @property string|null $alergi_lainnya
 * @property string|null $alergi_lainnya_reaksi
 * @property string|null $ihs_id
 */
#[Table('master_person_index')]
#[Fillable([
    'no_ktp',
    'nama',
    'nama_ibu',
    'nama_pasangan',
    'gender',
    'tgl_lahir',
    'tempat_lahir',
    'alamat',
    'id_provinsi',
    'id_kabupaten',
    'id_kecamatan',
    'id_kelurahan',
    'no_hp',
    'email',
    'agama',
    'kebangsaan',
    'gol_darah',
    'status_perkawinan',
    'id_pendidikan',
    'id_pekerjaan',
    'jenis_person',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'kode_pos',
    'foto',
    'photo_path',
    'alergi_obat',
    'alergi_obat_reaksi',
    'alergi_makanan',
    'alergi_makanan_reaksi',
    'alergi_minuman',
    'alergi_minuman_reaksi',
    'alergi_lainnya',
    'alergi_lainnya_reaksi',
    'ihs_id',
    'parent_id',
    'nama_keluarga_dekat',
    'hubungan_keluarga_dekat',
    'nohp_keluarga_dekat',
    'alamat_keluarga_dekat',
    'fhir_id',
    'hak_kelas',
])]
class MasterPersonIndex extends Model
{
    /** @use HasFactory<MasterPersonIndexFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesSdmConnection;

    protected $table = 'master_person_index';

    public $timestamps = false;

    protected $casts = [
        'id_pendidikan' => 'integer',
        'id_pekerjaan' => 'integer',
        'id_user' => 'integer',
        'parent_id' => 'integer',
        'status' => ActiveFlag::class,
    ];

    protected static function newFactory(): MasterPersonIndexFactory
    {
        return MasterPersonIndexFactory::new();
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class, 'id_mpi');
    }

    /**
     * @return HasOne<Doctor, $this>
     */
    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class, 'id_mpi');
    }

    /**
     * @return BelongsTo<Education, $this>
     */
    public function education(): BelongsTo
    {
        return $this->belongsTo(Education::class, 'id_pendidikan');
    }

    /**
     * @return BelongsTo<Occupation, $this>
     */
    public function occupation(): BelongsTo
    {
        return $this->belongsTo(Occupation::class, 'id_pekerjaan');
    }

    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'id_provinsi');
    }

    /**
     * @return BelongsTo<Regency, $this>
     */
    public function regency(): BelongsTo
    {
        return $this->belongsTo(Regency::class, 'id_kabupaten');
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'id_kecamatan');
    }

    /**
     * @return BelongsTo<Village, $this>
     */
    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class, 'id_kelurahan');
    }
}
