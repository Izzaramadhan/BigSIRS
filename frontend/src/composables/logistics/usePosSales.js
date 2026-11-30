import { ref, reactive, computed } from 'vue';
import posSalesService from '@/services/logistics/posSales.service';
import { formatDateDMY } from '@/utils/dateFormatters';
import { normalizeApiError } from '@/utils/http-error';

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

const toFailedResult = (err, fallbackMessage) => {
  const normalized = normalizeApiError(err, fallbackMessage);
  return {
    success: false,
    status: normalized.status,
    message: normalized.message,
    fieldErrors: normalized.fieldErrors,
    isValidation: normalized.isValidation
  };
};

export function usePosSales() {
  const sales = ref([]);
  const locations = ref([]);
  const warehouses = ref([]);
  const customers = ref([]);
  const paymentMethods = ref([]);
  const transactionStatuses = ref([]);
  const otcMedicines = ref([]);

  const loading = ref(false);
  const optionsLoading = ref(false);
  const customersLoading = ref(false);
  const submitting = ref(false);
  const tableState = ref('empty'); // 'skeleton' | 'normal' | 'empty' | 'error'
  const hasServerResponse = ref(false);
  const error = ref('');
  const errorMessage = ref('');
  const optionsError = ref('');
  const customersError = ref('');

  let latestSalesRequest = 0;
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

  const pagination = reactive({
    current_page: 1,
    per_page: 10,
    total: 0,
    last_page: 1,
    from: 0,
    to: 0
  });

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

  const summary = computed(() => summaryData.value);

  // Filtered sales
  const filteredSales = computed(() => {
    let result = [...sales.value];

    // Filter by Transaction Number
    if (appliedFilters.transactionNumber && appliedFilters.transactionNumber.trim() !== '') {
      const q = appliedFilters.transactionNumber.toLowerCase().trim();
      result = result.filter((s) => s.transactionNumber && s.transactionNumber.toLowerCase().includes(q));
    }

    // Filter by Customer Name
    if (appliedFilters.customerName && appliedFilters.customerName.trim() !== '') {
      const q = appliedFilters.customerName.toLowerCase().trim();
      result = result.filter(
        (s) =>
          (s.customerName && s.customerName.toLowerCase().includes(q)) ||
          (s.customerType && s.customerType.toLowerCase().includes(q))
      );
    }

    // Filter by Start Date
    if (appliedFilters.startDate) {
      result = result.filter((s) => {
        const saleDate = s.dateTime ? s.dateTime.split(' ')[0] : '';
        return saleDate >= appliedFilters.startDate;
      });
    }

    // Filter by End Date
    if (appliedFilters.endDate) {
      result = result.filter((s) => {
        const saleDate = s.dateTime ? s.dateTime.split(' ')[0] : '';
        return saleDate <= appliedFilters.endDate;
      });
    }

    // Filter by Location
    if (appliedFilters.location && appliedFilters.location !== 'Semua Lokasi') {
      result = result.filter((s) => s.location && s.location.includes(appliedFilters.location));
    }

    // Filter by Payment Method
    if (appliedFilters.paymentMethod && appliedFilters.paymentMethod !== 'Semua Metode') {
      result = result.filter((s) => s.paymentMethod && s.paymentMethod.toLowerCase() === appliedFilters.paymentMethod.toLowerCase());
    }

    // Filter by Status
    if (appliedFilters.status && appliedFilters.status !== 'Semua Status') {
      result = result.filter((s) => s.status === appliedFilters.status);
    }

    return result;
  });

  // Paginated sales
  const paginatedSales = computed(() => {
    if (tableState.value === 'empty' || tableState.value === 'error') return [];
    if (hasServerResponse.value) return sales.value;
    return filteredSales.value;
  });

  // Pagination info
  const paginationInfo = computed(() => ({
    current_page: pagination.current_page,
    per_page: pagination.per_page,
    last_page: pagination.last_page,
    total: pagination.total,
    from: pagination.from,
    to: pagination.to
  }));

  // Fetch sales from Backend API
  const fetchSales = async (customParams = {}, options = {}) => {
    const { preserveExistingOnError = false } = options;
    const requestId = ++latestSalesRequest;
    loading.value = true;
    error.value = '';
    errorMessage.value = '';
    if (!preserveExistingOnError) {
      tableState.value = 'skeleton';
    }

    try {
      const searchVal = customParams.search !== undefined
        ? customParams.search
        : (appliedFilters.search || appliedFilters.transactionNumber || appliedFilters.customerName || undefined);

      const params = {
        page: pagination.current_page,
        per_page: pagination.per_page,
        search: searchVal || undefined,
        ...customParams
      };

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

      const res = await posSalesService.getPosSales(params);
      if (requestId !== latestSalesRequest) {
        return { success: true, stale: true, data: [] };
      }

      const items = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : []);
      sales.value = items;
      hasServerResponse.value = true;

      if (res?.meta && typeof res.meta === 'object') {
        pagination.current_page = Number(res.meta.current_page ?? 1);
        pagination.per_page = Number(res.meta.per_page ?? pagination.per_page ?? 10);
        pagination.total = Number(res.meta.total ?? items.length);
        pagination.last_page = Math.max(
          1,
          Number(res.meta.last_page ?? Math.ceil(pagination.total / (pagination.per_page || 10)))
        );
        pagination.from = res.meta.from !== undefined && res.meta.from !== null
          ? Number(res.meta.from)
          : (items.length > 0 ? (pagination.current_page - 1) * pagination.per_page + 1 : 0);
        pagination.to = res.meta.to !== undefined && res.meta.to !== null
          ? Number(res.meta.to)
          : (items.length > 0 ? pagination.from + items.length - 1 : 0);
      } else {
        pagination.total = items.length;
        pagination.last_page = Math.max(1, Math.ceil(items.length / (pagination.per_page || 10)));
        pagination.from = items.length > 0 ? (pagination.current_page - 1) * pagination.per_page + 1 : 0;
        pagination.to = items.length > 0 ? pagination.from + items.length - 1 : 0;
      }

      error.value = '';
      errorMessage.value = '';
      tableState.value = items.length === 0 ? 'empty' : 'normal';
      return { success: true, data: items };
    } catch (err) {
      if (requestId !== latestSalesRequest) {
        return { success: false, stale: true, message: '' };
      }
      const normalized = normalizeApiError(err, 'Gagal memuat data transaksi kasir OTC.');
      error.value = normalized.message;
      errorMessage.value = normalized.message;

      if (!preserveExistingOnError) {
        sales.value = [];
        pagination.total = 0;
        pagination.last_page = 1;
        pagination.from = 0;
        pagination.to = 0;
        tableState.value = 'error';
      }

      return {
        success: false,
        status: normalized.status,
        message: normalized.message
      };
    } finally {
      if (requestId === latestSalesRequest) {
        loading.value = false;
      }
    }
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

  // Search master customers / employees
  const fetchCustomers = async (search = '') => {
    const requestId = ++latestCustomersRequest;
    customersLoading.value = true;
    customersError.value = '';
    try {
      const res = await posSalesService.getCustomers({ search, limit: 50 });
      if (requestId !== latestCustomersRequest) {
        return [];
      }
      const list = Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : []);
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
      return res.data || [];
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
      return toFailedResult(err, 'Gagal memuat detail data penjualan bebas.');
    }
  };

  // Update sale header
  const updateSale = async (id, payload) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: '' };
    }
    submitting.value = true;
    try {
      const res = await posSalesService.updatePosSale(id, payload);
      const updated = res?.data && !Array.isArray(res.data) ? res.data : res;
      if (updated && typeof updated === 'object' && updated.id != null) {
        const idx = sales.value.findIndex((s) => s.id === id);
        if (idx !== -1) {
          sales.value[idx] = { ...sales.value[idx], ...updated };
        }
      }
      const refreshRes = await fetchSales({}, { preserveExistingOnError: true });
      fetchSummary();
      return {
        success: true,
        data: updated,
        refreshFailed: refreshRes?.success === false,
        refreshMessage: refreshRes?.success === false ? refreshRes.message : ''
      };
    } catch (err) {
      return toFailedResult(err, 'Gagal memperbarui data penjualan bebas.');
    } finally {
      submitting.value = false;
    }
  };

  // Add detail item
  const addItem = async (posSaleId, payload) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: '' };
    }
    submitting.value = true;
    try {
      const res = await posSalesService.addItem(posSaleId, payload);
      return { success: true, data: res?.data ?? res };
    } catch (err) {
      return toFailedResult(err, 'Gagal menambahkan sediaan ke transaksi.');
    } finally {
      submitting.value = false;
    }
  };

  // Update detail item
  const updateItem = async (posSaleId, itemId, payload) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: '' };
    }
    submitting.value = true;
    try {
      const res = await posSalesService.updateItem(posSaleId, itemId, payload);
      return { success: true, data: res?.data ?? res };
    } catch (err) {
      return toFailedResult(err, 'Gagal memperbarui sediaan.');
    } finally {
      submitting.value = false;
    }
  };

  // Delete detail item
  const deleteItem = async (posSaleId, itemId) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: '' };
    }
    submitting.value = true;
    try {
      const res = await posSalesService.deleteItem(posSaleId, itemId);
      return { success: true, data: res?.data ?? res };
    } catch (err) {
      return toFailedResult(err, 'Gagal menghapus sediaan dari transaksi.');
    } finally {
      submitting.value = false;
    }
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

  // Actions
  const applyFilters = (newFilters) => {
    if (newFilters) {
      Object.assign(filters, newFilters);
      Object.assign(appliedFilters, newFilters);
    } else {
      Object.assign(appliedFilters, filters);
    }
    pagination.current_page = 1;
    return fetchSales();
  };

  const resetFilters = () => {
    Object.assign(filters, defaultFilters());
    Object.assign(appliedFilters, defaultFilters());
    pagination.current_page = 1;
    return fetchSales({ page: 1 });
  };

  const setSearch = (query = '') => {
    const normalized = typeof query === 'string' ? query : String(query || '');
    filters.search = normalized;
    appliedFilters.search = normalized;
    pagination.current_page = 1;
    return fetchSales({ search: normalized, page: 1 });
  };

  const setPage = (page, { fetch = true } = {}) => {
    if (page >= 1 && page <= paginationInfo.value.last_page) {
      pagination.current_page = page;
      if (fetch) {
        return fetchSales();
      }
    }
    return Promise.resolve({ success: true, data: sales.value });
  };

  const setPerPage = (count) => {
    pagination.per_page = Number(count) || 10;
    pagination.current_page = 1;
    return fetchSales();
  };

  const setTableState = (state) => {
    tableState.value = state;
    if (state === 'error') {
      const msg = 'Gagal memuat data transaksi kasir OTC. Silakan periksa koneksi atau coba lagi.';
      error.value = msg;
      errorMessage.value = msg;
    } else {
      error.value = '';
      errorMessage.value = '';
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

  // Create Sale
  const createSale = async (payload, isDraft) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: '' };
    }
    submitting.value = true;
    const resolvedIsDraft = isDraft !== undefined
      ? Boolean(isDraft)
      : Boolean(payload?.isDraft ?? payload?.is_draft ?? false);

    try {
      const res = await posSalesService.createPosSale({
        ...payload,
        isDraft: resolvedIsDraft
      });
      const createdData = extractValidCreatedSale(res);
      if (!createdData) {
        return {
          success: false,
          status: 502,
          message: 'Respons server tidak lengkap (ID atau status transaksi tidak ditemukan).',
          fieldErrors: {},
          isValidation: false
        };
      }

      sales.value.unshift(createdData);
      fetchSummary();
      return { success: true, data: createdData };
    } catch (err) {
      return toFailedResult(err, 'Gagal menyimpan data penjualan bebas.');
    } finally {
      submitting.value = false;
    }
  };

  // Void Sale (standalone cancel endpoint)
  const voidSale = async (id, reason) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: '' };
    }
    submitting.value = true;
    try {
      const res = await posSalesService.cancelPosSale(id, reason);
      const cancelledData = res?.data && !Array.isArray(res.data) ? res.data : null;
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
      return { success: true, data: cancelledData || res };
    } catch (err) {
      return toFailedResult(err, 'Gagal membatalkan transaksi.');
    } finally {
      submitting.value = false;
    }
  };

  // Delete Sale (standalone delete endpoint; does NOT fall back to cancel on 403)
  const deleteSale = async (id) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: '' };
    }
    submitting.value = true;
    try {
      const res = await posSalesService.deletePosSale(id);
      const idx = sales.value.findIndex((s) => s.id === id);
      if (idx !== -1) {
        sales.value.splice(idx, 1);
      }

      fetchSummary();
      return { success: true, data: res?.data ?? res };
    } catch (err) {
      return toFailedResult(err, 'Gagal menghapus data transaksi.');
    } finally {
      submitting.value = false;
    }
  };

  // Export CSV
  const exportSalesCsv = async () => {
    try {
      const blob = await posSalesService.exportCsv({
        transactionNumber: appliedFilters.transactionNumber,
        customerName: appliedFilters.customerName,
        startDate: appliedFilters.startDate,
        endDate: appliedFilters.endDate
      });

      const url = window.URL.createObjectURL(new Blob([blob], { type: 'text/csv' }));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `Daftar_Penjualan_OTC_${new Date().toISOString().slice(0, 10)}.csv`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
    } catch {
      // Fallback client-side CSV export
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
      const encodedUri = encodeURI(csvContent);
      const link = document.createElement('a');
      link.setAttribute('href', encodedUri);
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
