<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MasterData\ServiceTypeRequest;
use App\Http\Resources\Api\V1\MasterData\ServiceTypeResource;
use App\Models\Legacy\LegacyServiceType;
use App\Models\ServiceType;
use App\Services\MasterData\ServiceTypeService;
use App\Support\LegacyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServiceTypeController extends Controller
{
    protected ServiceTypeService $service;

    public function __construct(ServiceTypeService $service)
    {
        $this->service = $service;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        \Illuminate\Support\Facades\Gate::authorize('viewAny', LegacyAccess::isAvailable('ref_jenis_layanan') ? LegacyServiceType::class : ServiceType::class);
        $filters = $request->only(['search', 'is_active']);
        $perPage = $request->integer('per_page', 10);
        $sort = $request->string('sort', 'name')->toString();
        $order = $request->string('order', 'asc')->toString();

        $serviceTypes = $this->service->getPaginated($filters, $perPage, $sort, $order);

        return ServiceTypeResource::collection($serviceTypes);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ServiceTypeRequest $request): JsonResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('create', LegacyAccess::isAvailable('ref_jenis_layanan') ? LegacyServiceType::class : ServiceType::class);
        $serviceType = $this->service->create($request->validated());

        return response()->json([
            'message' => 'Data jenis layanan berhasil ditambahkan',
            'data' => new ServiceTypeResource($serviceType),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show($serviceType): ServiceTypeResource
    {
        $id = $serviceType instanceof LegacyServiceType || $serviceType instanceof ServiceType ? $serviceType->id : $serviceType;
        \Illuminate\Support\Facades\Gate::authorize('view', LegacyAccess::isAvailable('ref_jenis_layanan') ? LegacyServiceType::findOrFail($id) : ($serviceType instanceof ServiceType ? $serviceType : ServiceType::findOrFail($id)));
        if (LegacyAccess::isAvailable('ref_jenis_layanan')) {
            $legacy = LegacyServiceType::findOrFail($id);
            return new ServiceTypeResource($legacy);
        }

        if (! ($serviceType instanceof ServiceType)) {
            $serviceType = ServiceType::findOrFail($id);
        }

        return new ServiceTypeResource($serviceType);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ServiceTypeRequest $request, $serviceType): JsonResponse
    {
        $id = $serviceType instanceof LegacyServiceType || $serviceType instanceof ServiceType ? $serviceType->id : $serviceType;
        \Illuminate\Support\Facades\Gate::authorize('update', LegacyAccess::isAvailable('ref_jenis_layanan') ? LegacyServiceType::findOrFail($id) : ($serviceType instanceof ServiceType ? $serviceType : ServiceType::findOrFail($id)));
        $serviceType = $this->service->update($serviceType, $request->validated());

        return response()->json([
            'message' => 'Data jenis layanan berhasil diperbarui',
            'data' => new ServiceTypeResource($serviceType),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($serviceType): JsonResponse
    {
        $id = $serviceType instanceof LegacyServiceType || $serviceType instanceof ServiceType ? $serviceType->id : $serviceType;
        \Illuminate\Support\Facades\Gate::authorize('delete', LegacyAccess::isAvailable('ref_jenis_layanan') ? LegacyServiceType::findOrFail($id) : ($serviceType instanceof ServiceType ? $serviceType : ServiceType::findOrFail($id)));
        $this->service->delete($serviceType);

        return response()->json(null, 204);
    }
}
