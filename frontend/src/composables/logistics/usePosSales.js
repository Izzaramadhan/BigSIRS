import { ref, reactive, computed } from 'vue';
import posSalesService from '@/services/logistics/posSales.service';
import { useCrudResource } from '@/composables/core/useCrudResource';
import { formatDateDMY } from '@/utils/dateFormatters';
import { normalizeApiError } from '@/utils/http-error';
import {
  createLaravelMetaBridge,
  downloadCsvBlob,
  extractLookupArray,
  runGuardedMutation,
  toCrudActionResult,
  toLaravelPaginationInfo
} from './logisticsCrud.helpers';
import { extractAvailableStocks } from './availableStock.helpers';

const normalizePosStatus = (raw) => {
  if (typeof raw === 'string') {
    const trimmed = raw.trim();
    if (['Lunas', 'Draft', 'Dibatalkan'].includes(trimmed)) {
      return trimmed;
    }
    const lower = trimmed.toLowerCase();
    if (lower === 'draft') return 'Draft';
    if (lower === 'dibatalkan' || lower === 'cancelled' || lower === 'void') return 'Dibatalkan';
    if (lower === 'lunas' || lower === 'completed') return 'Lunas';
  }
  if (typeof raw === 'number') {
    if (raw === 0) return 'Dibatalkan';
    if (raw === 2) return 'Draft';
    if (raw === 1) return 'Lunas';
  }
  return '';
};

const extractValidCreatedSale = (res) => {
  const raw = res?.data && !Array.isArray(res.data) ? res.data : res;
  if (!raw || typeof raw !== 'object') {
    return null;
  }
  const id = raw.id;
  const status = normalizePosStatus(raw.status ?? raw.rawStatus);
  if (id === undefined || id === null || id === '' || !status) {
    return null;
  }
  return {
    ...raw,
    id,
    status
  };
};

