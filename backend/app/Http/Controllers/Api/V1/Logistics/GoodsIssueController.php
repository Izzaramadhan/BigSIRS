<?php

namespace App\Http\Controllers\Api\V1\Logistics;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistics\CancelGoodsIssueRequest;
use App\Http\Requests\Logistics\StoreGoodsIssueRequest;
use App\Http\Requests\Logistics\UpdateGoodsIssueRequest;
use App\Http\Resources\Logistics\GoodsIssueItemResource;
use App\Http\Resources\Logistics\GoodsIssueResource;
use App\Http\Resources\Logistics\WarehouseStockResource;
use App\Models\Employee;
use App\Models\Legacy\LegacyEmployee;
use App\Models\Legacy\LegacyGoodsIssue;
use App\Models\Legacy\LegacyGoodsIssueItem;
use App\Models\Legacy\LegacyStockLog;
use App\Models\Legacy\LegacyWarehouse;
use App\Models\Logistics\GoodsIssue;
use App\Models\Logistics\GoodsIssueItem;
use App\Models\Logistics\PosSale;
use App\Models\Logistics\WarehouseStock;
use App\Models\MasterData\Warehouse;
use App\Services\Logistics\GoodsIssueService;
use App\Support\LegacyAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GoodsIssueController extends Controller
{
    public function __construct(
        protected GoodsIssueService $service
    ) {}

    /**
     * Display a listing of goods issues with filtering and pagination.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', GoodsIssue::class);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $query = LegacyGoodsIssue::pengeluaran()->with([
                'employee',
                'items.stockLog.warehouse',
                'items.stockLog.fakturDetail.medicine.unit',
            ]);

            $this->applyLegacyFilters($query, $request);

            $perPage = (int) ($request->get('per_page') ?? $request->get('perPage') ?? 10);
            $paginator = $query->orderByDesc('tanggal')->orderByDesc('id')->paginate($perPage);

            return GoodsIssueResource::collection($paginator);
        }

        $query = GoodsIssue::with([
            'warehouse',
            'officer',
            'creator',
            'finalizer',
            'canceller',
            'items.medicine.unit',
            'items.warehouseStock',
        ]);

        // Search / Issue Number / Reference / Officer / Notes / Purpose / Date
        $search = $request->get('search') ?? $request->get('issueNumber') ?? $request->get('q');
        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('issue_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhere('officer_name', 'like', "%{$search}%")
                    ->orWhere('purpose', 'like', "%{$search}%");

                try {
                    $parsed = Carbon::parse($search);
                    $q->orWhereDate('issue_date', $parsed->format('Y-m-d'));
                } catch (\Throwable $e) {
                    // Not a date string
                }
            });
        }

        // Date Range
        if ($startDate = ($request->get('startDate') ?? $request->get('start_date'))) {
            $query->whereDate('issue_date', '>=', $startDate);
        }
        if ($endDate = ($request->get('endDate') ?? $request->get('end_date'))) {
            $query->whereDate('issue_date', '<=', $endDate);
        }

        // Warehouse filter
        $warehouse = $request->get('warehouseId') ?? $request->get('warehouse_id') ?? $request->get('warehouse');
        if (! empty($warehouse) && $warehouse !== 'Semua Gudang Asal') {
            if (is_numeric($warehouse)) {
                $query->where('warehouse_id', (int) $warehouse);
            } else {
                $query->whereHas('warehouse', function ($q) use ($warehouse) {
                    $q->where('name', 'like', "%{$warehouse}%");
                });
            }
        }

        // Officer filter
        $officer = $request->get('officer') ?? $request->get('officerName') ?? $request->get('officer_name');
        if (! empty($officer) && $officer !== 'Semua Petugas') {
            $query->where('officer_name', 'like', "%{$officer}%");
        }

        // Purpose filter
        $purpose = $request->get('purpose');
        if (! empty($purpose) && $purpose !== 'Semua Keperluan') {
            $query->where(function ($q) use ($purpose) {
                $q->where('purpose', 'like', "%{$purpose}%")
                    ->orWhere('purpose_code', 'like', "%{$purpose}%");
            });
        }

        // Notes filter
        if ($notes = $request->get('notes')) {
            $query->where(function ($q) use ($notes) {
                $q->where('notes', 'like', "%{$notes}%")
                    ->orWhere('cancellation_reason', 'like', "%{$notes}%");
            });
        }

        // Status filter
        if ($status = ($request->get('status') ?? $request->get('statusCode'))) {
            $statusNormalized = match (strtolower($status)) {
                'draft' => 'draft',
                'selesai', 'completed' => 'completed',
                'dibatalkan', 'cancelled' => 'cancelled',
                default => null,
            };
            if ($statusNormalized) {
                $query->where('status', $statusNormalized);
            }
        }

        $perPage = (int) ($request->get('per_page') ?? $request->get('perPage') ?? 10);
        $paginator = $query->orderByDesc('issue_date')->orderByDesc('id')->paginate($perPage);

        return GoodsIssueResource::collection($paginator);
    }

    /**
     * Get summary metrics for cards.
     */
    public function summary(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', GoodsIssue::class);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $summary = [
                'total_completed_issues' => LegacyGoodsIssue::pengeluaran()->withLogicalStatus('completed')->count(),
                'total_completed_value' => (float) DB::connection('legacy')->table('lgs_pengeluaran_detail as d')
                    ->join('lgs_pengeluaran as p', 'd.id_lgs_pengeluaran', '=', 'p.id')
                    ->join('lgs_log_stok as s', 'd.id_lgs_log_stok', '=', 's.id')
                    ->where(fn ($q) => $q->where('p.flag', 'pengeluaran')->orWhereNull('p.flag'))
                    ->where('p.status', 1)
                    ->whereRaw("LOWER(COALESCE(p.status_lunas, '')) NOT IN ('draft', 'belum bayar', 'dibatalkan', 'cancelled')")
                    ->whereNull('p.deleted_at')
                    ->whereNull('d.deleted_at')
                    ->sum(DB::raw('d.jumlah * s.harga_jual')),
                'total_draft_issues' => LegacyGoodsIssue::pengeluaran()->withLogicalStatus('draft')->count(),
                'total_cancelled_issues' => LegacyGoodsIssue::pengeluaran()->withLogicalStatus('cancelled')->count(),
                'damaged_goods_count' => LegacyGoodsIssue::pengeluaran()->withLogicalStatus('completed')->where('keperluan', 'like', '%rusak%')->count(),
                'expired_goods_count' => LegacyGoodsIssue::pengeluaran()->withLogicalStatus('completed')->where(fn ($q) => $q->where('keperluan', 'like', '%kedaluwarsa%')->orWhere('keperluan', 'like', '%pemusnahan%'))->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $summary,
            ]);
        }

        $summary = $this->service->getSummary($request->all());

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    /**
     * Provide reference options for form dropdowns.
     */
    public function formOptions(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', GoodsIssue::class);

        if (LegacyAccess::isAvailable('ref_gudang') || LegacyAccess::isAvailable('ref_pegawai')) {
            $warehouses = LegacyAccess::isAvailable('ref_gudang')
                ? LegacyWarehouse::orderBy('nama')->get(['id', 'nama', 'kode'])
                    ->map(fn ($w) => [
                        'id' => $w->id,
                        'name' => $w->name,
                        'code' => $w->code,
                    ])
                    ->values()
                : Warehouse::orderBy('name')->get(['id', 'name', 'code']);

            if (LegacyAccess::isAvailable('ref_pegawai') && LegacyAccess::isAvailable('master_person_index')) {
                $officers = LegacyEmployee::with('person')
                    ->where('ref_pegawai.status', '1')
                    ->get()
                    ->filter(fn ($emp) => ! empty($emp->person?->nama))
                    ->sortBy(fn ($emp) => strtolower($emp->person->nama))
                    ->map(fn ($emp) => [
                        'id' => $emp->id,
                        'name' => $emp->person->nama,
                        'nip' => $emp->nip,
                    ])
                    ->values();
            } elseif (LegacyAccess::isAvailable('ref_pegawai')) {
                $officers = LegacyEmployee::all()->map(fn ($emp) => ['id' => $emp->id, 'name' => $emp->name]);
            } else {
                $officers = Employee::orderBy('name')->get(['id', 'name']);
            }

            if ($officers->isEmpty()) {
                $officers = collect([
                    ['id' => 1, 'name' => 'Apt. Budi Santoso, S.Farm'],
                    ['id' => 2, 'name' => 'Siti Rahmawati, A.Md.Farm'],
                    ['id' => 3, 'name' => 'dr. Hendra Kusuma, Sp.PD'],
                ]);
            }

            $purposes = [
                'Kebutuhan Internal',
                'Barang Rusak',
                'Kegiatan Sosial',
                'Kedaluwarsa/Pemusnahan',
                'Buffer Ruangan',
                'Penelitian/Uji Mutu',
                'Lainnya',
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'warehouses' => $warehouses,
                    'officers' => $officers,
                    'purposes' => $purposes,
                ],
            ]);
        }

        $warehouses = Warehouse::orderBy('name')->get(['id', 'name', 'code']);
        $officers = Employee::orderBy('name')->get(['id', 'name']);

        if ($officers->isEmpty()) {
            $officers = collect([
                ['id' => 1, 'name' => 'Apt. Budi Santoso, S.Farm'],
                ['id' => 2, 'name' => 'Siti Rahmawati, A.Md.Farm'],
                ['id' => 3, 'name' => 'dr. Hendra Kusuma, Sp.PD'],
            ]);
        }

        $purposes = [
            'Kebutuhan Internal',
            'Barang Rusak',
            'Kegiatan Sosial',
            'Kedaluwarsa/Pemusnahan',
            'Buffer Ruangan',
            'Penelitian/Uji Mutu',
            'Lainnya',
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'warehouses' => $warehouses,
                'officers' => $officers,
                'purposes' => $purposes,
            ],
        ]);
    }

    /**
     * Display a specific goods issue document.
     */
    public function show($goodsIssue): GoodsIssueResource
    {
        $id = $goodsIssue instanceof GoodsIssue ? $goodsIssue->id : ($goodsIssue instanceof LegacyGoodsIssue ? $goodsIssue->id : $goodsIssue);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $legacy = LegacyGoodsIssue::pengeluaran()->with([
                'employee',
                'items.stockLog.warehouse',
                'items.stockLog.fakturDetail.medicine.unit',
            ])->find($id);

            if ($legacy) {
                return new GoodsIssueResource($legacy);
            }
        }

        $local = GoodsIssue::with([
            'warehouse',
            'officer',
            'creator',
            'finalizer',
            'canceller',
            'items.medicine.unit',
            'items.warehouseStock',
        ])->find($id);

        if ($local) {
            Gate::authorize('view', $local);
            return new GoodsIssueResource($local);
        }

        abort(404, 'Goods issue not found.');
    }

    /**
     * Store a newly created goods issue document.
     */
    public function store(StoreGoodsIssueRequest $request): JsonResponse
    {
        Gate::authorize('create', GoodsIssue::class);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $validated = $request->validated();
            $legacyUserId = $request->user()?->getLegacyUserId() ?? 1;
            $hasExplicitWarehouse = $request->has('warehouse_id') || $request->has('warehouseId') || $request->has('warehouse');

            $issue = DB::connection('legacy')->transaction(function () use ($validated, $legacyUserId, $request, $hasExplicitWarehouse) {
                $itemsInput = $validated['items'] ?? [];
                // Empty-item creation stays Draft (cannot finalize 0 items).
                $effectiveDraft = $request->boolean('is_draft', false) || empty($itemsInput);
                $issueDate = $validated['issue_date'] ?? date('Y-m-d');
                $officerId = $this->resolveLegacyOfficerId($validated);

                $purpose = $validated['purpose'] ?? 'Kebutuhan Internal';
                $notes = $validated['notes'] ?? null;
                $keperluan = $notes ?: $purpose;

                $goodsIssue = LegacyGoodsIssue::create([
                    'tanggal' => $issueDate,
                    'id_pegawai' => $officerId ?: 0,
                    'keperluan' => $keperluan,
                    'flag' => 'pengeluaran',
                    'id_user' => $legacyUserId,
                    'status' => 1,
                    'status_lunas' => $effectiveDraft ? 'draft' : 'selesai',
                    'kode_billing' => $validated['reference_number'] ?? null,
                ]);

                $reservedInDraft = [];
                $warehouseId = isset($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null;

                foreach ($itemsInput as $idx => $item) {
                    $qty = (float) ($item['quantity'] ?? 0);
                    if ($qty <= 0) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.quantity" => ['Kuantitas pengeluaran harus lebih besar dari nol.'],
                        ]);
                    }

                    $stockId = (int) ($item['warehouse_stock_id'] ?? $item['warehouseStockId'] ?? $item['stock_id'] ?? 0);
                    $medicineId = isset($item['medicine_id']) ? (int) $item['medicine_id'] : (isset($item['medicineId']) ? (int) $item['medicineId'] : null);
                    $batchNumber = $item['batch_number'] ?? $item['batchNumber'] ?? null;

                    $stock = $this->resolveAndValidateLegacyStock([
                        'stock_id' => $stockId ?: null,
                        'warehouse_id' => $warehouseId,
                        'medicine_id' => $medicineId,
                        'batch_number' => $batchNumber,
                    ], $qty, $issueDate, "items.{$idx}.", $hasExplicitWarehouse, $effectiveDraft ? $reservedInDraft : []);

                    if ($effectiveDraft) {
                        $reservedInDraft[$stock->id] = ($reservedInDraft[$stock->id] ?? 0.0) + $qty;
                    } else {
                        $stock->qty = (float) $stock->qty - $qty;
                        $stock->save();
                    }

                    LegacyGoodsIssueItem::create([
                        'id_lgs_pengeluaran' => $goodsIssue->id,
                        'id_lgs_log_stok' => $stock->id,
                        'jumlah' => $qty,
                        'id_user' => $legacyUserId,
                        'status' => $effectiveDraft ? 0 : 1,
                        'status_lunas' => $effectiveDraft ? 'draft' : 'selesai',
                    ]);
                }

                return $goodsIssue;
            });

            return (new GoodsIssueResource($issue->fresh(['employee', 'items.stockLog.warehouse', 'items.stockLog.fakturDetail.medicine.unit'])))
                ->response()
                ->setStatusCode(201);
        }

        $isDraft = $request->boolean('is_draft', false);
        $issue = $this->service->createIssue(
            $request->validated(),
            (int) $request->user()->id,
            ! $isDraft
        );

        return (new GoodsIssueResource($issue))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update an existing draft goods issue document.
     */
    public function update(UpdateGoodsIssueRequest $request, $goodsIssue): GoodsIssueResource
    {
        $id = $goodsIssue instanceof GoodsIssue ? $goodsIssue->id : ($goodsIssue instanceof LegacyGoodsIssue ? $goodsIssue->id : $goodsIssue);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $validated = $request->validated();
            $legacyUserId = $request->user()?->getLegacyUserId() ?? 1;
            $hasItemsPayload = $request->has('items');
            $hasExplicitWarehouse = $request->has('warehouse_id') || $request->has('warehouseId') || $request->has('warehouse');

            $updated = DB::connection('legacy')->transaction(function () use ($id, $validated, $legacyUserId, $request, $hasItemsPayload, $hasExplicitWarehouse) {
                $legacy = LegacyGoodsIssue::pengeluaran()->with('items')->lockForUpdate()->findOrFail($id);
                $this->ensureLegacyDraft($legacy, 'Dokumen pengeluaran yang sudah difinalisasi atau dibatalkan tidak dapat diedit.');

                $officerId = $this->resolveLegacyOfficerId($validated);
                $purpose = $validated['purpose'] ?? $legacy->keperluan;
                $notes = $validated['notes'] ?? null;
                $keperluan = $notes ?: ($purpose ?: $legacy->keperluan);
                $issueDate = $validated['issue_date'] ?? $legacy->tanggal;

                $legacy->update([
                    'tanggal' => $issueDate,
                    'id_pegawai' => $officerId ?? $legacy->id_pegawai,
                    'keperluan' => $keperluan,
                    'kode_billing' => $validated['reference_number'] ?? $legacy->kode_billing,
                    'id_user' => $legacyUserId,
                ]);

                if ($hasItemsPayload) {
                    $legacy->items()->delete();
                    $reservedInDraft = [];
                    $warehouseId = isset($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null;

                    foreach ($validated['items'] ?? [] as $idx => $item) {
                        $qty = (float) ($item['quantity'] ?? 0);
                        if ($qty <= 0) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.quantity" => ['Kuantitas pengeluaran harus lebih besar dari nol.'],
                            ]);
                        }

                        $stockId = (int) ($item['warehouse_stock_id'] ?? $item['warehouseStockId'] ?? $item['stock_id'] ?? 0);
                        $medicineId = isset($item['medicine_id']) ? (int) $item['medicine_id'] : (isset($item['medicineId']) ? (int) $item['medicineId'] : null);
                        $batchNumber = $item['batch_number'] ?? $item['batchNumber'] ?? null;

                        $stock = $this->resolveAndValidateLegacyStock([
                            'stock_id' => $stockId ?: null,
                            'warehouse_id' => $warehouseId,
                            'medicine_id' => $medicineId,
                            'batch_number' => $batchNumber,
                        ], $qty, $issueDate, "items.{$idx}.", $hasExplicitWarehouse, $reservedInDraft);

                        $reservedInDraft[$stock->id] = ($reservedInDraft[$stock->id] ?? 0.0) + $qty;

                        LegacyGoodsIssueItem::create([
                            'id_lgs_pengeluaran' => $legacy->id,
                            'id_lgs_log_stok' => $stock->id,
                            'jumlah' => $qty,
                            'id_user' => $legacyUserId,
                            'status' => 0,
                            'status_lunas' => 'draft',
                        ]);
                    }
                }

                if ($request->has('is_draft') && ! $request->boolean('is_draft', true)) {
                    $legacy->refresh();
                    $legacy->load('items');
                    if ($legacy->items->isNotEmpty()) {
                        $this->finalizeLegacyIssue(
                            $legacy,
                            $hasExplicitWarehouse && isset($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null
                        );
                    }
                }

                return $legacy;
            });

            return new GoodsIssueResource($updated->fresh(['employee', 'items.stockLog.warehouse', 'items.stockLog.fakturDetail.medicine.unit']));
        }

        $local = GoodsIssue::findOrFail($id);
        Gate::authorize('update', $local);

        $isDraft = $request->boolean('is_draft', true);
        $issue = $this->service->updateDraft(
            $local,
            $request->validated(),
            (int) $request->user()->id,
            ! $isDraft
        );

        return new GoodsIssueResource($issue);
    }

    /**
     * Finalize a draft goods issue document.
     */
    public function finalize(Request $request, $goodsIssue): GoodsIssueResource
    {
        $id = $goodsIssue instanceof GoodsIssue ? $goodsIssue->id : ($goodsIssue instanceof LegacyGoodsIssue ? $goodsIssue->id : $goodsIssue);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $warehouseId = $request->filled('warehouse_id') || $request->filled('warehouseId')
                ? (int) ($request->input('warehouse_id') ?? $request->input('warehouseId'))
                : null;

            $legacy = DB::connection('legacy')->transaction(function () use ($id, $warehouseId) {
                $legacy = LegacyGoodsIssue::pengeluaran()->with('items')->lockForUpdate()->findOrFail($id);

                return $this->finalizeLegacyIssue($legacy, $warehouseId);
            });

            return new GoodsIssueResource($legacy->fresh(['employee', 'items.stockLog.warehouse', 'items.stockLog.fakturDetail.medicine.unit']));
        }

        $local = GoodsIssue::findOrFail($id);
        Gate::authorize('finalize', $local);

        $issue = $this->service->finalize($local, (int) $request->user()->id);

        return new GoodsIssueResource($issue);
    }

    /**
     * Cancel a goods issue document.
     */
    public function cancel(CancelGoodsIssueRequest $request, $goodsIssue): GoodsIssueResource
    {
        $id = $goodsIssue instanceof GoodsIssue ? $goodsIssue->id : ($goodsIssue instanceof LegacyGoodsIssue ? $goodsIssue->id : $goodsIssue);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $legacy = DB::connection('legacy')->transaction(function () use ($id) {
                $legacy = LegacyGoodsIssue::pengeluaran()->with('items')->lockForUpdate()->findOrFail($id);

                if ($legacy->status === 'cancelled') {
                    abort(403, 'Transaksi yang sudah dibatalkan tidak dapat dibatalkan kembali.');
                }

                $wasCompleted = $legacy->status === 'completed';

                $legacy->update([
                    'status' => 0,
                    'status_lunas' => 'dibatalkan',
                ]);

                foreach ($legacy->items as $item) {
                    // Only restore stock when stock was actually deducted previously.
                    if ($wasCompleted && (int) $item->getRawOriginal('status') === 1 && $item->id_lgs_log_stok) {
                        $stock = LegacyStockLog::lockForUpdate()->find($item->id_lgs_log_stok);
                        if ($stock) {
                            $stock->qty += (float) $item->jumlah;
                            $stock->save();
                        }
                    }

                    $item->update([
                        'status' => 0,
                        'status_lunas' => 'dibatalkan',
                    ]);
                }

                return $legacy;
            });

            return new GoodsIssueResource($legacy->fresh(['employee', 'items.stockLog.warehouse', 'items.stockLog.fakturDetail.medicine.unit']));
        }

        $local = GoodsIssue::findOrFail($id);
        Gate::authorize('cancel', $local);

        $reason = $request->validated('reason');
        $issue = $this->service->cancel($local, $reason, (int) $request->user()->id);

        return new GoodsIssueResource($issue);
    }

    /**
     * Delete a draft goods issue document.
     */
    public function destroy($goodsIssue): JsonResponse
    {
        $id = $goodsIssue instanceof GoodsIssue ? $goodsIssue->id : ($goodsIssue instanceof LegacyGoodsIssue ? $goodsIssue->id : $goodsIssue);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            DB::connection('legacy')->transaction(function () use ($id) {
                $legacy = LegacyGoodsIssue::pengeluaran()->with('items')->lockForUpdate()->findOrFail($id);
                $this->ensureLegacyDraft($legacy, 'Hanya dokumen pengeluaran berstatus Draft yang dapat dihapus.');

                $legacy->items()->delete();
                $legacy->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Draft pengeluaran barang berhasil dihapus.',
            ]);
        }

        $local = GoodsIssue::findOrFail($id);
        Gate::authorize('delete', $local);

        $this->service->deleteDraft($local);

        return response()->json([
            'success' => true,
            'message' => 'Draft pengeluaran barang berhasil dihapus.',
        ]);
    }

    /**
     * Retrieve available stocks for a specific warehouse.
     */
    public function availableStocks(Request $request, $warehouse): JsonResponse|AnonymousResourceCollection
    {
        if (! $request->user()) {
            abort(401, 'Unauthenticated.');
        }

        if (! Gate::allows('viewAny', GoodsIssue::class) && ! Gate::allows('viewAny', PosSale::class)) {
            abort(403, 'Unauthorized.');
        }

        $warehouseId = is_numeric($warehouse)
            ? (int) $warehouse
            : (Warehouse::where('name', $warehouse)->value('id') ?? 1);

        if (LegacyAccess::isAvailable('lgs_log_stok')) {
            $query = LegacyStockLog::with(['warehouse', 'fakturDetail.medicine.unit'])
                ->where('id_gudang', $warehouseId)
                ->where('qty', '>', 0);

            $refDate = $request->input('issue_date') ?? $request->input('date') ?? Carbon::today()->toDateString();
            try {
                $refDate = Carbon::parse($refDate)->toDateString();
            } catch (\Throwable) {
                $refDate = Carbon::today()->toDateString();
            }

            $query->whereHas('fakturDetail', function ($q) use ($refDate) {
                $q->whereNull('ed')
                    ->orWhere('ed', '>=', $refDate);
            });

            if ($search = trim((string) $request->input('search', ''))) {
                $query->search($search);
            }

            if ($request->has('all') || $request->input('all') == 1) {
                $stocks = $query->get();
                return WarehouseStockResource::collection($stocks);
            }

            $perPage = (int) ($request->input('per_page') ?? $request->input('perPage') ?? 20);
            $stocks = $query->paginate($perPage);

            return WarehouseStockResource::collection($stocks);
        }

        if (! $warehouseId) {
            return response()->json([
                'message' => 'Gudang tidak ditemukan.',
                'errors' => ['warehouse' => ['Gudang tidak ditemukan.']],
            ], 404);
        }

        $query = WarehouseStock::with(['medicine.unit', 'warehouse'])
            ->where('warehouse_id', $warehouseId)
            ->where('quantity', '>', 0);

        // Filter out expired stocks relative to issue date (or current date for normal issue)
        $refDate = $request->input('issue_date') ?? $request->input('date') ?? Carbon::today()->toDateString();
        try {
            $refDate = Carbon::parse($refDate)->toDateString();
        } catch (\Throwable) {
            $refDate = Carbon::today()->toDateString();
        }

        $query->where(function ($q) use ($refDate) {
            $q->whereNull('expired_date')
                ->orWhereDate('expired_date', '>=', $refDate);
        });

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('batch_number', 'like', "%{$search}%")
                    ->orWhereHas('medicine', function ($mq) use ($search) {
                        $mq->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            });
        }

        // FEFO order: earliest expiring batch first, items without expiration date last, then ID
        $query->orderByRaw('CASE WHEN expired_date IS NULL THEN 1 ELSE 0 END ASC, expired_date ASC, id ASC');

        if ($request->has('all') || $request->input('all') == 1) {
            $stocks = $query->get();
            return WarehouseStockResource::collection($stocks);
        }

        $perPage = (int) ($request->input('per_page') ?? $request->input('perPage') ?? 20);
        $stocks = $query->paginate($perPage);

        return WarehouseStockResource::collection($stocks);
    }

    /**
     * Add single item to goods issue.
     */
    public function addItem(Request $request, $goodsIssue): JsonResponse
    {
        $id = $goodsIssue instanceof GoodsIssue ? $goodsIssue->id : ($goodsIssue instanceof LegacyGoodsIssue ? $goodsIssue->id : $goodsIssue);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $request->validate([
                'medicine_id' => ['required', 'integer'],
                'quantity' => ['required', 'numeric', 'gt:0'],
                'stock_id' => ['nullable', 'integer'],
                'warehouse_stock_id' => ['nullable', 'integer'],
                'warehouse_id' => ['nullable', 'integer'],
                'batch_number' => ['nullable', 'string', 'max:100'],
            ], [
                'medicine_id.required' => 'Sediaan obat wajib dipilih.',
                'quantity.required' => 'Jumlah sediaan wajib diisi.',
                'quantity.gt' => 'Jumlah sediaan harus lebih besar dari 0.',
            ]);

            $legacyUserId = $request->user()?->getLegacyUserId() ?? 1;
            $stockId = (int) ($request->input('warehouse_stock_id') ?? $request->input('stock_id') ?? 0);
            $hasExplicitWarehouse = $request->filled('warehouse_id') || $request->filled('warehouseId');
            $warehouseId = $hasExplicitWarehouse
                ? (int) ($request->input('warehouse_id') ?? $request->input('warehouseId'))
                : null;
            $medicineId = (int) $request->input('medicine_id');
            $batchNumber = $request->input('batch_number') ?? $request->input('batchNumber');
            $qty = (float) $request->input('quantity');

            $item = DB::connection('legacy')->transaction(function () use (
                $id,
                $stockId,
                $warehouseId,
                $hasExplicitWarehouse,
                $medicineId,
                $batchNumber,
                $qty,
                $legacyUserId
            ) {
                $legacyIssue = LegacyGoodsIssue::pengeluaran()->with('items.stockLog')->lockForUpdate()->findOrFail($id);
                $this->ensureLegacyDraft($legacyIssue, 'Item hanya dapat ditambahkan pada dokumen pengeluaran berstatus Draft.');

                $reservedByStock = [];
                foreach ($legacyIssue->items as $existingItem) {
                    if ($existingItem->id_lgs_log_stok) {
                        $reservedKey = (int) $existingItem->id_lgs_log_stok;
                        $reservedByStock[$reservedKey] = ($reservedByStock[$reservedKey] ?? 0.0) + (float) $existingItem->jumlah;
                    }
                }

                $fallbackWarehouseId = $warehouseId ?? $legacyIssue->items->first()?->stockLog?->id_gudang ?? 1;

                $stock = $this->resolveAndValidateLegacyStock([
                    'stock_id' => $stockId ?: null,
                    'warehouse_id' => $fallbackWarehouseId,
                    'medicine_id' => $medicineId,
                    'batch_number' => $batchNumber,
                ], $qty, $legacyIssue->tanggal, '', $hasExplicitWarehouse, $reservedByStock);

                return LegacyGoodsIssueItem::create([
                    'id_lgs_pengeluaran' => $legacyIssue->id,
                    'id_lgs_log_stok' => $stock->id,
                    'jumlah' => $qty,
                    'id_user' => $legacyUserId,
                    'status' => 0,
                    'status_lunas' => 'draft',
                ]);
            });

            return (new GoodsIssueItemResource($item->load(['stockLog.warehouse', 'stockLog.fakturDetail.medicine.unit'])))
                ->response()
                ->setStatusCode(201);
        }

        $local = GoodsIssue::findOrFail($id);
        Gate::authorize('update', $local);

        $request->validate([
            'medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'stock_id' => ['nullable', 'integer', 'exists:warehouse_stocks,id'],
            'warehouse_stock_id' => ['nullable', 'integer', 'exists:warehouse_stocks,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'medicine_id.required' => 'Sediaan obat wajib dipilih.',
            'medicine_id.exists' => 'Sediaan obat tidak ditemukan.',
            'stock_id.exists' => 'Data persediaan stok tidak valid.',
            'warehouse_stock_id.exists' => 'Data persediaan stok tidak valid.',
            'quantity.required' => 'Jumlah sediaan wajib diisi.',
            'quantity.gt' => 'Jumlah sediaan harus lebih besar dari 0.',
        ]);

        $item = $this->service->addItem($local, $request->all(), (int) $request->user()->id);

        return (new GoodsIssueItemResource($item))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update an item in goods issue.
     */
    public function updateItem(Request $request, $goodsIssue, $item): JsonResponse
    {
        $id = $goodsIssue instanceof GoodsIssue ? $goodsIssue->id : ($goodsIssue instanceof LegacyGoodsIssue ? $goodsIssue->id : $goodsIssue);
        $itemId = $item instanceof GoodsIssueItem ? $item->id : ($item instanceof LegacyGoodsIssueItem ? $item->id : $item);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $request->validate([
                'quantity' => ['required', 'numeric', 'gt:0'],
            ], [
                'quantity.required' => 'Jumlah sediaan wajib diisi.',
                'quantity.gt' => 'Jumlah sediaan harus lebih besar dari 0.',
            ]);

            $legacyUserId = $request->user()?->getLegacyUserId() ?? 1;
            $newQty = (float) $request->input('quantity');

            $updated = DB::connection('legacy')->transaction(function () use ($id, $itemId, $newQty, $legacyUserId) {
                $legacyIssue = LegacyGoodsIssue::pengeluaran()->with('items')->lockForUpdate()->findOrFail($id);
                $this->ensureLegacyDraft($legacyIssue, 'Item hanya dapat diubah pada dokumen pengeluaran berstatus Draft.');

                $legacyItem = LegacyGoodsIssueItem::where('id_lgs_pengeluaran', $legacyIssue->id)
                    ->lockForUpdate()
                    ->findOrFail($itemId);

                $reservedByStock = [];
                foreach ($legacyIssue->items as $existingItem) {
                    if ($existingItem->id !== $legacyItem->id && $existingItem->id_lgs_log_stok) {
                        $reservedKey = (int) $existingItem->id_lgs_log_stok;
                        $reservedByStock[$reservedKey] = ($reservedByStock[$reservedKey] ?? 0.0) + (float) $existingItem->jumlah;
                    }
                }

                $this->resolveAndValidateLegacyStock([
                    'stock_id' => $legacyItem->id_lgs_log_stok ?: null,
                ], $newQty, $legacyIssue->tanggal, '', false, $reservedByStock);

                $legacyItem->update([
                    'jumlah' => $newQty,
                    'id_user' => $legacyUserId,
                ]);

                return $legacyItem;
            });

            return (new GoodsIssueItemResource($updated->load(['stockLog.warehouse', 'stockLog.fakturDetail.medicine.unit'])))
                ->response()
                ->setStatusCode(200);
        }

        $local = GoodsIssue::findOrFail($id);
        $localItem = GoodsIssueItem::where('goods_issue_id', $id)->findOrFail($itemId);
        Gate::authorize('update', $local);

        $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
        ], [
            'quantity.required' => 'Jumlah sediaan wajib diisi.',
            'quantity.gt' => 'Jumlah sediaan harus lebih besar dari 0.',
        ]);

        $updatedItem = $this->service->updateItem($local, $localItem, $request->all(), (int) $request->user()->id);

        return (new GoodsIssueItemResource($updatedItem))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Delete an item from goods issue.
     */
    public function deleteItem($goodsIssue, $item): JsonResponse
    {
        $id = $goodsIssue instanceof GoodsIssue ? $goodsIssue->id : ($goodsIssue instanceof LegacyGoodsIssue ? $goodsIssue->id : $goodsIssue);
        $itemId = $item instanceof GoodsIssueItem ? $item->id : ($item instanceof LegacyGoodsIssueItem ? $item->id : $item);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            DB::connection('legacy')->transaction(function () use ($id, $itemId) {
                $legacyIssue = LegacyGoodsIssue::pengeluaran()->lockForUpdate()->findOrFail($id);
                $this->ensureLegacyDraft($legacyIssue, 'Item hanya dapat dihapus pada dokumen pengeluaran berstatus Draft.');

                $legacyItem = LegacyGoodsIssueItem::where('id_lgs_pengeluaran', $legacyIssue->id)
                    ->lockForUpdate()
                    ->findOrFail($itemId);

                $legacyItem->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Item detail pengeluaran berhasil dihapus.',
            ]);
        }

        $local = GoodsIssue::findOrFail($id);
        $localItem = GoodsIssueItem::where('goods_issue_id', $id)->findOrFail($itemId);
        Gate::authorize('update', $local);

        $this->service->deleteItem($local, $localItem, (int) auth()->id());

        return response()->json([
            'success' => true,
            'message' => 'Item detail pengeluaran berhasil dihapus.',
        ]);
    }

    /**
     * Export goods issues as CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', GoodsIssue::class);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $query = LegacyGoodsIssue::pengeluaran()->with([
                'employee',
                'items.stockLog.warehouse',
                'items.stockLog.fakturDetail.medicine.unit',
            ]);

            $this->applyLegacyFilters($query, $request);

            $issues = $query->orderByDesc('tanggal')->get();

            $headers = [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="Daftar_Pengeluaran_Barang_'.date('Ymd_His').'.csv"',
            ];

            return response()->stream(function () use ($issues) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, [
                    'No',
                    'Nomor Pengeluaran',
                    'Referensi/BAP',
                    'Tanggal Waktu',
                    'Gudang Asal',
                    'Petugas Otorisasi',
                    'Keperluan',
                    'Total Jenis',
                    'Total Kuantitas',
                    'Status',
                    'Catatan',
                ]);

                foreach ($issues as $idx => $it) {
                    $date = $it->tanggal ? Carbon::parse($it->tanggal)->format('d M Y H:i').' WIB' : '-';
                    $statusLabel = match ($it->status) {
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        default => 'Draft',
                    };
                    fputcsv($handle, [
                        $idx + 1,
                        $it->issue_number,
                        $it->reference_number ?? '-',
                        $date,
                        $it->warehouse_name ?? 'Gudang Utama',
                        $it->officer_name,
                        $it->purpose,
                        $it->items->count(),
                        (float) $it->items->sum('jumlah'),
                        $statusLabel,
                        $it->notes ?? '-',
                    ]);
                }

                fclose($handle);
            }, 200, $headers);
        }

        $query = GoodsIssue::with([
            'warehouse',
            'officer',
            'creator',
            'items',
        ]);

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('issue_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }
        if ($startDate = $request->get('start_date')) {
            $query->whereDate('issue_date', '>=', $startDate);
        }
        if ($endDate = $request->get('end_date')) {
            $query->whereDate('issue_date', '<=', $endDate);
        }

        $issues = $query->orderByDesc('issue_date')->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Daftar_Pengeluaran_Barang_'.date('Ymd_His').'.csv"',
        ];

        return response()->stream(function () use ($issues) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'No',
                'Nomor Pengeluaran',
                'Referensi/BAP',
                'Tanggal Waktu',
                'Gudang Asal',
                'Petugas Otorisasi',
                'Keperluan',
                'Total Jenis',
                'Total Kuantitas',
                'Status',
                'Catatan',
            ]);

            foreach ($issues as $idx => $it) {
                $date = $it->issue_date ? Carbon::parse($it->issue_date)->format('d M Y H:i').' WIB' : '-';
                fputcsv($handle, [
                    $idx + 1,
                    $it->issue_number,
                    $it->reference_number ?? '-',
                    $date,
                    $it->warehouse?->name ?? '-',
                    $it->officer_name,
                    $it->purpose,
                    $it->items->count(),
                    (float) $it->total_quantity,
                    ucfirst($it->status),
                    $it->notes ?? '-',
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Apply shared search/filter criteria to a legacy lgs_pengeluaran query.
     */
    protected function applyLegacyFilters(Builder $query, Request $request): void
    {
        $search = $request->get('search') ?? $request->get('issueNumber') ?? $request->get('q');
        if (! empty($search)) {
            $query->search($search);
        }

        if ($startDate = ($request->get('startDate') ?? $request->get('start_date'))) {
            $query->whereDate('tanggal', '>=', $startDate);
        }
        if ($endDate = ($request->get('endDate') ?? $request->get('end_date'))) {
            $query->whereDate('tanggal', '<=', $endDate);
        }

        $warehouse = $request->get('warehouseId') ?? $request->get('warehouse_id') ?? $request->get('warehouse');
        if (! empty($warehouse) && $warehouse !== 'Semua Gudang Asal' && is_numeric($warehouse)) {
            $query->whereHas('items.stockLog', fn ($sq) => $sq->where('id_gudang', (int) $warehouse));
        }

        $officer = $request->get('officer') ?? $request->get('officerName') ?? $request->get('officer_name');
        if (! empty($officer) && $officer !== 'Semua Petugas') {
            $query->whereHas('employee.person', fn ($eq) => $eq->where('nama', 'like', "%{$officer}%"));
        }

        $purpose = $request->get('purpose');
        if (! empty($purpose) && $purpose !== 'Semua Keperluan') {
            $query->where('keperluan', 'like', "%{$purpose}%");
        }

        if ($status = ($request->get('status') ?? $request->get('statusCode'))) {
            $query->withLogicalStatus((string) $status);
        }
    }

    /**
     * Resolve legacy officer ID from officer_id or officer_name lookup.
     */
    protected function resolveLegacyOfficerId(array $validated): ?int
    {
        $officerId = $validated['officer_id'] ?? $validated['officerId'] ?? null;
        $officerName = $validated['officer_name'] ?? $validated['officerName'] ?? null;

        if (! $officerId && ! empty($officerName)) {
            if (LegacyAccess::isAvailable('ref_pegawai') && LegacyAccess::isAvailable('master_person_index')) {
                $emp = LegacyEmployee::join('master_person_index', 'ref_pegawai.id_mpi', '=', 'master_person_index.id')
                    ->where('master_person_index.nama', $officerName)
                    ->select('ref_pegawai.id')
                    ->first();
                if ($emp) {
                    $officerId = $emp->id;
                }
            }
        }

        return $officerId ? (int) $officerId : null;
    }

    /**
     * Abort with 403 unless the legacy goods issue is in Draft status.
     */
    protected function ensureLegacyDraft(LegacyGoodsIssue $issue, string $message): void
    {
        if ($issue->status !== 'draft') {
            abort(403, $message);
        }
    }

    /**
     * Finalize a locked legacy Draft goods issue atomically, deducting stock without clamping.
     *
     * @throws ValidationException
     */
    protected function finalizeLegacyIssue(LegacyGoodsIssue $legacy, ?int $warehouseId = null): LegacyGoodsIssue
    {
        if ($legacy->status === 'completed') {
            abort(403, 'Dokumen pengeluaran sudah difinalisasi.');
        }

        if ($legacy->status !== 'draft') {
            abort(403, 'Dokumen pengeluaran yang sudah dibatalkan tidak dapat difinalisasi.');
        }

        if ($legacy->items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => ['Dokumen pengeluaran tidak memiliki item untuk dikeluarkan.'],
            ]);
        }

        foreach ($legacy->items as $idx => $item) {
            $qty = (float) $item->jumlah;
            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    "items.{$idx}.quantity" => ['Kuantitas pengeluaran harus lebih besar dari nol.'],
                ]);
            }

            $stock = $this->resolveAndValidateLegacyStock([
                'stock_id' => $item->id_lgs_log_stok ?: null,
                'warehouse_id' => $warehouseId,
            ], $qty, $legacy->tanggal, "items.{$idx}.", $warehouseId !== null);

            $stock->qty = (float) $stock->qty - $qty;
            $stock->save();

            $item->update([
                'status' => 1,
                'status_lunas' => 'selesai',
            ]);
        }

        $legacy->update([
            'status' => 1,
            'status_lunas' => 'selesai',
        ]);

        return $legacy;
    }

    /**
     * Lock and validate a legacy lgs_log_stok row for goods issue deduction or reservation.
     *
     * @throws ValidationException
     */
    protected function resolveAndValidateLegacyStock(
        array $criteria,
        float $requiredQty,
        mixed $issueDate,
        string $errorPrefix = '',
        bool $enforceWarehouseMatch = true,
        array $reservedByStock = []
    ): LegacyStockLog {
        $stockId = ! empty($criteria['stock_id']) ? (int) $criteria['stock_id'] : null;
        $warehouseId = ! empty($criteria['warehouse_id']) ? (int) $criteria['warehouse_id'] : null;
        $medicineId = ! empty($criteria['medicine_id']) ? (int) $criteria['medicine_id'] : null;
        $batchNumber = isset($criteria['batch_number']) ? trim((string) $criteria['batch_number']) : '';

        $stock = null;
        if ($stockId) {
            $stock = LegacyStockLog::with(['fakturDetail.medicine', 'warehouse'])
                ->lockForUpdate()
                ->find($stockId);

            if (! $stock) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}stock_id" => ['Data persediaan stok tidak ditemukan.'],
                ]);
            }

            if ($enforceWarehouseMatch && $warehouseId && (int) $stock->id_gudang !== $warehouseId) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}stock_id" => ['Stok terpilih bukan milik gudang yang dipilih.'],
                ]);
            }

            if ($medicineId && (int) ($stock->fakturDetail?->id_obat ?? 0) !== $medicineId) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}medicine_id" => ['Data stok tidak cocok dengan sediaan obat yang dipilih.'],
                ]);
            }

            if ($batchNumber !== '' && trim((string) ($stock->fakturDetail?->batch ?? '')) !== $batchNumber) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}batch_number" => ['Nomor batch stok tidak cocok dengan permintaan.'],
                ]);
            }
        } else {
            if (! $medicineId) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}medicine_id" => ['Sediaan obat atau baris stok wajib dipilih.'],
                ]);
            }

            $stockQuery = LegacyStockLog::with(['fakturDetail.medicine', 'warehouse'])
                ->whereHas('fakturDetail', function ($q) use ($medicineId, $batchNumber) {
                    $q->where('id_obat', $medicineId);
                    if ($batchNumber !== '') {
                        $q->where('batch', $batchNumber);
                    }
                })
                ->lockForUpdate();

            if ($warehouseId) {
                $stockQuery->where('id_gudang', $warehouseId);
            }

            $stock = $stockQuery->where('qty', '>', 0)->orderByDesc('qty')->orderBy('id')->first()
                ?? (clone $stockQuery)->orderBy('id')->first();

            if (! $stock) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}medicine_id" => ['Stok sediaan pada gudang yang dipilih tidak ditemukan.'],
                ]);
            }
        }

        if (! $stock->fakturDetail) {
            throw ValidationException::withMessages([
                "{$errorPrefix}stock_id" => ['Data detail batch stok tidak valid.'],
            ]);
        }

        $ed = $stock->fakturDetail->ed;
        if (! empty($ed) && $ed !== '0000-00-00') {
            $txDate = $issueDate ? Carbon::parse($issueDate)->toDateString() : Carbon::today()->toDateString();
            $expDate = Carbon::parse($ed)->toDateString();
            if ($expDate < $txDate) {
                $formattedExp = Carbon::parse($ed)->format('d-m-Y');
                $medicineName = $stock->fakturDetail->medicine?->name ?? 'Sediaan';
                $batchLabel = $stock->fakturDetail->batch ?? '-';
                throw ValidationException::withMessages([
                    "{$errorPrefix}stock_id" => ["Sediaan {$medicineName} (Batch: {$batchLabel}) sudah kedaluwarsa pada {$formattedExp} dan tidak dapat dikeluarkan."],
                ]);
            }
        }

        $alreadyReserved = (float) ($reservedByStock[$stock->id] ?? 0.0);
        $totalNeeded = $alreadyReserved + $requiredQty;
        if ((float) $stock->qty < $totalNeeded) {
            $medicineName = $stock->fakturDetail->medicine?->name ?? 'Sediaan';
            throw ValidationException::withMessages([
                "{$errorPrefix}quantity" => ["Stok tidak mencukupi untuk {$medicineName}. Tersedia: {$stock->qty}, dibutuhkan: {$totalNeeded}."],
            ]);
        }

        return $stock;
    }
}
