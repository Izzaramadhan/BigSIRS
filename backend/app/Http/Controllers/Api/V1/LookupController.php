<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\GuarantorResource;
use App\Models\District;
use App\Models\Education;
use App\Models\Employee;
use App\Models\Guarantor;
use App\Models\Legacy\LegacyEmployee;
use App\Models\Legacy\LegacyGenericMedicine;
use App\Models\Legacy\LegacyLaboratoryCategory;
use App\Models\Legacy\LegacyMedicationSigna;
use App\Models\Legacy\LegacyMedicine;
use App\Models\Legacy\LegacyMedicineCategory;
use App\Models\Legacy\LegacyMedicineClassification;
use App\Models\Legacy\LegacyMedicineRoute;
use App\Models\Legacy\LegacyMedicineUnit;
use App\Models\Legacy\LegacyRadiologyCategory;
use App\Models\Legacy\LegacyRadiologyItemGroup;
use App\Models\Legacy\LegacyRadiologyType;
use App\Models\Legacy\LegacyReferralSource;
use App\Models\Legacy\LegacySpecialization;
use App\Models\Legacy\LegacySupplier;
use App\Models\Legacy\LegacyWarehouse;
use App\Models\MasterData\LaboratoryCategory;
use App\Models\MasterData\Medicine;
use App\Models\MasterData\MedicineClassification;
use App\Models\MasterData\MedicineUnit;
use App\Models\MasterData\Position;
use App\Models\MasterData\RadiologyCategory;
use App\Models\MasterData\RadiologyItemGroup;
use App\Models\MasterData\RadiologyType;
use App\Models\MasterData\Specialization;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Occupation;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Support\LegacyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LookupController extends Controller
{
    public function employees(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_pegawai')) {
            $query = LegacyEmployee::with(['person', 'position']);

            if ($search = $request->get('search')) {
                $query->search($search);
            }

            if ($request->has('is_active')) {
                $query->where('status', $request->boolean('is_active') ? '1' : '0');
            }

            return response()->json($query->paginate((int) $request->get('per_page', 15)));
        }

        $query = Employee::with('doctor');

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('national_id', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return response()->json($query->orderBy('name')->paginate((int) $request->get('per_page', 15)));
    }

    public function specializations(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_spesialisasi')) {
            $query = LegacySpecialization::query();

            if ($search = $request->get('search')) {
                $query->search($search);
            }

            if ($request->has('is_active')) {
                $query->where('status', $request->boolean('is_active') ? '1' : '0');
            }

            return response()->json($query->orderBy('nama_spesialisasi')->get());
        }

        $query = Specialization::query();

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function provinces()
    {
        return response()->json(
            Province::query()
                ->orderBy('nama')
                ->get()
                ->map(static fn (Province $province): array => [
                    'id' => $province->id,
                    'legacy_id' => $province->id,
                    'code' => $province->code,
                    'name' => $province->name,
                    'is_active' => (bool) $province->is_active,
                ])
        );
    }

    public function regencies(Request $request)
    {
        $query = Regency::query();
        if ($request->filled('province_id')) {
            $query->where('id_provinsi', (string) $request->input('province_id'));
        }

        return response()->json(
            $query->orderBy('nama')
                ->get()
                ->map(static fn (Regency $regency): array => [
                    'id' => (string) $regency->id,
                    'legacy_id' => (string) $regency->id,
                    'code' => $regency->code,
                    'name' => $regency->name,
                    'province_id' => $regency->province_id,
                    'is_active' => (bool) $regency->is_active,
                ])
        );
    }

    public function districts(Request $request)
    {
        $query = District::query()
            ->with('regency')
            ->activeStatus()
            ->orderBy('nama');

        if ($request->filled('regency_id')) {
            $query->where('id_kabupaten', (string) $request->input('regency_id'));
        }

        $mapped = $query->get()->map(static fn (District $district): array => [
            'id' => (string) $district->id,
            'name' => $district->name,
            'code' => $district->code,
            'regency_id' => (string) $district->regency_id,
            'regency_name' => $district->regency?->name,
        ]);

        return response()->json($mapped);
    }

    public function villages(Request $request)
    {
        $query = Village::query()
            ->with('district.regency.province')
            ->activeStatus()
            ->orderBy('nama');

        if ($request->filled('district_id')) {
            $query->where('id_kecamatan', (string) $request->input('district_id'));
        }

        if ($search = trim((string) $request->get('search', ''))) {
            $query->search($search);
        }

        if ($request->filled('id')) {
            $query->where('id', $request->input('id'));
        }

        // Limit to 50 results to prevent massive payloads during search
        $villages = $query->limit(50)->get();

        $mapped = $villages->map(static function (Village $village): array {
            $district = $village->district;
            $regency = $district?->regency;
            $province = $regency?->province;

            return [
                'id' => (string) $village->id,
                'code' => $village->code,
                'name' => $village->name,
                'district_id' => $district ? (string) $district->id : $village->district_id,
                'district_name' => $district?->name,
                'regency_id' => $regency ? (string) $regency->id : null,
                'regency_name' => $regency?->name,
                'province_id' => $province ? (string) $province->id : ($regency ? (string) $regency->province_id : null),
                'province_name' => $province?->name,
                'postal_code' => null,
            ];
        });

        return response()->json($mapped);
    }

    public function educations(Request $request)
    {
        $query = Education::query();

        if ($search = trim((string) $request->get('search', ''))) {
            $query->search($search);
        }

        if ($request->has('is_active')) {
            $query->where('status', $request->boolean('is_active') ? '1' : '0');
        }

        $items = $query->orderBy('pendidikan')->get();
        if ($request->filled('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', (string) $request->ids);
            $selected = Education::withTrashed()->whereIn('id', $ids)->get();
            $items = $selected->merge($items)->unique('id')->values();
        }

        return response()->json(
            $items->map(static fn (Education $education): array => [
                'id' => $education->id,
                'legacy_id' => $education->id,
                'name' => $education->name,
                'is_active' => (bool) $education->is_active,
            ])
        );
    }

    public function occupations(Request $request)
    {
        $items = Occupation::query()->activeStatus()->orderBy('pekerjaan')->get();

        if ($request->filled('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', (string) $request->ids);
            $selected = Occupation::withTrashed()->whereIn('id', $ids)->get();
            $items = $selected->merge($items)->unique('id')->values();
        }

        return response()->json(
            $items->map(static fn (Occupation $occupation): array => [
                'id' => $occupation->id,
                'legacy_id' => $occupation->id,
                'name' => $occupation->name,
                'is_active' => (bool) $occupation->is_active,
            ])
        );
    }

    public function positions(Request $request)
    {
        $query = Position::query();

        if ($search = trim((string) $request->get('search', ''))) {
            $query->search($search);
        }

        $items = $query->orderBy('jabatan')->get();
        if ($request->filled('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', (string) $request->ids);
            $selected = Position::withTrashed()->whereIn('id', $ids)->get();
            $items = $selected->merge($items)->unique('id')->values();
        }

        return response()->json(
            $items->map(static fn (Position $position): array => [
                'id' => $position->id,
                'legacy_id' => $position->id,
                'code' => $position->code,
                'name' => $position->name,
                'description' => $position->description,
                'is_active' => (bool) $position->is_active,
            ])
        );
    }

    public function referralSources(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_asal_rujukan')) {
            $query = LegacyReferralSource::active();

            if ($request->filled('search')) {
                $term = $request->search;
                $query->where(function ($q) use ($term) {
                    $q->where('nama', 'like', "%{$term}%")
                        ->orWhere('kode', 'like', "%{$term}%");
                });
            }

            $sources = $query->orderBy('id')->get()->map(function ($item) {
                return [
                    'id' => (int) $item->id,
                    'code' => $item->kode,
                    'name' => $item->nama,
                    'is_inacbg' => (bool) $item->is_inacbg,
                ];
            });

            return response()->json($sources);
        }

        return response()->json([]);
    }

    public function laboratoryCategories(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_kategori_lab')) {
            $query = LegacyLaboratoryCategory::where('status', '1');

            if ($search = $request->get('search')) {
                $query->search($search);
            }

            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('nama')->get());
        }

        $query = LaboratoryCategory::where('is_active', true);

        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function radiologyCategories(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_kategori_rad')) {
            $query = LegacyRadiologyCategory::where('status', '1');

            if ($search = $request->get('search')) {
                $query->search($search);
            }

            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('nama')->get());
        }

        $query = RadiologyCategory::where('is_active', true);

        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function radiologyTypes(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_tipe_rad')) {
            $query = LegacyRadiologyType::where('status', 1);

            if ($search = $request->get('search')) {
                $query->search($search);
            }

            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('nama')->get());
        }

        $query = RadiologyType::where('is_active', true);

        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function radiologyItemGroups(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_kelompok_item_rad')) {
            $query = LegacyRadiologyItemGroup::where('status', '1');

            if ($search = $request->get('search')) {
                $query->search($search);
            }

            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('nama')->get());
        }

        $query = RadiologyItemGroup::where('is_active', true);

        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function medicineUnits(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_satuan_obat')) {
            $query = LegacyMedicineUnit::where('status', '1');
            if ($search = $request->get('search')) {
                $query->search($search);
            }
            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('nama')->get());
        }

        $query = MedicineUnit::where('is_active', true);
        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }
        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function warehouses(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_gudang')) {
            $query = LegacyWarehouse::query();
            if ($search = $request->get('search')) {
                $query->search($search);
            }
            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('nama')->get());
        }

        $query = Warehouse::query();
        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }
        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function suppliers(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_supplier')) {
            $query = LegacySupplier::where('status', 1);
            if ($search = $request->get('search')) {
                $query->search($search);
            }
            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            if (! $request->has('all')) {
                $limit = (int) $request->get('limit', $request->get('per_page', 100));
                $query->limit($limit);
            }

            return response()->json($query->orderBy('nama')->get());
        }

        $query = Supplier::where('is_active', true);
        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }
        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        if (! $request->has('all')) {
            $limit = (int) $request->get('limit', $request->get('per_page', 100));
            $query->limit($limit);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function medicineCategories(Request $request)
    {
        $query = LegacyMedicineCategory::where('status', '1');
        if ($search = $request->get('search')) {
            $query->search($search);
        }
        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        return response()->json($query->orderBy('nama')->get());
    }

    public function medicineClassifications(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_obat_golongan')) {
            $query = LegacyMedicineClassification::where('status', 1);
            if ($search = $request->get('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('kode', 'like', "%{$search}%");
                });
            }
            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('name')->get());
        }

        $query = MedicineClassification::where('is_active', true);
        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }
        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        return response()->json($query->orderBy('name')->get());
    }

    public function medicineRoutes(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_obat_jalur_masuk')) {
            $query = LegacyMedicineRoute::where('status', 1);
            if ($search = $request->get('search')) {
                $query->search($search);
            }
            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('rute_obat')->get());
        }

        return $this->internalSimpleLookup($request, 'medicine_routes');
    }

    public function medicationSignas(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_signa')) {
            $query = LegacyMedicationSigna::where('status', 1);
            if ($search = $request->get('search')) {
                $query->search($search);
            }
            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            return response()->json($query->orderBy('nama')->get());
        }

        return $this->internalSimpleLookup($request, 'medication_signas');
    }

    private function internalSimpleLookup(Request $request, string $table): JsonResponse
    {
        $query = DB::table($table)
            ->whereNull('deleted_at');

        $ids = $request->has('ids')
            ? array_values(array_filter(is_array($request->ids) ? $request->ids : explode(',', (string) $request->ids)))
            : [];

        $query->where(function ($q) use ($request, $ids): void {
            if ($request->has('is_active')) {
                $q->where('is_active', $request->boolean('is_active') ? 1 : 0);
            } else {
                $q->where('is_active', 1);
            }

            if ($ids !== []) {
                $q->orWhereIn('id', $ids);
            }
        });

        if ($search = $request->get('search')) {
            $query->where('name', 'like', "%{$search}%");
        }

        return response()->json($query->orderBy('name')->get(['id', 'legacy_id', 'name', 'is_active']));
    }

    public function genericMedicines(Request $request)
    {
        $query = LegacyGenericMedicine::query();

        if ($request->has('is_active')) {
            $query->where('status', $request->boolean('is_active') ? 1 : 0);
        } else {
            $query->where('status', 1);
        }

        if ($search = $request->get('search')) {
            $query->where('nama_objek', 'like', "%{$search}%");
        }

        $limit = (int) $request->get('limit', $request->get('per_page', 50));

        if ($request->filled('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $selected = LegacyGenericMedicine::whereIn('id', $ids)->get();
            $items = $query->orderBy('nama_objek')->limit($limit)->get();

            return response()->json($selected->merge($items)->unique('id')->values());
        }

        return response()->json($query->orderBy('nama_objek')->limit($limit)->get());
    }

    public function medicines(Request $request)
    {
        if (LegacyAccess::isAvailable('ref_obat')) {
            $query = LegacyMedicine::with('unit')->where('status', '1');

            if ($search = $request->get('search')) {
                $query->search($search);
            }

            if ($request->has('ids')) {
                $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
                $query->orWhereIn('id', $ids);
            }

            if (! $request->has('all')) {
                $limit = (int) $request->get('limit', $request->get('per_page', 100));
                $query->limit($limit);
            }

            $items = $query->orderBy('nama')->get();

            return response()->json($items->map(function ($med) {
                return [
                    'id' => $med->id,
                    'name' => $med->name,
                    'code' => $med->code,
                    'kfa_code' => $med->kfa_code,
                    'generic_name' => null,
                    'unit' => $med->unit?->name ?? 'Box',
                    'price' => (float) ($med->selling_price_per_unit ?? 0),
                ];
            }));
        }

        $query = Medicine::with(['unit', 'generic'])->where('is_active', true);

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('kfa_code', 'like', "%{$search}%")
                    ->orWhereHas('generic', function ($gq) use ($search) {
                        $gq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->has('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->orWhereIn('id', $ids);
        }

        if (! $request->has('all')) {
            $limit = (int) $request->get('limit', $request->get('per_page', 100));
            $query->limit($limit);
        }

        $items = $query->orderBy('name')->get();

        return response()->json($items->map(function ($med) {
            return [
                'id' => $med->id,
                'name' => $med->name,
                'code' => $med->code,
                'kfa_code' => $med->kfa_code,
                'generic_name' => $med->generic?->name,
                'unit' => $med->unit?->name ?? 'Box',
                'price' => (float) ($med->selling_price_per_unit ?? 0),
            ];
        }));
    }

    public function guarantors(Request $request)
    {
        $limit = max(1, min(500, (int) $request->get('limit', $request->get('per_page', 200))));
        $search = trim((string) $request->get('search', ''));
        $ids = [];
        if ($request->filled('ids')) {
            $rawIds = is_array($request->ids) ? $request->ids : explode(',', (string) $request->ids);
            $ids = array_values(array_filter(array_map('intval', $rawIds), fn ($id) => $id > 0));
        }

        $query = Guarantor::query();

        if ($request->has('is_active') && $request->get('is_active') !== 'all') {
            $query->where('status', $request->boolean('is_active') ? 1 : 0);
        } elseif (! $request->boolean('include_inactive') && $request->get('is_active') !== 'all') {
            $query->activeStatus();
        }

        if ($search !== '') {
            $query->search($search);
        }

        $items = $query->orderBy('jenis_asuransi')->limit($limit)->get();

        if (! empty($ids)) {
            $selected = Guarantor::withTrashed()->whereIn('id', $ids)->get();
            $items = $selected->merge($items)->unique('id')->values();
        }

        return response()->json(GuarantorResource::collection($items)->resolve($request));
    }
}
