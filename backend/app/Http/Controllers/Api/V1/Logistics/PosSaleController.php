<?php

namespace App\Http\Controllers\Api\V1\Logistics;

use App\Enums\ActiveFlag;
use App\Http\Controllers\Controller;
use App\Http\Requests\Logistics\CancelPosSaleRequest;
use App\Http\Requests\Logistics\StorePosSaleRequest;
use App\Http\Requests\Logistics\UpdatePosSaleRequest;
use App\Http\Resources\Logistics\PosSaleItemResource;
use App\Http\Resources\Logistics\PosSaleResource;
use App\Models\Employee;
use App\Models\Legacy\LegacyGoodsIssue;
use App\Models\Legacy\LegacyGoodsIssueItem;
use App\Models\Legacy\LegacyStockLog;
use App\Models\Legacy\LegacyWarehouse;
use App\Models\Logistics\PosSale;
use App\Models\Logistics\PosSaleItem;
use App\Models\Logistics\WarehouseStock;
use App\Models\MasterData\Warehouse;
use App\Services\Logistics\PosSaleService;
use App\Support\LegacyAccess;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PosSaleController extends Controller
{
    public function __construct(
        protected PosSaleService $service
    ) {}

    /**
     * Display a listing of POS OTC sales with filtering and pagination.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', PosSale::class);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $query = LegacyGoodsIssue::posSale()->with([
                'employee',
                'items.stockLog.warehouse',
                'items.stockLog.fakturDetail.medicine.unit',
            ]);

            $search = $request->get('search') ?? $request->get('q') ?? $request->get('transactionNumber');
            if (! empty($search)) {
                $query->search($search);
            }

            if ($customer = ($request->get('customerName') ?? $request->get('customer_name') ?? $request->get('pembeli'))) {
                $query->where('pembeli', 'like', "%{$customer}%");
            }

            $startDate = $request->get('startDate') ?? $request->get('start_date');
            if (! empty($startDate)) {
                $query->whereDate('tanggal', '>=', $startDate);
            }
            $endDate = $request->get('endDate') ?? $request->get('end_date');
            if (! empty($endDate)) {
                $query->whereDate('tanggal', '<=', $endDate);
            }

            $perPage = (int) ($request->get('per_page') ?? $request->get('perPage') ?? 10);
            $perPage = max(1, min(100, $perPage));

            $sales = $query->orderByDesc('tanggal')->orderByDesc('id')->paginate($perPage);

            return PosSaleResource::collection($sales);
        }

        $query = PosSale::with([
            'warehouse',
            'customer',
            'cashier',
            'items.medicine.unit',
            'items.medicine.category',
            'items.warehouseStock.warehouse',
        ]);

        // Search by keyword (transaction number, customer name, date)
        $search = $request->get('search') ?? $request->get('q') ?? $request->get('transactionNumber');
        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });

                if (! is_numeric($search) && preg_match('/[\/\-]/', $search)) {
                    try {
                        $parsed = Carbon::parse($search);
                        $q->orWhereDate('transaction_date', $parsed->format('Y-m-d'));
                    } catch (\Throwable $e) {
                        // Ignore date parse errors
                    }
                }
            });
        }

        // Customer / Pembeli filter
        $customer = $request->get('customerName') ?? $request->get('customer_name') ?? $request->get('pembeli');
        if (! empty($customer)) {
            $query->where(function ($q) use ($customer) {
                $q->where('customer_name', 'like', "%{$customer}%")
                    ->orWhereHas('customer', function ($cq) use ($customer) {
                        $cq->where('name', 'like', "%{$customer}%");
                    });
            });
        }

        // Date Range
        $startDate = $request->get('startDate') ?? $request->get('start_date');
        if (! empty($startDate)) {
            $query->whereDate('transaction_date', '>=', $startDate);
        }
        $endDate = $request->get('endDate') ?? $request->get('end_date');
        if (! empty($endDate)) {
            $query->whereDate('transaction_date', '<=', $endDate);
        }

        // Location / Warehouse filter
        $location = $request->get('location') ?? $request->get('warehouseId') ?? $request->get('warehouse_id');
        if (! empty($location) && $location !== 'Semua Lokasi') {
            if (is_numeric($location)) {
                $query->where('warehouse_id', (int) $location);
            } else {
                $query->whereHas('warehouse', function ($q) use ($location) {
                    $q->where('name', 'like', "%{$location}%");
                });
            }
        }

        // Status filter
        $status = $request->get('status');
        if (! empty($status) && $status !== 'Semua Status') {
            $dbStatus = match (strtolower($status)) {
                'lunas', 'selesai', 'completed' => 'completed',
                'draft' => 'draft',
                'dibatalkan', 'void', 'cancelled' => 'cancelled',
                default => $status,
            };
            $query->where('status', $dbStatus);
        }

        // Sorting: default newest transaction first
        $sortBy = $request->get('sortBy', 'transaction_date');
        $sortDir = strtolower($request->get('sortDir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['transaction_date', 'transaction_number', 'total_amount', 'created_at', 'status'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc');
        } else {
            $query->orderBy('transaction_date', 'desc')->orderBy('id', 'desc');
        }

        $perPage = (int) ($request->get('per_page') ?? $request->get('perPage') ?? 10);
        $perPage = max(1, min(100, $perPage));

        $sales = $query->paginate($perPage);

        return PosSaleResource::collection($sales);
    }

    /**
     * Search master pembeli (customers / employees).
     */
    public function customers(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', PosSale::class);

        $search = $request->get('search') ?? $request->get('q');
        $limit = max(5, min(50, (int) $request->get('limit', 20)));
        $customers = $this->activeEmployeeCustomers(
            is_string($search) ? $search : null,
            $limit,
        );

        return response()->json([
            'status' => 'success',
            'data' => $customers,
        ]);
    }

    /**
     * Get summary statistics for the POS OTC sales dashboard.
     */
    public function summary(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', PosSale::class);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $stats = DB::connection('legacy')->table('lgs_pengeluaran_detail as d')
                ->join('lgs_pengeluaran as p', 'd.id_lgs_pengeluaran', '=', 'p.id')
                ->join('lgs_log_stok as s', 'd.id_lgs_log_stok', '=', 's.id')
                ->where('p.flag', 'apotek_bebas')
                ->where('p.status', 1)
                ->whereNull('p.deleted_at')
                ->selectRaw('COUNT(DISTINCT p.id) as total_transactions, COALESCE(SUM(d.jumlah * s.harga_jual), 0) as total_sales')
                ->first();

            $totalSales = (float) ($stats->total_sales ?? 0);
            $totalTransactions = (int) ($stats->total_transactions ?? 0);
            $totalItemsSold = (int) DB::connection('legacy')->table('lgs_pengeluaran_detail as d')
                ->join('lgs_pengeluaran as p', 'd.id_lgs_pengeluaran', '=', 'p.id')
                ->where('p.flag', 'apotek_bebas')
                ->where('p.status', 1)
                ->whereNull('p.deleted_at')
                ->sum('d.jumlah');

            return response()->json([
                'status' => 'success',
                'data' => [
                    'total_sales' => $totalSales,
                    'total_transactions' => $totalTransactions,
                    'average_transaction_value' => $totalTransactions > 0 ? round($totalSales / $totalTransactions, 2) : 0,
                    'total_items_sold' => $totalItemsSold,
                ],
            ]);
        }

        $summary = $this->service->getSummary();

        return response()->json([
            'status' => 'success',
            'data' => $summary,
        ]);
    }

    /**
     * Get form options (locations, payment methods, customer list, etc.).
     */
    public function formOptions(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', PosSale::class);

        if (LegacyAccess::isAvailable('lgs_log_stok')) {
            $warehouses = LegacyWarehouse::orderBy('nama')->get();
            $locations = ['Semua Lokasi'];
            foreach ($warehouses as $w) {
                $locations[] = $w->name;
            }

            $paymentMethods = [
                'Semua Metode',
                'Tunai',
                'QRIS',
                'Debit BCA',
                'Debit Mandiri',
            ];

            $statuses = [
                'Semua Status',
                'Lunas',
                'Draft',
                'Dibatalkan',
            ];

            $customerTypes = [
                'Umum',
                'Staf RS',
                'Pasien',
            ];

            $stocks = LegacyStockLog::with(['warehouse', 'fakturDetail.medicine.unit'])
                ->where('qty', '>', 0)
                ->limit(50)
                ->get();

            $otcMedicines = [];
            $seenMedicines = [];
            foreach ($stocks as $s) {
                $med = $s->medicine;
                if (! $med) continue;
                if (isset($seenMedicines[$s->medicine_id])) continue;
                $seenMedicines[$s->medicine_id] = true;

                $otcMedicines[] = [
                    'id' => $med->id,
                    'warehouseStockId' => $s->id,
                    'name' => $med->name,
                    'category' => 'Obat Bebas',
                    'price' => (float) $s->selling_price,
                    'unit' => $med->unit?->name ?? 'Pcs',
                    'availableStock' => (float) $s->qty,
                    'batchNumber' => $s->batch_number,
                    'expiredDate' => $s->expired_date,
                ];
            }

            return response()->json([
                'status' => 'success',
                'data' => [
                    'locations' => $locations,
                    'paymentMethods' => $paymentMethods,
                    'statuses' => $statuses,
                    'customerTypes' => $customerTypes,
                    'customers' => [],
                    'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'name' => $w->name, 'code' => $w->code]),
                    'otcMedicines' => $otcMedicines,
                ],
            ]);
        }

        $warehouses = Warehouse::orderBy('name')->get();
        $locations = ['Semua Lokasi'];
        foreach ($warehouses as $w) {
            $locations[] = $w->name;
        }

        $paymentMethods = [
            'Semua Metode',
            'Tunai',
            'QRIS',
            'Debit BCA',
            'Debit Mandiri',
        ];

        $statuses = [
            'Semua Status',
            'Lunas',
            'Draft',
            'Dibatalkan',
        ];

        $customerTypes = [
            'Umum',
            'Staf RS',
            'Pasien',
        ];

        // Fetch master pembeli sample
        $customers = $this->activeEmployeeCustomers(null, 50);

        // Fetch top OTC medicines / stocks for convenient selection
        $stocks = WarehouseStock::with(['medicine.unit', 'medicine.category', 'warehouse'])
            ->where('quantity', '>', 0)
            ->limit(50)
            ->get();

        $otcMedicines = [];
        $seenMedicines = [];
        foreach ($stocks as $s) {
            if (! $s->medicine) continue;
            if (isset($seenMedicines[$s->medicine_id])) continue;
            $seenMedicines[$s->medicine_id] = true;

            $otcMedicines[] = [
                'id' => $s->medicine->id,
                'warehouseStockId' => $s->id,
                'name' => $s->medicine->name,
                'category' => $s->medicine->category?->name ?? 'Obat Bebas',
                'price' => (float) ($s->selling_price > 0 ? $s->selling_price : ($s->medicine->selling_price_per_unit ?? 10000)),
                'unit' => $s->medicine->unit?->name ?? 'Pcs',
                'availableStock' => (float) $s->quantity,
                'batchNumber' => $s->batch_number,
                'expiredDate' => $s->expired_date ? $s->expired_date->format('Y-m-d') : null,
            ];
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'locations' => $locations,
                'paymentMethods' => $paymentMethods,
                'statuses' => $statuses,
                'customerTypes' => $customerTypes,
                'customers' => $customers,
                'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'name' => $w->name, 'code' => $w->code]),
                'otcMedicines' => $otcMedicines,
            ],
        ]);
    }

    /**
     * Ambil daftar pegawai aktif sebagai kandidat pembeli pada endpoint POS.
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, name: string, code: ?string}>
     */
    private function activeEmployeeCustomers(?string $search, int $limit)
    {
        $query = Employee::query()
            ->where('ref_pegawai.status', ActiveFlag::Active->value)
            ->leftJoin('master_person_index as mpi', 'ref_pegawai.id_mpi', '=', 'mpi.id')
            ->select(['ref_pegawai.id', 'ref_pegawai.nip', 'mpi.nama as person_name'])
            ->whereNotNull('mpi.nama')
            ->where('mpi.nama', '!=', '');

        if ($search !== null && trim($search) !== '') {
            $query->search(trim($search));
        }

        return $query
            ->orderBy('mpi.nama')
            ->limit($limit)
            ->get()
            ->map(static fn (Employee $employee): array => [
                'id' => (int) $employee->id,
                'name' => (string) $employee->getAttribute('person_name'),
                'code' => $employee->nip,
            ])
            ->values();
    }

    /**
     * Store a newly created POS OTC sale header in storage.
     */
    public function store(StorePosSaleRequest $request): JsonResponse
    {
        Gate::authorize('create', PosSale::class);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $validated = $request->validated();
            $legacyUserId = $request->user()?->getLegacyUserId() ?? 1;
            $rawItems = is_array($request->input('items')) ? array_values($request->input('items')) : [];
            $defaultWarehouseId = $request->input('warehouse_id');
            if (! is_numeric($defaultWarehouseId) && is_numeric($request->input('location'))) {
                $defaultWarehouseId = $request->input('location');
            }
            $defaultWarehouseId = is_numeric($defaultWarehouseId) && (int) $defaultWarehouseId > 0
                ? (int) $defaultWarehouseId
                : null;

            $sale = DB::connection('legacy')->transaction(function () use (
                $validated,
                $legacyUserId,
                $request,
                $rawItems,
                $defaultWarehouseId
            ) {
                $isDraft = filter_var($request->input('is_draft', $request->input('isDraft', false)), FILTER_VALIDATE_BOOLEAN);
                $saleDate = $validated['transaction_date'] ?? date('Y-m-d');
                $customerName = $validated['customer_name'] ?? 'Pasien Umum';
                $paymentMethod = $validated['payment_method'] ?? 'Tunai';

                $legacySale = LegacyGoodsIssue::create([
                    'tanggal' => $saleDate,
                    'id_pegawai' => $validated['cashier_id'] ?? 1,
                    'pembeli' => $customerName,
                    'flag' => 'apotek_bebas',
                    'cara_bayar' => strtolower($paymentMethod) === 'non tunai' ? 'non tunai' : 'tunai',
                    'status_lunas' => $isDraft ? 'belum bayar' : 'sudah bayar',
                    'id_user' => $legacyUserId,
                    'status' => 1,
                    'kode_billing' => $validated['transaction_number'] ?? null,
                ]);

                $this->createValidatedLegacySaleItems(
                    $legacySale,
                    $validated['items'] ?? [],
                    $rawItems,
                    $defaultWarehouseId,
                    $isDraft,
                    $legacyUserId,
                    $saleDate
                );

                return $legacySale;
            });

            return (new PosSaleResource($sale->load(['employee', 'items.stockLog.warehouse', 'items.stockLog.fakturDetail.medicine.unit'])))
                ->response()
                ->setStatusCode(201);
        }

        $isDraft = filter_var($request->input('is_draft', $request->input('isDraft', false)), FILTER_VALIDATE_BOOLEAN);
        $userId = $request->user()?->id ?? 1;

        $sale = $this->service->createSale($request->validated(), $userId, $isDraft);

        return (new PosSaleResource($sale))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified POS sale with detail items.
     */
    public function show($posSale): PosSaleResource
    {
        $id = $posSale instanceof PosSale ? $posSale->id : ($posSale instanceof LegacyGoodsIssue ? $posSale->id : $posSale);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $legacy = LegacyGoodsIssue::posSale()->with([
                'employee',
                'items.stockLog.warehouse',
                'items.stockLog.fakturDetail.medicine.unit',
            ])->find($id);

            if ($legacy) {
                return new PosSaleResource($legacy);
            }
        }

        $local = PosSale::with([
            'warehouse',
            'customer',
            'cashier',
            'canceller',
            'items.medicine.unit',
            'items.medicine.category',
            'items.warehouseStock.warehouse',
        ])->findOrFail($id);

        Gate::authorize('view', $local);

        return new PosSaleResource($local);
    }

    /**
     * Update the specified sale header (or draft) in storage.
     */
    public function update(UpdatePosSaleRequest $request, $posSale): PosSaleResource
    {
        $id = $posSale instanceof PosSale ? $posSale->id : ($posSale instanceof LegacyGoodsIssue ? $posSale->id : $posSale);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $validated = $request->validated();
            $legacyUserId = $request->user()?->getLegacyUserId() ?? 1;
            $rawItems = is_array($request->input('items')) ? array_values($request->input('items')) : [];
            $defaultWarehouseId = $request->input('warehouse_id');
            if (! is_numeric($defaultWarehouseId) && is_numeric($request->input('location'))) {
                $defaultWarehouseId = $request->input('location');
            }
            $defaultWarehouseId = is_numeric($defaultWarehouseId) && (int) $defaultWarehouseId > 0
                ? (int) $defaultWarehouseId
                : null;
            $hasItemsPayload = $request->has('items') && is_array($request->input('items'));

            $legacy = DB::connection('legacy')->transaction(function () use (
                $id,
                $validated,
                $legacyUserId,
                $rawItems,
                $defaultWarehouseId,
                $hasItemsPayload
            ) {
                $legacy = LegacyGoodsIssue::posSale()->lockForUpdate()->findOrFail($id);

                if ((int) $legacy->getRawOriginal('status') !== 1) {
                    abort(403, 'Transaksi yang sudah dibatalkan tidak dapat diubah.');
                }

                $wasDraft = $legacy->status === 'draft';
                $targetIsDraft = $validated['is_draft'] ?? true;
                $shouldFinalizeDraft = $wasDraft && ! $targetIsDraft;

                $headerUpdate = [
                    'tanggal' => $validated['transaction_date'] ?? $legacy->tanggal,
                    'pembeli' => $validated['customer_name'] ?? $legacy->pembeli,
                    'id_user' => $legacyUserId,
                ];

                if (! empty($validated['payment_method'])) {
                    $headerUpdate['cara_bayar'] = strtolower($validated['payment_method']) === 'non tunai' ? 'non tunai' : 'tunai';
                }

                $txDate = $validated['transaction_date'] ?? $legacy->tanggal;

                if ($wasDraft && $hasItemsPayload) {
                    $headerUpdate['status_lunas'] = $targetIsDraft ? 'belum bayar' : 'sudah bayar';
                    $legacy->update($headerUpdate);

                    $this->restoreLegacyPosSaleItemsStock($legacy);
                    $legacy->items()->delete();

                    $this->createValidatedLegacySaleItems(
                        $legacy,
                        $validated['items'] ?? [],
                        $rawItems,
                        $defaultWarehouseId,
                        $targetIsDraft,
                        $legacyUserId,
                        $txDate
                    );
                } elseif ($shouldFinalizeDraft) {
                    $this->finalizeLegacySaleItems($legacy, $txDate, $legacyUserId);

                    $headerUpdate['status_lunas'] = 'sudah bayar';
                    $legacy->update($headerUpdate);
                } else {
                    if (! empty($validated['transaction_date'])) {
                        $this->assertExistingLegacySaleItemsNotExpired($legacy->id, $txDate);
                    }

                    $legacy->update($headerUpdate);
                }

                return $legacy;
            });

            return new PosSaleResource($legacy->load(['employee', 'items.stockLog.warehouse', 'items.stockLog.fakturDetail.medicine.unit']));
        }

        $local = PosSale::findOrFail($id);
        Gate::authorize('update', $local);

        $userId = $request->user()?->id ?? 1;

        // If items are provided in update draft request, updateDraft
        if ($local->isDraft() && $request->has('items')) {
            $updated = $this->service->updateDraft($local, $request->validated(), $userId);
        } else {
            // Otherwise, update header info (Tanggal, Pembeli, etc.)
            $updated = $this->service->updateHeader($local, $request->validated(), $userId);
        }

        return new PosSaleResource($updated);
    }

    /**
     * Add single item to sale detail.
     */
    public function addItem(Request $request, $posSale): JsonResponse
    {
        $id = $posSale instanceof PosSale ? $posSale->id : ($posSale instanceof LegacyGoodsIssue ? $posSale->id : $posSale);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $request->validate([
                'medicine_id' => ['required_without_all:warehouse_stock_id,stock_id', 'nullable', 'integer'],
                'quantity' => ['required', 'numeric', 'min:0.01'],
                'warehouse_stock_id' => ['nullable', 'integer'],
                'stock_id' => ['nullable', 'integer'],
                'warehouse_id' => ['nullable', 'integer'],
                'batch_number' => ['nullable', 'string', 'max:100'],
            ]);

            $legacyUserId = $request->user()?->getLegacyUserId() ?? 1;
            $qty = (float) $request->input('quantity');
            $criteria = [
                'stock_id' => $request->input('warehouse_stock_id')
                    ?? $request->input('warehouseStockId')
                    ?? $request->input('stock_id')
                    ?? $request->input('stockId'),
                'medicine_id' => $request->input('medicine_id') ?? $request->input('medicineId'),
                'warehouse_id' => $request->input('warehouse_id') ?? $request->input('warehouseId'),
                'batch_number' => $request->input('batch_number') ?? $request->input('batchNumber'),
            ];

            $item = DB::connection('legacy')->transaction(function () use ($id, $criteria, $qty, $legacyUserId) {
                $legacy = LegacyGoodsIssue::posSale()->lockForUpdate()->findOrFail($id);

                if ((int) $legacy->getRawOriginal('status') !== 1) {
                    abort(403, 'Transaksi yang sudah dibatalkan tidak dapat ditambahkan item.');
                }

                $reservedByStock = $this->collectLegacyUndeductedReservations($legacy->id);
                $stock = $this->resolveAndValidateLegacyStock($criteria, $qty, $legacy->tanggal, '', $reservedByStock);

                $stock->qty = round((float) $stock->qty - $qty, 4);
                $stock->save();

                return LegacyGoodsIssueItem::create([
                    'id_lgs_pengeluaran' => $legacy->id,
                    'id_lgs_log_stok' => $stock->id,
                    'jumlah' => $qty,
                    'status_lunas' => 'sudah bayar',
                    'id_user' => $legacyUserId,
                    'status' => 1,
                ]);
            });

            return (new PosSaleItemResource($item))
                ->response()
                ->setStatusCode(201);
        }

        $local = PosSale::findOrFail($id);
        Gate::authorize('update', $local);

        $request->validate([
            'medicine_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'warehouse_id' => ['nullable', 'integer'],
            'stock_id' => ['nullable', 'integer'],
            'warehouse_stock_id' => ['nullable', 'integer'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'medicine_id.required' => 'Nama sediaan obat wajib dipilih.',
            'quantity.required' => 'Jumlah sediaan harus diisi.',
            'quantity.min' => 'Jumlah sediaan harus lebih besar dari 0.',
        ]);

        $userId = $request->user()?->id ?? 1;
        $item = $this->service->addItem($local, $request->all(), $userId);

        return (new PosSaleItemResource($item))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update single item in sale detail.
     */
    public function updateItem(Request $request, $posSale, $item): JsonResponse
    {
        $id = $posSale instanceof PosSale ? $posSale->id : ($posSale instanceof LegacyGoodsIssue ? $posSale->id : $posSale);
        $itemId = $item instanceof PosSaleItem ? $item->id : ($item instanceof LegacyGoodsIssueItem ? $item->id : $item);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $request->validate([
                'quantity' => ['required', 'numeric', 'min:0.01'],
            ]);

            $legacyUserId = $request->user()?->getLegacyUserId() ?? 1;
            $newQty = (float) $request->input('quantity');

            $updated = DB::connection('legacy')->transaction(function () use ($id, $itemId, $newQty, $legacyUserId) {
                $legacy = LegacyGoodsIssue::posSale()->lockForUpdate()->findOrFail($id);
                if ((int) $legacy->getRawOriginal('status') !== 1) {
                    abort(403, 'Transaksi yang sudah dibatalkan tidak dapat diubah.');
                }

                $detail = LegacyGoodsIssueItem::where('id_lgs_pengeluaran', $legacy->id)
                    ->lockForUpdate()
                    ->findOrFail($itemId);
                $diff = $newQty - (float) $detail->jumlah;
                $wasStockDeducted = (int) $detail->getRawOriginal('status') === 1;
                $reservedByStock = $this->collectLegacyUndeductedReservations($legacy->id, $detail->id);

                if ($wasStockDeducted) {
                    if ($diff > 0.0001) {
                        $stock = $this->resolveAndValidateLegacyStock([
                            'stock_id' => $detail->id_lgs_log_stok ?: null,
                        ], $diff, $legacy->tanggal, '', $reservedByStock);

                        $stock->qty = round((float) $stock->qty - $diff, 4);
                        $stock->save();
                    } elseif ($diff < -0.0001 && $detail->id_lgs_log_stok) {
                        $stock = LegacyStockLog::lockForUpdate()->find($detail->id_lgs_log_stok);
                        if ($stock) {
                            $stock->qty = round((float) $stock->qty - $diff, 4);
                            $stock->save();
                        }
                    }
                } elseif ($diff > 0.0001 && $detail->id_lgs_log_stok) {
                    $this->resolveAndValidateLegacyStock([
                        'stock_id' => $detail->id_lgs_log_stok,
                    ], $newQty, $legacy->tanggal, '', $reservedByStock);
                }

                $detail->update([
                    'jumlah' => $newQty,
                    'id_user' => $legacyUserId,
                ]);

                return $detail;
            });

            return (new PosSaleItemResource($updated))
                ->response()
                ->setStatusCode(200);
        }

        $local = PosSale::findOrFail($id);
        $localItem = PosSaleItem::findOrFail($itemId);
        Gate::authorize('update', $local);

        $request->validate([
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'quantity.required' => 'Jumlah sediaan harus diisi.',
            'quantity.min' => 'Jumlah sediaan harus lebih besar dari 0.',
        ]);

        $userId = $request->user()?->id ?? 1;
        $updated = $this->service->updateItem($local, $localItem, $request->all(), $userId);

        return (new PosSaleItemResource($updated))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Delete single item from sale detail.
     */
    public function deleteItem(Request $request, $posSale, $item): JsonResponse
    {
        $id = $posSale instanceof PosSale ? $posSale->id : ($posSale instanceof LegacyGoodsIssue ? $posSale->id : $posSale);
        $itemId = $item instanceof PosSaleItem ? $item->id : ($item instanceof LegacyGoodsIssueItem ? $item->id : $item);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            DB::connection('legacy')->transaction(function () use ($id, $itemId) {
                $legacy = LegacyGoodsIssue::posSale()->lockForUpdate()->findOrFail($id);
                if ((int) $legacy->getRawOriginal('status') !== 1) {
                    abort(403, 'Transaksi yang sudah dibatalkan tidak dapat diubah.');
                }

                $detail = LegacyGoodsIssueItem::where('id_lgs_pengeluaran', $legacy->id)
                    ->lockForUpdate()
                    ->findOrFail($itemId);

                if ((int) $detail->getRawOriginal('status') === 1 && $detail->id_lgs_log_stok) {
                    $stock = LegacyStockLog::lockForUpdate()->find($detail->id_lgs_log_stok);
                    if ($stock) {
                        $stock->qty += (float) $detail->jumlah;
                        $stock->save();
                    }
                }
                $detail->delete();
            });

            return response()->json([
                'status' => 'success',
                'message' => 'Detail sediaan berhasil dihapus dari transaksi.',
            ]);
        }

        $local = PosSale::findOrFail($id);
        $localItem = PosSaleItem::findOrFail($itemId);
        Gate::authorize('update', $local);

        $userId = $request->user()?->id ?? 1;
        $this->service->deleteItem($local, $localItem, $userId);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail sediaan berhasil dihapus dari transaksi.',
        ]);
    }

    /**
     * Collect reserved (not-yet-deducted) item quantities keyed by lgs_log_stok id.
     */
    protected function collectLegacyUndeductedReservations(int $legacySaleId, ?int $excludeItemId = null): array
    {
        $reservedByStock = [];
        $items = LegacyGoodsIssueItem::where('id_lgs_pengeluaran', $legacySaleId)
            ->lockForUpdate()
            ->get();

        foreach ($items as $item) {
            if ($excludeItemId !== null && (int) $item->id === $excludeItemId) {
                continue;
            }
            if ((int) $item->getRawOriginal('status') !== 0 || ! $item->id_lgs_log_stok) {
                continue;
            }
            $stockId = (int) $item->id_lgs_log_stok;
            $reservedByStock[$stockId] = ($reservedByStock[$stockId] ?? 0.0) + (float) $item->jumlah;
        }

        return $reservedByStock;
    }

    /**
     * Validate and create legacy POS sale items, deducting stock immediately for non-draft sales.
     *
     * @throws ValidationException
     */
    protected function createValidatedLegacySaleItems(
        LegacyGoodsIssue $legacySale,
        array $items,
        array $rawItems,
        ?int $defaultWarehouseId,
        bool $isDraft,
        int $legacyUserId,
        mixed $transactionDate = null
    ): void {
        $reservedByStock = [];
        $txDate = $transactionDate ?? $legacySale->tanggal;

        foreach (array_values($items) as $idx => $item) {
            $rawItem = $rawItems[$idx] ?? [];
            $qty = (float) ($item['quantity'] ?? 0);
            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    "items.{$idx}.quantity" => ['Jumlah sediaan harus lebih besar dari 0.'],
                ]);
            }

            $itemWarehouseId = $rawItem['warehouse_id'] ?? $rawItem['warehouseId'] ?? $defaultWarehouseId;
            $warehouseId = is_numeric($itemWarehouseId) && (int) $itemWarehouseId > 0
                ? (int) $itemWarehouseId
                : null;

            $stock = $this->resolveAndValidateLegacyStock([
                'stock_id' => $item['warehouse_stock_id'] ?? $item['warehouseStockId'] ?? $rawItem['stock_id'] ?? $rawItem['stockId'] ?? null,
                'medicine_id' => $item['medicine_id'] ?? $rawItem['medicine_id'] ?? $rawItem['medicineId'] ?? null,
                'warehouse_id' => $warehouseId,
                'batch_number' => $item['batch_number'] ?? $rawItem['batch_number'] ?? $rawItem['batchNumber'] ?? null,
            ], $qty, $txDate, "items.{$idx}.", $isDraft ? $reservedByStock : []);

            LegacyGoodsIssueItem::create([
                'id_lgs_pengeluaran' => $legacySale->id,
                'id_lgs_log_stok' => $stock->id,
                'jumlah' => $qty,
                'status_lunas' => $isDraft ? 'belum bayar' : 'sudah bayar',
                'id_user' => $legacyUserId,
                'status' => $isDraft ? 0 : 1,
            ]);

            if ($isDraft) {
                $reservedByStock[$stock->id] = ($reservedByStock[$stock->id] ?? 0.0) + $qty;
            } else {
                $stock->qty = round((float) $stock->qty - $qty, 4);
                $stock->save();
            }
        }
    }

    /**
     * Lock and validate a legacy lgs_log_stok row (warehouse, batch, expiry vs transaction date, and balance) before deducting or reserving stock.
     *
     * @throws ValidationException
     */
    protected function resolveAndValidateLegacyStock(
        array $criteria,
        float $requiredQty,
        mixed $transactionDate = null,
        string $errorPrefix = '',
        array $reservedByStock = []
    ): LegacyStockLog {
        $stockId = ! empty($criteria['stock_id']) ? (int) $criteria['stock_id'] : null;
        $warehouseId = ! empty($criteria['warehouse_id']) && is_numeric($criteria['warehouse_id']) && (int) $criteria['warehouse_id'] > 0
            ? (int) $criteria['warehouse_id']
            : null;
        $medicineId = ! empty($criteria['medicine_id']) ? (int) $criteria['medicine_id'] : null;
        $batchNumber = isset($criteria['batch_number']) ? trim((string) $criteria['batch_number']) : '';
        $txDateStr = $this->normalizeLegacyDate($transactionDate);

        $stock = null;
        if ($stockId) {
            $stock = $this->lockLegacyStockById($stockId, $errorPrefix);

            if ($warehouseId && (int) $stock->id_gudang !== $warehouseId) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}warehouse_stock_id" => ['Stok terpilih bukan milik gudang yang dipilih.'],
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

            $nonExpiredQuery = (clone $stockQuery)->whereHas('fakturDetail', function ($q) use ($txDateStr) {
                $q->whereNull('ed')
                    ->orWhere('ed', '')
                    ->orWhere('ed', '0000-00-00')
                    ->orWhere('ed', '>=', $txDateStr);
            });

            $stock = (clone $nonExpiredQuery)->where('qty', '>', 0)->orderByDesc('qty')->orderBy('id')->first()
                ?? (clone $stockQuery)->where('qty', '>', 0)->orderBy('id')->first()
                ?? (clone $stockQuery)->orderBy('id')->first();

            if (! $stock) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}medicine_id" => ['Stok sediaan tidak ditemukan.'],
                ]);
            }
        }

        if (! $stock->fakturDetail) {
            throw ValidationException::withMessages([
                "{$errorPrefix}warehouse_stock_id" => ['Data detail batch stok tidak valid.'],
            ]);
        }

        $this->assertLegacyStockNotExpired(
            $stock,
            $txDateStr,
            $stockId ? 'warehouse_stock_id' : 'medicine_id',
            $errorPrefix
        );

        $alreadyReserved = (float) ($reservedByStock[$stock->id] ?? 0.0);
        $totalNeeded = $alreadyReserved + $requiredQty;
        if (((float) $stock->qty + 0.00001) < $totalNeeded) {
            $medicineName = $stock->fakturDetail->medicine?->name ?? 'Sediaan';
            throw ValidationException::withMessages([
                "{$errorPrefix}quantity" => ["Stok tidak mencukupi untuk {$medicineName}. Tersedia: {$stock->qty}, diminta: {$totalNeeded}."],
            ]);
        }

        return $stock;
    }

    /**
     * Normalize a transaction date string to YYYY-MM-DD, falling back to today.
     */
    protected function normalizeLegacyDate(mixed $date): string
    {
        if (empty($date)) {
            return Carbon::today()->toDateString();
        }

        try {
            return Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            return Carbon::today()->toDateString();
        }
    }

    /**
     * Validate expiry of every legacy POS sale item at finalization, deducting stock only for undeducted items.
     *
     * @throws ValidationException
     */
    protected function finalizeLegacySaleItems(
        LegacyGoodsIssue $legacy,
        mixed $txDate,
        int $legacyUserId
    ): void {
        $txDateStr = $this->normalizeLegacyDate($txDate);
        $itemsToFinalize = LegacyGoodsIssueItem::where('id_lgs_pengeluaran', $legacy->id)
            ->lockForUpdate()
            ->get();

        foreach ($itemsToFinalize as $existingItem) {
            if ((int) $existingItem->getRawOriginal('status') === 1) {
                $stock = $this->lockLegacyStockById(
                    ! empty($existingItem->id_lgs_log_stok) ? (int) $existingItem->id_lgs_log_stok : null
                );
                $this->assertLegacyStockNotExpired($stock, $txDateStr, 'warehouse_stock_id');

                $existingItem->update([
                    'status_lunas' => 'sudah bayar',
                    'id_user' => $legacyUserId,
                ]);

                continue;
            }

            $qty = (float) $existingItem->jumlah;
            $stock = $this->resolveAndValidateLegacyStock([
                'stock_id' => $existingItem->id_lgs_log_stok ?: null,
            ], $qty, $txDateStr);

            $stock->qty = round((float) $stock->qty - $qty, 4);
            $stock->save();

            $existingItem->update([
                'id_lgs_log_stok' => $stock->id,
                'status' => 1,
                'status_lunas' => 'sudah bayar',
                'id_user' => $legacyUserId,
            ]);
        }
    }

    /**
     * Lock and validate a legacy stock row by id, ensuring its batch detail exists.
     *
     * @throws ValidationException
     */
    protected function lockLegacyStockById(?int $stockId, string $errorPrefix = ''): LegacyStockLog
    {
        $stock = $stockId
            ? LegacyStockLog::with(['fakturDetail.medicine', 'warehouse'])->lockForUpdate()->find($stockId)
            : null;

        if (! $stock) {
            throw ValidationException::withMessages([
                "{$errorPrefix}warehouse_stock_id" => ['Data persediaan stok tidak ditemukan.'],
            ]);
        }

        if (! $stock->fakturDetail) {
            throw ValidationException::withMessages([
                "{$errorPrefix}warehouse_stock_id" => ['Data detail batch stok tidak valid.'],
            ]);
        }

        return $stock;
    }

    /**
     * Validate expiry against a transaction date for all existing items of a legacy POS sale without altering stock.
     *
     * @throws ValidationException
     */
    protected function assertExistingLegacySaleItemsNotExpired(int $legacySaleId, mixed $txDate): void
    {
        $txDateStr = $this->normalizeLegacyDate($txDate);
        $items = LegacyGoodsIssueItem::where('id_lgs_pengeluaran', $legacySaleId)
            ->lockForUpdate()
            ->get();

        foreach ($items as $existingItem) {
            $stock = $this->lockLegacyStockById(
                ! empty($existingItem->id_lgs_log_stok) ? (int) $existingItem->id_lgs_log_stok : null
            );
            $this->assertLegacyStockNotExpired($stock, $txDateStr, 'warehouse_stock_id');
        }
    }

    /**
     * Reject expired legacy stock batches relative to the sale transaction date.
     *
     * @throws ValidationException
     */
    protected function assertLegacyStockNotExpired(
        LegacyStockLog $stock,
        string $txDateStr,
        string $errorField = 'warehouse_stock_id',
        string $errorPrefix = ''
    ): void {
        $ed = $stock->fakturDetail?->ed;
        if (empty($ed) || str_starts_with((string) $ed, '0000-00-00')) {
            return;
        }

        try {
            $expDateStr = Carbon::parse($ed)->toDateString();
        } catch (\Throwable) {
            return;
        }

        if ($expDateStr < $txDateStr) {
            $formattedExp = Carbon::parse($ed)->format('d-m-Y');
            $medicineName = $stock->fakturDetail?->medicine?->name ?? 'Sediaan';
            $batchLabel = $stock->fakturDetail?->batch ?: '-';

            throw ValidationException::withMessages([
                "{$errorPrefix}{$errorField}" => [
                    "Sediaan {$medicineName} (Batch: {$batchLabel}) sudah kedaluwarsa pada {$formattedExp} dan tidak dapat dijual.",
                ],
            ]);
        }
    }

    /**
     * Restore stock once for every active legacy item and mark it as restored.
     */
    protected function restoreLegacyPosSaleItemsStock(LegacyGoodsIssue $legacy): void
    {
        $items = LegacyGoodsIssueItem::where('id_lgs_pengeluaran', $legacy->id)
            ->lockForUpdate()
            ->get();

        foreach ($items as $item) {
            if ((int) $item->getRawOriginal('status') !== 1) {
                continue;
            }

            if ($item->id_lgs_log_stok) {
                $stock = LegacyStockLog::lockForUpdate()->find($item->id_lgs_log_stok);
                if ($stock) {
                    $stock->qty = round((float) $stock->qty + (float) $item->jumlah, 4);
                    $stock->save();
                }
            }

            $item->update(['status' => 0]);
        }
    }

    /**
     * Void / Cancel a completed or draft POS sale.
     */
    public function cancel(CancelPosSaleRequest $request, $posSale): PosSaleResource
    {
        $id = $posSale instanceof PosSale ? $posSale->id : ($posSale instanceof LegacyGoodsIssue ? $posSale->id : $posSale);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $legacy = DB::connection('legacy')->transaction(function () use ($id) {
                $legacy = LegacyGoodsIssue::posSale()->with('items')->lockForUpdate()->findOrFail($id);

                if ((int) $legacy->getRawOriginal('status') !== 1) {
                    abort(403, 'Transaksi ini sudah berstatus dibatalkan.');
                }

                $legacy->update(['status' => 0]);
                $this->restoreLegacyPosSaleItemsStock($legacy);

                return $legacy;
            });

            return new PosSaleResource($legacy->load(['employee', 'items.stockLog.warehouse', 'items.stockLog.fakturDetail.medicine.unit']));
        }

        $local = PosSale::findOrFail($id);
        Gate::authorize('cancel', $local);

        $reason = $request->input('reason');
        $userId = $request->user()?->id ?? 1;

        $cancelled = $this->service->cancelSale($local, $reason, $userId);

        return new PosSaleResource($cancelled);
    }

    /**
     * Remove sale and restore stock.
     */
    public function destroy($posSale): JsonResponse
    {
        $id = $posSale instanceof PosSale ? $posSale->id : ($posSale instanceof LegacyGoodsIssue ? $posSale->id : $posSale);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            DB::connection('legacy')->transaction(function () use ($id) {
                $legacy = LegacyGoodsIssue::posSale()->with('items')->lockForUpdate()->findOrFail($id);

                if ((int) $legacy->getRawOriginal('status') === 1) {
                    $this->restoreLegacyPosSaleItemsStock($legacy);
                }

                $legacy->items()->delete();
                $legacy->delete();
            });

            return response()->json([
                'status' => 'success',
                'message' => 'Data penjualan bebas berhasil dihapus.',
            ]);
        }

        $local = PosSale::findOrFail($id);
        Gate::authorize('delete', $local);

        $userId = request()->user()?->id ?? 1;
        $this->service->deleteSaleWithStockRestore($local, $userId);

        return response()->json([
            'status' => 'success',
            'message' => 'Data penjualan bebas berhasil dihapus.',
        ]);
    }

    /**
     * Export POS sales to CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', PosSale::class);

        if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
            $query = LegacyGoodsIssue::posSale()->with([
                'employee',
                'items.stockLog.warehouse',
                'items.stockLog.fakturDetail.medicine.unit',
            ])->orderByDesc('tanggal')->orderByDesc('id');

            $filename = 'Daftar_Penjualan_Bebas_' . now()->format('Ymd_His') . '.csv';

            $headers = [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Pragma' => 'no-cache',
                'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
                'Expires' => '0',
            ];

            return response()->stream(function () use ($query) {
                $handle = fopen('php://output', 'w');
                fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM

                fputcsv($handle, [
                    'No.',
                    'No. Transaksi',
                    'Tanggal',
                    'Pembeli',
                    'Jml Item',
                    'Total Bayar',
                    'Status',
                    'Gudang',
                ]);

                $idx = 1;
                $query->chunk(100, function ($sales) use ($handle, &$idx) {
                    foreach ($sales as $sale) {
                        $status = match ($sale->status) {
                            'completed' => 'Lunas',
                            'cancelled' => 'Dibatalkan',
                            default => 'Draft',
                        };

                        fputcsv($handle, [
                            $idx++,
                            $sale->transaction_number,
                            $sale->tanggal ? Carbon::parse($sale->tanggal)->format('d-m-Y') : '-',
                            $sale->customer_name,
                            $sale->items->count(),
                            $sale->total,
                            $status,
                            $sale->warehouse_name ?? 'Gudang Utama',
                        ]);
                    }
                });

                fclose($handle);
            }, 200, $headers);
        }

        $query = PosSale::with(['warehouse', 'customer', 'cashier', 'items'])
            ->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc');

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%");
            });
        }
        if ($startDate = $request->get('startDate')) {
            $query->whereDate('transaction_date', '>=', $startDate);
        }
        if ($endDate = $request->get('endDate')) {
            $query->whereDate('transaction_date', '<=', $endDate);
        }

        $filename = 'Daftar_Penjualan_Bebas_' . now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($query) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM

            fputcsv($handle, [
                'No.',
                'No. Transaksi',
                'Tanggal',
                'Pembeli',
                'Jml Item',
                'Total Bayar',
                'Status',
                'Gudang',
            ]);

            $idx = 1;
            $query->chunk(100, function ($sales) use ($handle, &$idx) {
                foreach ($sales as $sale) {
                    $status = match ($sale->status) {
                        'completed' => 'Lunas',
                        'cancelled' => 'Dibatalkan',
                        'draft' => 'Draft',
                        default => $sale->status,
                    };

                    fputcsv($handle, [
                        $idx++,
                        $sale->transaction_number,
                        $sale->transaction_date ? $sale->transaction_date->format('d-m-Y') : '-',
                        $sale->customer?->name ?? $sale->customer_name,
                        $sale->items->count(),
                        $sale->total_amount,
                        $status,
                        $sale->warehouse?->name ?? '-',
                    ]);
                }
            });

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }
}
