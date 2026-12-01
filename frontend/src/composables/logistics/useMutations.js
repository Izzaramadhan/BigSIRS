import { ref, reactive, computed } from 'vue';
import mutationsService from '@/services/logistics/mutations.service';
import { useCrudResource } from '@/composables/core/useCrudResource';
import { normalizeApiError } from '@/utils/http-error';
import {
  PER_PAGE_OPTIONS,
  createDefaultMutationFilters
} from '@/views/logistics/components/mutation.helpers';
import {
  createLaravelMetaBridge,
  downloadCsvBlob,
  extractLookupArray,
  toCrudActionResult,
  toLaravelPaginationInfo
} from './logisticsCrud.helpers';

export function useMutations() {
  const warehouses = ref([]);
  const medicines = ref([]);

  const warehouseLoading = ref(false);
  const exporting = ref(false);

  const warehouseError = ref('');
  const summaryError = ref('');

  let latestSummaryRequest = 0;

  const filters = reactive(createDefaultMutationFilters());
  const appliedFilters = reactive(createDefaultMutationFilters());

  const summary = ref({
    totalTransactions: '0 Transaksi',
    totalCount: 0,
    estimatedValue: 'Rp0',
    topSource: '-',
    topSourceCount: '0 Transaksi',
    topSourceSubtitle: 'Belum ada mutasi keluar',
    topTarget: '-',
    topTargetCount: '0 Transaksi',
    topTargetSubtitle: 'Belum ada mutasi masuk',
    integrity: 'Belum Tersedia',
    integrityBadge: 'Belum Tersedia',
    integritySubtitle: 'Menunggu ringkasan mutasi',
    integrityAvailable: null
  });

  const buildMutationQueryParams = () => ({
    page: crud.meta.page,
    per_page: crud.meta.perPage,
    search: appliedFilters.keyword?.trim() || undefined,
    start_date: appliedFilters.startDate || undefined,
    end_date: appliedFilters.endDate || undefined,
    source_warehouse_id: appliedFilters.sourceWarehouseId || undefined,
    target_warehouse_id: appliedFilters.targetWarehouseId || undefined
  });

  const crudService = {
    list: (params) => mutationsService.list(params),
    create: (payload) => mutationsService.create(payload)
  };

  const crud = useCrudResource(crudService, {
    label: 'mutasi',
    strictMeta: true,
    clearOnError: true,
    guardInFlight: true,
    buildParams: () => buildMutationQueryParams()
  });

  const mutations = crud.items;
  const loading = crud.loading;
  const submitting = crud.saving;
  const refreshError = crud.refreshError;
  const error = computed({
    get: () => crud.loadError.value || null,
    set: (val) => {
      crud.loadError.value = val ? String(val) : '';
    }
  });

  const pagination = createLaravelMetaBridge(crud.meta);
  const paginationInfo = computed(() => toLaravelPaginationInfo(crud.meta));

  const hasActiveFilters = computed(() =>
    Boolean(
      appliedFilters.startDate ||
        appliedFilters.endDate ||
        appliedFilters.sourceWarehouseId ||
        appliedFilters.targetWarehouseId ||
        (appliedFilters.keyword && appliedFilters.keyword.trim() !== '')
    )
  );

  const paginatedMutations = computed(() => mutations.value);
  const filteredMutations = computed(() => mutations.value);

  // Lookup gudang aktif (mendukung array langsung maupun { data })
  const fetchWarehouses = async () => {
    warehouseLoading.value = true;
    warehouseError.value = '';
    try {
      const res = await mutationsService.getWarehousesLookup();
      if (!Array.isArray(res) && !Array.isArray(res?.data)) {
        throw new Error('Format respons pilihan gudang tidak valid.');
      }
      const list = extractLookupArray(res);
      warehouses.value = list;
      return { success: true, data: list };
    } catch (err) {
      const normalized = normalizeApiError(err, err?.message || 'Gagal memuat pilihan gudang.');
      warehouseError.value = normalized.message;
      warehouses.value = [];
      return {
        success: false,
        status: normalized.status,
        message: normalized.message
      };
    } finally {
      warehouseLoading.value = false;
    }
  };

  // Muat ringkasan mutasi dengan guard race condition
  const fetchSummary = async (params = {}) => {
    const requestId = ++latestSummaryRequest;
    summaryError.value = '';
    try {
      const res = await mutationsService.getSummary(params);
      if (requestId !== latestSummaryRequest) {
        return { success: false, stale: true };
      }

      summary.value = {
        totalTransactions: res?.totalTransactions || `${res?.totalCount ?? 0} Transaksi`,
        totalCount: Number(res?.totalCount ?? 0),
        estimatedValue: res?.estimatedValue || 'Rp0',
        topSource: res?.topSource || '-',
        topSourceCount: res?.topSourceCount ?? '0 Transaksi',
        topSourceSubtitle: res?.topSourceSubtitle || 'Belum ada mutasi keluar',
        topTarget: res?.topTarget || '-',
        topTargetCount: res?.topTargetCount ?? '0 Transaksi',
        topTargetSubtitle: res?.topTargetSubtitle || 'Belum ada mutasi masuk',
        integrity: res?.integrity || 'Belum Tersedia',
        integrityBadge: res?.integrityBadge || 'Belum Tersedia',
        integritySubtitle: res?.integritySubtitle || 'Status audit sinkronisasi belum tersedia',
        integrityAvailable:
          res?.integrityAvailable ?? (res?.integrity === '100%' || res?.integrity === 'Mismatch')
      };
      return { success: true, data: summary.value };
    } catch (err) {
      if (requestId !== latestSummaryRequest) {
        return { success: false, stale: true };
      }
      const normalized = normalizeApiError(err, err?.message || 'Gagal memuat ringkasan mutasi.');
      summaryError.value = normalized.message;
      return { success: false, status: normalized.status, message: normalized.message };
    }
  };

  // Muat daftar mutasi ({ data, meta }) menggunakan validasi ketat bersama
  const fetchMutations = async (options = {}) => {
    const { keepRowsOnError = false } = options;
    const res = await crud.fetchItems({ preserveRowsOnError: keepRowsOnError });

    if (res.stale) {
      return { success: false, stale: true };
    }
    if (!res.ok) {
      return {
        success: false,
        status: res.error?.status,
        message: res.error?.message || 'Gagal memuat data mutasi'
      };
    }

    return {
      success: true,
      data: mutations.value,
      meta: paginationInfo.value,
      isEmpty: mutations.value.length === 0
    };
  };

  const setPage = (page) => {
    const target = Number(page);
    if (target >= 1 && target <= paginationInfo.value.last_page) {
      crud.meta.page = target;
      return fetchMutations();
    }
    return Promise.resolve({ success: false, ignored: true });
  };

  const setPerPage = (perPage) => {
    const parsed = Number(perPage);
    crud.meta.perPage = PER_PAGE_OPTIONS.includes(parsed) ? parsed : 10;
    crud.meta.page = 1;
    return fetchMutations();
  };

  const applyFilters = (newFilters) => {
    if (newFilters) {
      Object.assign(filters, newFilters);
      Object.assign(appliedFilters, newFilters);
    } else {
      Object.assign(appliedFilters, filters);
    }
    crud.meta.page = 1;
    fetchSummary();
    return fetchMutations();
  };

  const resetFilters = () => {
    Object.assign(filters, createDefaultMutationFilters());
    Object.assign(appliedFilters, createDefaultMutationFilters());
    crud.meta.page = 1;
    fetchSummary();
    return fetchMutations();
  };

  /**
   * Simpan mutasi baru lewat useCrudResource + pisahkan error refresh pasca-simpan.
   */
  const addMutation = async (payload) => {
    const formattedPayload = {
      mutationDate: payload.date || payload.mutationDate,
      sourceWarehouseId: payload.sourceWarehouseId,
      targetWarehouseId: payload.targetWarehouseId,
      notes: payload.notes || null,
      items: (payload.items || []).map((it) => {
        const itemPayload = {
          medicineId: it.medicineId,
          quantity: Number(it.quantity)
        };
        const stockId = it.warehouseStockId ?? it.warehouse_stock_id;
        if (stockId !== undefined && stockId !== null && stockId !== '') {
          itemPayload.warehouseStockId = Number(stockId);
        }
        const batchNumber = it.batchNumber ?? it.batch_number;
        if (batchNumber !== undefined && batchNumber !== null && String(batchNumber).trim() !== '') {
          const normalizedBatch = String(batchNumber).trim();
          itemPayload.batchNumber = normalizedBatch;
          itemPayload.batch_number = normalizedBatch;
        }
        return itemPayload;
      })
    };

    const res = await crud.create(formattedPayload);
    if (res.ok) {
      await fetchSummary();
      if (res.refreshFailed) {
        crud.refreshError.value =
          'Mutasi barang sudah tersimpan, tetapi daftar gagal dimuat ulang.';
      }
      return toCrudActionResult(res, null, {
        refreshMessage: res.refreshFailed ? crud.refreshError.value : ''
      });
    }

    return toCrudActionResult(res);
  };

  const getMutationDetail = async (id) => {
    const res = await mutationsService.get(id);
    return res.data || res;
  };

  const exportMutationsCsv = async () => {
    exporting.value = true;
    try {
      const params = {
        search: appliedFilters.keyword?.trim() || undefined,
        start_date: appliedFilters.startDate || undefined,
        end_date: appliedFilters.endDate || undefined,
        source_warehouse_id: appliedFilters.sourceWarehouseId || undefined,
        target_warehouse_id: appliedFilters.targetWarehouseId || undefined
      };

      const blob = await mutationsService.exportCsv(params);
      downloadCsvBlob(blob, `Daftar_Mutasi_Barang_${new Date().toISOString().split('T')[0]}.csv`);
      return true;
    } finally {
      exporting.value = false;
    }
  };

  const fetchInitialData = async () => {
    const [, , listResult] = await Promise.all([
      fetchWarehouses(),
      fetchSummary(),
      fetchMutations()
    ]);
    return listResult;
  };

  return {
    mutations,
    warehouses,
    medicines,
    filters,
    appliedFilters,
    hasActiveFilters,
    pagination,
    paginationInfo,
    loading,
    warehouseLoading,
    submitting,
    exporting,
    error,
    warehouseError,
    summaryError,
    refreshError,
    summary,
    filteredMutations,
    paginatedMutations,
    fetchWarehouses,
    fetchSummary,
    fetchMutations,
    fetchInitialData,
    setPage,
    setPerPage,
    applyFilters,
    resetFilters,
    addMutation,
    getMutationDetail,
    exportMutationsCsv
  };
}
