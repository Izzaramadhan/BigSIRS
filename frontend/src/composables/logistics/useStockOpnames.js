import { ref, reactive, computed } from 'vue';
import stockOpnamesService from '@/services/logistics/stockOpnames.service';
import { useCrudResource } from '@/composables/core/useCrudResource';
import { normalizeApiError } from '@/utils/http-error';
import {
  downloadCsvBlob,
  extractLookupArray,
  toCrudActionResult,
  toLaravelPaginationInfo
} from './logisticsCrud.helpers';

export function useStockOpnames() {
  const warehouses = ref([]);
  const warehouseLoading = ref(false);
  const warehouseError = ref('');

  const defaultFilters = () => ({
    warehouse_id: '',
    hide_zero_stock: true,
    search: '',
    page: 1,
    per_page: 10
  });

  const filters = reactive(defaultFilters());
  const appliedFilters = reactive(defaultFilters());

  const buildStockQueryParams = () => {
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
    return params;
  };

  const crudService = {
    list: (params) => stockOpnamesService.list(params),
    update: (id, payload) => stockOpnamesService.update(id, payload)
  };

  const crud = useCrudResource(crudService, {
    label: 'saldo stok',
    strictMeta: true,
    clearOnError: true,
    guardInFlight: true,
    buildParams: () => buildStockQueryParams()
  });

  const stocks = crud.items;
  const loading = crud.loading;
  const submitting = crud.saving;
  const refreshError = crud.refreshError;
  const error = computed({
    get: () => crud.loadError.value || null,
    set: (val) => {
      crud.loadError.value = val ? String(val) : '';
    }
  });

  const paginationInfo = computed(() => toLaravelPaginationInfo(crud.meta));

  const hasActiveFilters = computed(() =>
    Boolean(
      (appliedFilters.warehouse_id &&
        appliedFilters.warehouse_id !== '' &&
        appliedFilters.warehouse_id !== 'all') ||
        appliedFilters.hide_zero_stock === false ||
        (appliedFilters.search && appliedFilters.search.trim() !== '')
    )
  );

  // Alias kompatibilitas jika komponen memakai `opnames` atau `paginatedOpnames`
  const opnames = computed(() => stocks.value);
  const paginatedOpnames = computed(() => stocks.value);

  /**
   * Ambil pilihan gudang aktif untuk filter dropdown (mendukung array langsung lookup).
   */
  const fetchWarehouses = async () => {
    warehouseLoading.value = true;
    warehouseError.value = '';
    try {
      const res = await stockOpnamesService.getWarehousesLookup();
      if (!Array.isArray(res) && !Array.isArray(res?.data)) {
        throw new Error('Format respons pilihan gudang tidak valid.');
      }
      const list = extractLookupArray(res);
      warehouses.value = list;
      return { success: true, data: list };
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
   * Muat daftar stok opname berpaginasi dari backend ({ data, meta }).
   */
  const fetchStockOpnames = async (options = {}) => {
    const { keepRowsOnError = false } = options;
    const res = await crud.fetchItems({ preserveRowsOnError: keepRowsOnError });

    if (res.stale) {
      return { success: false, stale: true };
    }
    if (!res.ok) {
      return {
        success: false,
        status: res.error?.status,
        message: res.error?.message || 'Gagal memuat saldo stok.'
      };
    }

    filters.page = paginationInfo.value.current_page;
    filters.per_page = paginationInfo.value.per_page;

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
  };

  const applyFilters = async (newFilters = {}) => {
    Object.assign(filters, newFilters, { page: 1 });
    crud.meta.page = 1;
    return fetchStockOpnames();
  };

  const resetFilters = async () => {
    Object.assign(filters, defaultFilters());
    crud.meta.page = 1;
    crud.meta.perPage = filters.per_page;
    return fetchStockOpnames();
  };

  const setPage = async (page) => {
    const target = Number(page);
    if (target < 1 || (paginationInfo.value.last_page && target > paginationInfo.value.last_page)) {
      return { success: false, ignored: true };
    }
    filters.page = target;
    crud.meta.page = target;
    return fetchStockOpnames();
  };

  const setPerPage = async (perPage) => {
    const parsed = Number(perPage);
    filters.per_page = parsed;
    filters.page = 1;
    crud.meta.perPage = parsed;
    crud.meta.page = 1;
    return fetchStockOpnames();
  };

  /**
   * Koreksi stok via modal Edit (PATCH { stock, selling_price, expiration_date }).
   */
  const updateStock = async (id, payload) => {
    const patchPayload = {
      stock: Number(payload.stock),
      selling_price: Number(payload.selling_price),
      expiration_date: payload.expiration_date ? payload.expiration_date : null
    };

    const res = await crud.update(id, patchPayload, {
      beforeRefresh: (raw) => {
        const updatedRow = raw?.data && !Array.isArray(raw.data) ? raw.data : raw;
        if (updatedRow && typeof updatedRow === 'object' && updatedRow.id != null) {
          const idx = stocks.value.findIndex((item) => item.id === id);
          if (idx !== -1) {
            stocks.value[idx] = { ...stocks.value[idx], ...updatedRow };
          }
        }
      }
    });

    if (res.ok) {
      if (res.refreshFailed && !crud.refreshError.value) {
        crud.refreshError.value =
          'Koreksi stok sudah tersimpan, tetapi daftar gagal dimuat ulang.';
      }
      return toCrudActionResult(res, null, {
        message: res.data?.message || 'Stok opname berhasil diperbarui.',
        refreshMessage: res.refreshFailed ? crud.refreshError.value : ''
      });
    }

    return toCrudActionResult(res);
  };

  /**
   * Ekspor stok opname ke file CSV.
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
      downloadCsvBlob(blob, `data-stok-opname-${new Date().toISOString().slice(0, 10)}.csv`);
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
