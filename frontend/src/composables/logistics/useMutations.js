import { ref, reactive, computed } from 'vue';
import mutationsService from '@/services/logistics/mutations.service';
import { normalizeApiError } from '@/utils/http-error';
import {
  PER_PAGE_OPTIONS,
  createDefaultMutationFilters,
  isValidMutationsListResponse
} from '@/views/logistics/components/mutation.helpers';

export function useMutations() {
  const mutations = ref([]);
  const warehouses = ref([]);
  const medicines = ref([]);

  const loading = ref(false);
  const warehouseLoading = ref(false);
  const submitting = ref(false);
  const exporting = ref(false);

  const error = ref(null);
  const warehouseError = ref('');
  const summaryError = ref('');
  const refreshError = ref('');

  let latestMutationsRequest = 0;
  let latestSummaryRequest = 0;

  const filters = reactive(createDefaultMutationFilters());
  const appliedFilters = reactive(createDefaultMutationFilters());

  const pagination = reactive({
    current_page: 1,
    per_page: 10,
    total: 0,
    last_page: 1,
    from: 0,
    to: 0
  });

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

  const paginationInfo = computed(() => ({
    current_page: pagination.current_page,
    per_page: pagination.per_page,
    last_page: pagination.last_page,
    total: pagination.total,
    from: pagination.from,
    to: pagination.to
  }));

  const hasActiveFilters = computed(() => {
    return Boolean(
      appliedFilters.startDate ||
        appliedFilters.endDate ||
        appliedFilters.sourceWarehouseId ||
        appliedFilters.targetWarehouseId ||
        (appliedFilters.keyword && appliedFilters.keyword.trim() !== '')
    );
  });

  const paginatedMutations = computed(() => mutations.value);
  const filteredMutations = computed(() => mutations.value);

  // Fetch warehouses lookup (supports direct array per /lookups/warehouses and { data } envelope)
  const fetchWarehouses = async () => {
    warehouseLoading.value = true;
    warehouseError.value = '';
    try {
      const res = await mutationsService.getWarehousesLookup();
      const list = Array.isArray(res) ? res : res?.data;
      if (!Array.isArray(list)) {
        throw new Error('Format respons pilihan gudang tidak valid.');
      }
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

  // Fetch summary with stale response guard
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

  // Fetch mutations list ({ data, meta }) while ignoring superseded responses
  const fetchMutations = async (options = {}) => {
    const { keepRowsOnError = false } = options;
    const requestId = ++latestMutationsRequest;
    loading.value = true;
    if (!keepRowsOnError) {
      error.value = null;
    }

    try {
      const params = {
        page: pagination.current_page,
        per_page: pagination.per_page,
        search: appliedFilters.keyword?.trim() || undefined,
        start_date: appliedFilters.startDate || undefined,
        end_date: appliedFilters.endDate || undefined,
        source_warehouse_id: appliedFilters.sourceWarehouseId || undefined,
        target_warehouse_id: appliedFilters.targetWarehouseId || undefined
      };

      const res = await mutationsService.getMutations(params);
      if (requestId !== latestMutationsRequest) {
        return { success: false, stale: true };
      }

      if (!isValidMutationsListResponse(res)) {
        throw new Error('Format respons daftar mutasi barang tidak valid.');
      }

      mutations.value = res.data;
      pagination.current_page = Number(res.meta.current_page ?? 1);
      pagination.per_page = Number(res.meta.per_page ?? pagination.per_page);
      pagination.last_page = Number(res.meta.last_page ?? 1);
      pagination.total = Number(res.meta.total ?? res.data.length);
      pagination.from = Number(res.meta.from ?? (res.data.length > 0 ? 1 : 0));
      pagination.to = Number(res.meta.to ?? res.data.length);
      error.value = null;
      refreshError.value = '';

      return {
        success: true,
        data: mutations.value,
        meta: paginationInfo.value,
        isEmpty: mutations.value.length === 0
      };
    } catch (err) {
      if (requestId !== latestMutationsRequest) {
        return { success: false, stale: true };
      }
      const normalized = normalizeApiError(err, err?.message || 'Gagal memuat data mutasi');
      if (keepRowsOnError) {
        refreshError.value = normalized.message;
      } else {
        error.value = normalized.message;
        mutations.value = [];
        pagination.total = 0;
        pagination.last_page = 1;
        pagination.from = 0;
        pagination.to = 0;
      }
      return {
        success: false,
        status: normalized.status,
        message: normalized.message
      };
    } finally {
      if (requestId === latestMutationsRequest) {
        loading.value = false;
      }
    }
  };

  const setPage = (page) => {
    if (page >= 1 && page <= pagination.last_page) {
      pagination.current_page = page;
      return fetchMutations();
    }
    return Promise.resolve({ success: false, ignored: true });
  };

  const setPerPage = (perPage) => {
    const parsed = Number(perPage);
    pagination.per_page = PER_PAGE_OPTIONS.includes(parsed) ? parsed : 10;
    pagination.current_page = 1;
    return fetchMutations();
  };

  const applyFilters = (newFilters) => {
    if (newFilters) {
      Object.assign(filters, newFilters);
      Object.assign(appliedFilters, newFilters);
    } else {
      Object.assign(appliedFilters, filters);
    }
    pagination.current_page = 1;
    fetchSummary();
    return fetchMutations();
  };

  const resetFilters = () => {
    Object.assign(filters, createDefaultMutationFilters());
    Object.assign(appliedFilters, createDefaultMutationFilters());
    pagination.current_page = 1;
    fetchSummary();
    return fetchMutations();
  };

  /**
   * Create stock mutation with in-flight submission lock and post-save refresh separation.
   */
  const addMutation = async (payload) => {
    if (submitting.value) {
      return {
        success: false,
        inFlight: true,
        message: '',
        errors: {},
        fieldErrors: {}
      };
    }

    submitting.value = true;
    try {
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

      const res = await mutationsService.createMutation(formattedPayload);
      const createdMutation = res?.data || res;

      const [refreshRes] = await Promise.all([
        fetchMutations({ keepRowsOnError: true }),
        fetchSummary()
      ]);

      const refreshFailed = refreshRes?.success === false && !refreshRes?.stale;
      if (refreshFailed) {
        refreshError.value =
          'Mutasi barang sudah tersimpan, tetapi daftar gagal dimuat ulang.';
      }

      return {
        success: true,
        data: createdMutation,
        refreshFailed,
        refreshMessage: refreshFailed ? refreshError.value : ''
      };
    } catch (err) {
      const normalized = normalizeApiError(err, err?.message || 'Gagal menyimpan mutasi barang.');
      const validationErrors = err.response?.data?.errors || null;
      return {
        success: false,
        status: normalized.status,
        error: err,
        errors: validationErrors,
        fieldErrors: normalized.fieldErrors,
        message: normalized.message
      };
    } finally {
      submitting.value = false;
    }
  };

  const getMutationDetail = async (id) => {
    const res = await mutationsService.getMutation(id);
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
      const url = window.URL.createObjectURL(new Blob([blob], { type: 'text/csv' }));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `Daftar_Mutasi_Barang_${new Date().toISOString().split('T')[0]}.csv`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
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
