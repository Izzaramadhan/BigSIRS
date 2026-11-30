import { ref, reactive, computed } from 'vue';
import stockOpnamesService from '@/services/logistics/stockOpnames.service';
import { normalizeApiError } from '@/utils/http-error';

export function useStockOpnames() {
  const stocks = ref([]);
  const warehouses = ref([]);

  const loading = ref(false);
  const warehouseLoading = ref(false);
  const submitting = ref(false);
  const error = ref(null);
  const warehouseError = ref('');
  const refreshError = ref('');

  let latestRequest = 0;

  const defaultFilters = () => ({
    warehouse_id: '',
    hide_zero_stock: true,
    search: '',
    page: 1,
    per_page: 10
  });

  const filters = reactive(defaultFilters());
  const appliedFilters = reactive(defaultFilters());

  const paginationInfo = ref({
    current_page: 1,
    per_page: 10,
    last_page: 1,
    total: 0,
    from: 0,
    to: 0
  });

  const hasActiveFilters = computed(() => {
    return Boolean(
      (appliedFilters.warehouse_id && appliedFilters.warehouse_id !== '' && appliedFilters.warehouse_id !== 'all') ||
      appliedFilters.hide_zero_stock === false ||
      (appliedFilters.search && appliedFilters.search.trim() !== '')
    );
  });

  // Alias for backward compatibility if components reference `opnames` or `paginatedOpnames`
  const opnames = computed(() => stocks.value);
  const paginatedOpnames = computed(() => stocks.value);

  /**
   * Fetch active warehouses for dropdown filters (expects direct array response)
   */
  const fetchWarehouses = async () => {
    warehouseLoading.value = true;
    warehouseError.value = '';
    try {
      const res = await stockOpnamesService.getWarehousesLookup();
      if (!Array.isArray(res)) {
        throw new Error('Format respons pilihan gudang tidak valid.');
      }
      warehouses.value = res;
      return { success: true, data: res };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal memuat pilihan gudang.');
      warehouseError.value = normalized.message;
      return {
        success: false,
        status: normalized.status,
        message: normalized.message
      };
    } finally {
      warehouseLoading.value = false;
    }
  };

  /**
   * Fetch direct stock opname records from backend API ({ data, meta })
   */
  const fetchStockOpnames = async (options = {}) => {
    const { keepRowsOnError = false } = options;
    const requestId = ++latestRequest;
    loading.value = true;
    if (!keepRowsOnError) {
      error.value = null;
    }

    try {
      const params = {
        page: filters.page,
        per_page: filters.per_page,
        hide_zero_stock: filters.hide_zero_stock ? 1 : 0
      };

      if (filters.warehouse_id && filters.warehouse_id !== 'all') {
        params.warehouse_id = filters.warehouse_id;
      }

      if (filters.search && filters.search.trim() !== '') {
        params.search = filters.search.trim();
      }

      const res = await stockOpnamesService.getStockOpnames(params);
      if (requestId !== latestRequest) {
        return { success: false, stale: true };
      }

      if (!res || !Array.isArray(res.data) || !res.meta || typeof res.meta !== 'object') {
        throw new Error('Format respons daftar stok opname tidak valid.');
      }

      stocks.value = res.data;
      paginationInfo.value = {
        current_page: Number(res.meta.current_page ?? 1),
        per_page: Number(res.meta.per_page ?? filters.per_page),
        last_page: Number(res.meta.last_page ?? 1),
        total: Number(res.meta.total ?? res.data.length),
        from: Number(res.meta.from ?? (res.data.length > 0 ? 1 : 0)),
        to: Number(res.meta.to ?? res.data.length)
      };
      error.value = null;
      refreshError.value = '';

      // Sync applied filters
      Object.assign(appliedFilters, {
        warehouse_id: filters.warehouse_id,
        hide_zero_stock: filters.hide_zero_stock,
        search: filters.search,
        page: filters.page,
        per_page: filters.per_page
      });

      return {
        success: true,
        data: stocks.value,
        meta: paginationInfo.value,
        isEmpty: stocks.value.length === 0
      };
    } catch (err) {
      if (requestId !== latestRequest) {
        return { success: false, stale: true };
      }
      const normalized = normalizeApiError(err, 'Gagal memuat saldo stok.');
      if (keepRowsOnError) {
        refreshError.value = normalized.message;
      } else {
        error.value = normalized.message;
        stocks.value = [];
        paginationInfo.value = {
          current_page: 1,
          per_page: filters.per_page,
          last_page: 1,
          total: 0,
          from: 0,
          to: 0
        };
      }
      return {
        success: false,
        status: normalized.status,
        message: normalized.message
      };
    } finally {
      if (requestId === latestRequest) {
        loading.value = false;
      }
    }
  };

  /**
   * Apply filters
   */
  const applyFilters = async (newFilters = {}) => {
    Object.assign(filters, newFilters, { page: 1 });
    return fetchStockOpnames();
  };

  /**
   * Reset filters to defaults
   */
  const resetFilters = async () => {
    Object.assign(filters, defaultFilters());
    return fetchStockOpnames();
  };

  /**
   * Set active page
   */
  const setPage = async (page) => {
    if (page < 1 || (paginationInfo.value.last_page && page > paginationInfo.value.last_page)) {
      return { success: false, ignored: true };
    }
    filters.page = page;
    return fetchStockOpnames();
  };

  /**
   * Set per-page amount
   */
  const setPerPage = async (perPage) => {
    filters.per_page = Number(perPage);
    filters.page = 1;
    return fetchStockOpnames();
  };

  /**
   * Update stock via Edit modal (PATCH { stock, selling_price, expiration_date })
   * Separates PATCH outcome from post-mutation list refresh outcome.
   */
  const updateStock = async (id, payload) => {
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
    const patchPayload = {
      stock: Number(payload.stock),
      selling_price: Number(payload.selling_price),
      expiration_date: payload.expiration_date ? payload.expiration_date : null
    };

    try {
      const updateFn = stockOpnamesService.updateStockOpname || stockOpnamesService.update;
      const res = await updateFn(id, patchPayload);
      const updatedRow = res?.data && !Array.isArray(res.data) ? res.data : res;
      if (updatedRow && typeof updatedRow === 'object' && updatedRow.id != null) {
        const idx = stocks.value.findIndex((item) => item.id === id);
        if (idx !== -1) {
          stocks.value[idx] = { ...stocks.value[idx], ...updatedRow };
        }
      }

      const refreshRes = await fetchStockOpnames({ keepRowsOnError: true });
      const refreshFailed = refreshRes?.success === false && !refreshRes?.stale;
      if (refreshFailed) {
        refreshError.value =
          refreshRes.message ||
          'Koreksi stok sudah tersimpan, tetapi daftar gagal dimuat ulang.';
      }

      return {
        success: true,
        data: updatedRow,
        message: res?.message || 'Stok opname berhasil diperbarui.',
        refreshFailed,
        refreshMessage: refreshFailed ? refreshError.value : ''
      };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal memperbarui stok sediaan.');
      return {
        success: false,
        status: normalized.status,
        message: normalized.message,
        errors: normalized.fieldErrors,
        fieldErrors: normalized.fieldErrors,
        isValidation: normalized.isValidation
      };
    } finally {
      submitting.value = false;
    }
  };

  /**
   * Export stock opnames to CSV
   */
  const exportStocksCsv = async () => {
    try {
      const params = {
        hide_zero_stock: filters.hide_zero_stock ? 1 : 0
      };
      if (filters.warehouse_id && filters.warehouse_id !== 'all') {
        params.warehouse_id = filters.warehouse_id;
      }
      if (filters.search && filters.search.trim() !== '') {
        params.search = filters.search.trim();
      }

      const blob = await stockOpnamesService.exportCsv(params);
      const url = window.URL.createObjectURL(new Blob([blob], { type: 'text/csv' }));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `data-stok-opname-${new Date().toISOString().slice(0, 10)}.csv`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      return { success: true };
    } catch (err) {
      return {
        success: false,
        message: err.message || 'Gagal mengekspor data stok.'
      };
    }
  };

  return {
    stocks,
    opnames,
    paginatedOpnames,
    warehouses,
    loading,
    warehouseLoading,
    submitting,
    error,
    warehouseError,
    refreshError,
    filters,
    appliedFilters,
    hasActiveFilters,
    paginationInfo,
    fetchWarehouses,
    fetchStockOpnames,
    applyFilters,
    resetFilters,
    setPage,
    setPerPage,
    updateStock,
    exportStocksCsv
  };
}

export default useStockOpnames;