export function usePosSales() {
  const locations = ref([]);
  const warehouses = ref([]);
  const customers = ref([]);
  const paymentMethods = ref([]);
  const transactionStatuses = ref([]);
  const otcMedicines = ref([]);

  const optionsLoading = ref(false);
  const customersLoading = ref(false);
  const tableStateOverride = ref(null);
  const errorOverride = ref('');
  const optionsError = ref('');
  const customersError = ref('');

  let latestFormOptionsRequest = 0;
  let latestCustomersRequest = 0;

  const defaultFilters = () => ({
    search: '',
    transactionNumber: '',
    customerName: '',
    startDate: '',
    endDate: '',
    location: 'Semua Lokasi',
    paymentMethod: 'Semua Metode',
    status: 'Semua Status'
  });

  const filters = reactive(defaultFilters());
  const appliedFilters = reactive(defaultFilters());

  // Summary metrics start zeroed/empty and populate strictly from API
  const summaryData = ref({
    todayTransactions: '0',
    todayUnit: 'Nota',
    todayChange: '',
    todayCashier: '',
    productsSold: '0',
    productsUnit: 'Unit Sediaan',
    productsSubtitle: '',
    totalSalesCurrency: 'Rp',
    totalSalesValue: '0',
    totalSalesNet: '',
    totalSalesAverage: '',
    cancelledTransactions: '0',
    cancelledUnit: 'Void Kasir',
    cancelledTotal: 'Rp 0',
    cancelledNote: ''
  });

  const buildPosListParams = ({ overrides = {} } = {}) => {
    const params = {
      page: crud.meta.page,
      per_page: crud.meta.perPage
    };
    const searchQuery =
      overrides.search !== undefined
        ? overrides.search
        : (appliedFilters.search || appliedFilters.transactionNumber);
    if (searchQuery && String(searchQuery).trim() !== '') {
      params.search = String(searchQuery).trim();
    }
    if (appliedFilters.transactionNumber && appliedFilters.transactionNumber.trim() !== '') {
      params.transactionNumber = appliedFilters.transactionNumber.trim();
    }
    if (appliedFilters.customerName && appliedFilters.customerName.trim() !== '') {
      params.customerName = appliedFilters.customerName.trim();
    }
    if (appliedFilters.startDate) {
      params.startDate = appliedFilters.startDate;
    }
    if (appliedFilters.endDate) {
      params.endDate = appliedFilters.endDate;
    }
    if (appliedFilters.location && appliedFilters.location !== 'Semua Lokasi') {
      params.location = appliedFilters.location;
    }
    if (appliedFilters.paymentMethod && appliedFilters.paymentMethod !== 'Semua Metode') {
      params.paymentMethod = appliedFilters.paymentMethod;
    }
    if (appliedFilters.status && appliedFilters.status !== 'Semua Status') {
      params.status = appliedFilters.status;
    }
    return { ...params, ...overrides };
  };

  const crudService = {
    list: (params) => posSalesService.list(params),
    create: async (payload) => {
      const res = await posSalesService.create(payload);
      const createdData = extractValidCreatedSale(res);
      if (!createdData) {
        const err = new Error('Respons server tidak lengkap (ID atau status transaksi tidak ditemukan).');
        err.response = { status: 502, data: { message: err.message } };
        throw err;
      }
      return { ...res, data: createdData };
    },
    update: (id, payload) => posSalesService.update(id, payload),
    remove: (id) => posSalesService.remove(id)
  };

  const crud = useCrudResource(crudService, {
    label: 'transaksi kasir OTC',
    strictMeta: true,
    clearOnError: true,
    guardInFlight: true,
    buildParams: ({ overrides }) => buildPosListParams({ overrides })
  });

  const sales = crud.items;
  const loading = crud.loading;
  const submitting = crud.saving;
  const refreshError = crud.refreshError;

  const error = computed({
    get: () => errorOverride.value || crud.loadError.value,
    set: (val) => {
      errorOverride.value = val || '';
      if (!val) crud.loadError.value = '';
    }
  });
  const errorMessage = error;

  const tableState = computed(() => {
    if (tableStateOverride.value) return tableStateOverride.value;
    if (crud.loading.value) return 'skeleton';
    if (crud.loadError.value) return 'error';
    return crud.items.value.length === 0 ? 'empty' : 'normal';
  });

  const pagination = createLaravelMetaBridge(crud.meta);
  const paginationInfo = computed(() => toLaravelPaginationInfo(crud.meta));
  const summary = computed(() => summaryData.value);

  const filteredSales = computed(() => sales.value);
  const paginatedSales = computed(() => {
    if (tableState.value === 'empty' || tableState.value === 'error') return [];
    return sales.value;
  });

  // Fetch Sales from API
  const fetchSales = async (customParams = {}, fetchOptions = {}) => {
    tableStateOverride.value = null;
    errorOverride.value = '';

    const preserveExistingOnError = fetchOptions.preserveExistingOnError ?? false;
    const res = await crud.fetchItems({
      preserveRowsOnError: preserveExistingOnError,
      params: customParams
    });

    if (res.stale) {
      return { success: true, stale: true, data: [] };
    }
    if (!res.ok) {
      return {
        success: false,
        status: res.error?.status,
        message: res.error?.message || ''
      };
    }
    return { success: true, data: sales.value };
  };

  // Fetch Summary metrics from API
  const fetchSummary = async () => {
    try {
      const res = await posSalesService.getSummary();
      if (res?.data) {
        summaryData.value = { ...summaryData.value, ...res.data };
      }
    } catch {
      // Keep neutral/zeroed summary if endpoint fails
    }
  };

  // Fetch Form Options from API
  const fetchFormOptions = async () => {
    const requestId = ++latestFormOptionsRequest;
    optionsLoading.value = true;
    optionsError.value = '';
    try {
      const res = await posSalesService.getFormOptions();
      if (requestId !== latestFormOptionsRequest) {
        return { success: true, stale: true };
      }
      const data = res?.data ?? res ?? {};
      locations.value = Array.isArray(data.locations) ? data.locations : [];
      warehouses.value = Array.isArray(data.warehouses) ? data.warehouses : [];
      if (Array.isArray(data.customers)) {
        customers.value = data.customers;
      }
      paymentMethods.value = Array.isArray(data.paymentMethods) ? data.paymentMethods : [];
      transactionStatuses.value = Array.isArray(data.statuses) ? data.statuses : [];
      otcMedicines.value = Array.isArray(data.otcMedicines) ? data.otcMedicines : [];
      return { success: true, data };
    } catch (err) {
      if (requestId !== latestFormOptionsRequest) {
        return { success: false, stale: true, message: '' };
      }
      locations.value = [];
      warehouses.value = [];
      paymentMethods.value = [];
      transactionStatuses.value = [];
      otcMedicines.value = [];
      const normalized = normalizeApiError(err, 'Gagal memuat pilihan gudang dan referensi form.');
      optionsError.value = normalized.message;
      return { success: false, status: normalized.status, message: optionsError.value };
    } finally {
      if (requestId === latestFormOptionsRequest) {
        optionsLoading.value = false;
      }
    }
  };

  // Search master customers / employees (non-paginated lookup)
  const fetchCustomers = async (search = '') => {
    const requestId = ++latestCustomersRequest;
    customersLoading.value = true;
    customersError.value = '';
    try {
      const res = await posSalesService.getCustomers({ search, limit: 50 });
      if (requestId !== latestCustomersRequest) {
        return [];
      }
      const list = extractLookupArray(res);
      customers.value = list;
      return list;
    } catch (err) {
      if (requestId !== latestCustomersRequest) {
        return [];
      }
      customers.value = [];
      const normalized = normalizeApiError(err, 'Gagal memuat daftar pembeli dari server.');
      customersError.value = normalized.message;
      return [];
    } finally {
      if (requestId === latestCustomersRequest) {
        customersLoading.value = false;
      }
    }
  };

  // Fetch available stocks for warehouse (filtered by sale date)
  const fetchAvailableStocks = async (warehouseId, search = '', saleDate = '') => {
    try {
      const res = await posSalesService.getAvailableStocks(warehouseId, {
        search,
        issue_date: saleDate || undefined
      });
      return extractAvailableStocks(res);
    } catch {
      return [];
    }
  };

  // Load single POS sale detail
  const getPosSale = async (id) => {
    try {
      const res = await posSalesService.getPosSale(id);
      const data = res?.data && !Array.isArray(res.data) ? res.data : res;
      if (!data || typeof data !== 'object' || data.id === undefined || data.id === null) {
        return {
          success: false,
          status: 502,
          message: 'Data detail penjualan bebas tidak ditemukan pada respons server.'
        };
      }
      return { success: true, data };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal memuat detail data penjualan bebas.');
      return {
        success: false,
        status: normalized.status,
        message: normalized.message,
        fieldErrors: normalized.fieldErrors,
        isValidation: normalized.isValidation
      };
    }
  };

  const applyFilters = (newFilters) => {
    if (newFilters) {
      Object.assign(filters, newFilters);
      Object.assign(appliedFilters, newFilters);
    } else {
      Object.assign(appliedFilters, filters);
    }
    crud.meta.page = 1;
    return fetchSales();
  };

  const resetFilters = () => {
    Object.assign(filters, defaultFilters());
    Object.assign(appliedFilters, defaultFilters());
    crud.meta.page = 1;
    return fetchSales({ page: 1 });
  };

  const setSearch = (query = '') => {
    const normalized = typeof query === 'string' ? query : String(query || '');
    filters.search = normalized;
    appliedFilters.search = normalized;
    crud.meta.page = 1;
    return fetchSales({ search: normalized, page: 1 });
  };

  const setPage = (page, { fetch = true } = {}) => {
    if (page >= 1 && page <= paginationInfo.value.last_page) {
      crud.meta.page = page;
      if (fetch) {
        return fetchSales();
      }
    }
    return Promise.resolve({ success: true, data: sales.value });
  };

  const setPerPage = (count) => {
    crud.meta.perPage = Number(count) || 10;
    crud.meta.page = 1;
    return fetchSales();
  };

  const setTableState = (state) => {
    tableStateOverride.value = state;
    if (state === 'error') {
      errorOverride.value = 'Gagal memuat data transaksi kasir OTC. Silakan periksa koneksi atau coba lagi.';
    } else {
      errorOverride.value = '';
    }
  };

  const generateNextTransactionNumber = () => {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    const seq = String(sales.value.length + 43).padStart(4, '0');
    return `TR-OTC-${year}${month}${day}-${seq}`;
  };

  const createSale = async (payload, isDraft) => {
    const resolvedIsDraft = isDraft !== undefined
      ? Boolean(isDraft)
      : Boolean(payload?.isDraft ?? payload?.is_draft ?? false);

    const res = await crud.create(
      { ...payload, isDraft: resolvedIsDraft },
      {
        beforeRefresh: (created) => {
          crud.meta.page = 1;
          const item = created?.data;
          if (item && !sales.value.some((s) => Number(s.id) === Number(item.id))) {
            sales.value.unshift(item);
          }
        }
      }
    );
    if (res.ok) {
      fetchSummary();
    }
    return toCrudActionResult(res);
  };

  const updateSale = async (id, payload) => {
    const res = await crud.update(id, payload, {
      beforeRefresh: (raw) => {
        const updated = raw?.data && !Array.isArray(raw.data) ? raw.data : raw;
        if (updated && typeof updated === 'object' && updated.id != null) {
          const idx = sales.value.findIndex((s) => s.id === id);
          if (idx !== -1) {
            sales.value[idx] = { ...sales.value[idx], ...updated };
          }
        }
      }
    });
    if (res.ok) {
      fetchSummary();
    }
    return toCrudActionResult(res);
  };

  const deleteSale = async (id) => {
    const res = await crud.remove(id);
    if (res.ok) {
      fetchSummary();
    }
    return toCrudActionResult(res);
  };

  const voidSale = async (id, reason) => {
    const res = await runGuardedMutation(
      submitting,
      () => posSalesService.cancelPosSale(id, reason),
      'Gagal membatalkan transaksi.'
    );
    if (!res.success) return res;

    const raw = res.data;
    const cancelledData = raw?.data && !Array.isArray(raw.data) ? raw.data : null;
    const nextStatus = normalizePosStatus(cancelledData?.status ?? cancelledData?.rawStatus) || 'Dibatalkan';
    const item = sales.value.find((s) => s.id === id);
    if (item) {
      if (cancelledData) {
        Object.assign(item, cancelledData);
      }
      item.status = nextStatus;
      item.voidReason = cancelledData?.voidReason || reason || 'Transaksi dibatalkan / void oleh kasir.';
    }

    fetchSummary();
    return { success: true, data: cancelledData || raw };
  };

  const addItem = async (posSaleId, payload) => {
    const res = await runGuardedMutation(
      submitting,
      () => posSalesService.addItem(posSaleId, payload),
      'Gagal menambahkan sediaan ke transaksi.'
    );
    if (!res.success) return res;
    return { success: true, data: res.data?.data ?? res.data };
  };

  const updateItem = async (posSaleId, itemId, payload) => {
    const res = await runGuardedMutation(
      submitting,
      () => posSalesService.updateItem(posSaleId, itemId, payload),
      'Gagal memperbarui sediaan.'
    );
    if (!res.success) return res;
    return { success: true, data: res.data?.data ?? res.data };
  };

  const deleteItem = async (posSaleId, itemId) => {
    const res = await runGuardedMutation(
      submitting,
      () => posSalesService.deleteItem(posSaleId, itemId),
      'Gagal menghapus sediaan dari transaksi.'
    );
    if (!res.success) return res;
    return { success: true, data: res.data?.data ?? res.data };
  };

  const formatDateIndo = (val) => {
    if (typeof val === 'string' && /^\d{2}-\d{2}-\d{4}$/.test(val.trim())) {
      return val.trim();
    }
    return formatDateDMY(val, '-');
  };

  const formatRupiah = (val) => {
    if (val == null) return 'Rp 0';
    return 'Rp ' + Number(val).toLocaleString('id-ID');
  };

  const exportSalesCsv = async () => {
    try {
      const blob = await posSalesService.exportCsv({
        transactionNumber: appliedFilters.transactionNumber,
        customerName: appliedFilters.customerName,
        startDate: appliedFilters.startDate,
        endDate: appliedFilters.endDate
      });
      downloadCsvBlob(blob, `Daftar_Penjualan_OTC_${new Date().toISOString().slice(0, 10)}.csv`);
    } catch {
      const headers = [
        'No',
        'No. Transaksi',
        'Tanggal Waktu',
        'Nama Pembeli',
        'Tipe Pembeli',
        'Jml Item',
        'Total Bayar',
        'Metode Bayar',
        'Status',
        'Petugas Kasir',
        'Lokasi'
      ];

      const rows = filteredSales.value.map((s, idx) => [
        idx + 1,
        `"${s.transactionNumber}"`,
        `"${s.dateDisplay} ${s.timeDisplay}"`,
        `"${s.customerName}"`,
        `"${s.customerType || 'Umum'}"`,
        s.itemCount,
        s.totalAmount,
        `"${s.paymentMethod}"`,
        `"${s.status}"`,
        `"${s.cashier}"`,
        `"${s.location}"`
      ]);

      const csvContent = 'data:text/csv;charset=utf-8,' + [headers.join(','), ...rows.map((r) => r.join(','))].join('\n');
      const link = document.createElement('a');
      link.setAttribute('href', encodeURI(csvContent));
      link.setAttribute('download', `Daftar_Penjualan_OTC_${new Date().toISOString().slice(0, 10)}.csv`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
    }
  };

  return {
    sales,
    locations,
    warehouses,
    customers,
    paymentMethods,
    transactionStatuses,
    otcMedicines,
    loading,
    optionsLoading,
    customersLoading,
    submitting,
    tableState,
    error,
    errorMessage,
    refreshError,
    optionsError,
    customersError,
    filters,
    appliedFilters,
    pagination,
    summary,
    filteredSales,
    paginatedSales,
    paginationInfo,
    fetchSales,
    fetchCustomers,
    fetchAvailableStocks,
    getPosSale,
    fetchSummary,
    fetchFormOptions,
    applyFilters,
    resetFilters,
    setSearch,
    setPage,
    setPerPage,
    setTableState,
    generateNextTransactionNumber,
    createSale,
    updateSale,
    addItem,
    updateItem,
    deleteItem,
    voidSale,
    deleteSale,
    exportSalesCsv,
    formatDateIndo,
    formatRupiah
  };
}
