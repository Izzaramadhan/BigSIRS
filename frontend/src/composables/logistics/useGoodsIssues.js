import { ref, reactive, computed, onMounted, getCurrentInstance } from 'vue';
import goodsIssuesService from '@/services/logistics/goodsIssues.service';
import { formatDateDMY } from '@/utils/dateFormatters';
import { normalizeApiError } from '@/utils/http-error';
import { resolveGoodsIssueStatusCode } from '@/views/logistics/components/goodsIssue.helpers';

export { resolveGoodsIssueStatusCode };

export function useGoodsIssues({ autoInit = true } = {}) {
  const issues = ref([]);
  const warehouses = ref([]);
  const officers = ref([]);
  const purposes = ref([]);
  const catalogMedicines = ref([]);

  const loading = ref(false);
  const optionsLoading = ref(false);
  const submitting = ref(false);
  const error = ref(null);
  const optionsError = ref('');
  let latestIssuesRequest = 0;

  const defaultFilters = () => ({
    search: '',
    issueNumber: '',
    startDate: '',
    endDate: '',
    warehouse: 'Semua Gudang Asal',
    officer: 'Semua Petugas',
    purpose: 'Semua Keperluan',
    notes: ''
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

  // Summary Metrics
  const summary = ref({
    todayIssues: '0',
    todayUnit: 'Dokumen',
    todayNote: 'Disetujui hari ini (Shift 1 & 2)',
    totalItemOut: '0',
    totalItemUnit: 'Unit',
    totalItemNote: 'Akumulasi fisik bulan berjalan',
    damagedItem: '0',
    damagedUnit: 'Unit',
    damagedNote: 'Kerusakan kemasan & pecah',
    expiredItem: '0',
    expiredUnit: 'Unit',
    expiredNote: 'Karantina & pemusnahan BPOM'
  });

  // Paginated List (server-side pagination, so returns all current page items)
  const paginatedIssues = computed(() => issues.value);
  const filteredIssues = computed(() => issues.value);

  // Pagination Info for MasterDataPagination
  const paginationInfo = computed(() => ({
    current_page: pagination.current_page,
    per_page: pagination.per_page,
    last_page: pagination.last_page,
    total: pagination.total,
    from: pagination.from,
    to: pagination.to
  }));

  // Fetch summary
  const fetchSummary = async (params = {}) => {
    try {
      const res = await goodsIssuesService.getSummary(params);
      const data = res.data || res;
      summary.value = {
        todayIssues: data.todayIssues ?? '0',
        todayUnit: data.todayUnit ?? 'Dokumen',
        todayNote: data.todayNote ?? 'Disetujui hari ini (Shift 1 & 2)',
        totalItemOut: data.totalItemOut ?? '0',
        totalItemUnit: data.totalItemUnit ?? 'Unit',
        totalItemNote: data.totalItemNote ?? 'Akumulasi fisik bulan berjalan',
        damagedItem: data.damagedItem ?? '0',
        damagedUnit: data.damagedUnit ?? 'Unit',
        damagedNote: data.damagedNote ?? 'Kerusakan kemasan & pecah',
        expiredItem: data.expiredItem ?? '0',
        expiredUnit: data.expiredUnit ?? 'Unit',
        expiredNote: data.expiredNote ?? 'Karantina & pemusnahan BPOM'
      };
    } catch {
      // Retain existing summary if error
    }
  };

  // Fetch form reference options
  const fetchFormOptions = async () => {
    optionsLoading.value = true;
    optionsError.value = '';
    try {
      const res = await goodsIssuesService.getFormOptions();
      const data = res.data || res;
      warehouses.value = Array.isArray(data?.warehouses) ? data.warehouses : [];
      officers.value = Array.isArray(data?.officers) ? data.officers : [];
      purposes.value = Array.isArray(data?.purposes) ? data.purposes : [];
      return { success: true };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal memuat pilihan petugas dan referensi.');
      optionsError.value = normalized.message;
      return { success: false, message: optionsError.value };
    } finally {
      optionsLoading.value = false;
    }
  };

  // Fetch available warehouse stocks strictly via warehouse-specific endpoint
  const fetchAvailableStocks = async (warehouseNameOrId, customParams = {}) => {
    try {
      let resolvedWarehouseId = null;
      if (typeof warehouseNameOrId === 'number' || (!isNaN(Number(warehouseNameOrId)) && warehouseNameOrId !== '')) {
        resolvedWarehouseId = Number(warehouseNameOrId);
      } else if (typeof warehouseNameOrId === 'string' && warehouseNameOrId !== 'Semua Gudang Asal') {
        const found = warehouses.value.find((w) => (w.name || w) === warehouseNameOrId);
        if (found && found.id) {
          resolvedWarehouseId = Number(found.id);
        }
      }

      if (!resolvedWarehouseId) {
        catalogMedicines.value = [];
        return { success: false, message: 'Gudang belum dipilih.' };
      }

      const res = await goodsIssuesService.getAvailableStocks(resolvedWarehouseId, customParams);

      const rawItems = Array.isArray(res?.data)
        ? res.data
        : (Array.isArray(res) ? res : (res?.data?.data || []));

      catalogMedicines.value = rawItems.map((it) => {
        const stockId = it.stock_id ?? it.warehouse_stock_id ?? it.id;
        const medicineId = it.item_id ?? it.medicine_id ?? it.medicineId;
        const medicineName = it.item_name ?? it.medicine_name ?? it.medicineName ?? it.name;
        const medicineCode = it.item_code ?? it.medicine_code ?? it.medicineCode ?? it.code;
        const unitName = it.unit_name ?? it.unit ?? 'Unit';
        const batchNumber = it.batch_number ?? it.batchNumber ?? 'REG-BATCH';
        const expiredDate = it.expiry_date ?? it.expired_date ?? it.expiredDate ?? '2027-12-31';
        const availableStock = Number(it.available_stock ?? it.availableStock ?? 0);
        const price = Number(it.selling_price ?? it.price ?? it.unit_price ?? it.unitPrice ?? 0);

        return {
          id: stockId,
          stockId,
          stock_id: stockId,
          medicineId,
          medicine_id: medicineId,
          warehouseStockId: stockId,
          name: medicineName,
          medicineName,
          code: medicineCode,
          medicineCode,
          unit: unitName,
          unitName,
          defaultBatch: batchNumber,
          batchNumber,
          batch_number: batchNumber,
          expDate: expiredDate,
          expiry_date: expiredDate,
          expiredDate,
          availableStock,
          available_stock: availableStock,
          price,
          selling_price: price,
          unitPrice: price
        };
      });
      return { success: true };
    } catch (err) {
      catalogMedicines.value = [];
      const normalized = normalizeApiError(err, 'Gagal memuat persediaan gudang.');
      return { success: false, message: normalized.message };
    }
  };

  // Fetch goods issues list (ignores superseded search/filter responses)
  const fetchIssues = async (customParams = {}) => {
    const requestId = ++latestIssuesRequest;
    loading.value = true;
    error.value = null;
    try {
      const rawSearch = customParams.search !== undefined
        ? customParams.search
        : (appliedFilters.search || appliedFilters.issueNumber || '');
      const normalizedSearch = typeof rawSearch === 'string' ? rawSearch.trim() : '';

      const params = {
        page: customParams.page ?? pagination.current_page,
        per_page: customParams.per_page ?? pagination.per_page,
        search: normalizedSearch || undefined,
        startDate: appliedFilters.startDate || undefined,
        endDate: appliedFilters.endDate || undefined,
        warehouse: appliedFilters.warehouse !== 'Semua Gudang Asal' ? appliedFilters.warehouse : undefined,
        officer: appliedFilters.officer !== 'Semua Petugas' ? appliedFilters.officer : undefined,
        purpose: appliedFilters.purpose !== 'Semua Keperluan' ? appliedFilters.purpose : undefined,
        notes: appliedFilters.notes || undefined,
        ...customParams
      };

      const res = await goodsIssuesService.getGoodsIssues(params);
      if (requestId !== latestIssuesRequest) {
        return { success: true, stale: true };
      }

      issues.value = res?.data || [];

      if (res?.meta) {
        pagination.current_page = Number(res.meta.current_page) || 1;
        pagination.per_page = Number(res.meta.per_page) || pagination.per_page;
        pagination.last_page = Math.max(1, Number(res.meta.last_page) || 1);
        pagination.total = Number(res.meta.total) || 0;
        pagination.from = res.meta.from ?? (issues.value.length > 0 ? 1 : 0);
        pagination.to = res.meta.to ?? issues.value.length;
      } else {
        pagination.total = issues.value.length;
        pagination.from = issues.value.length > 0 ? 1 : 0;
        pagination.to = issues.value.length;
        pagination.last_page = 1;
      }
      return { success: true };
    } catch (err) {
      if (requestId !== latestIssuesRequest) {
        return { success: false, stale: true };
      }
      const normalized = normalizeApiError(err, 'Gagal memuat daftar pengeluaran barang');
      error.value = normalized.message;
      issues.value = [];
      return { success: false, message: error.value };
    } finally {
      if (requestId === latestIssuesRequest) {
        loading.value = false;
      }
    }
  };

  // Single-request search & filter handlers (always reset to page 1)
  const setSearch = (query = '') => {
    const normalized = typeof query === 'string' ? query.trim() : '';
    filters.search = normalized;
    appliedFilters.search = normalized;
    pagination.current_page = 1;
    return fetchIssues({ search: normalized, page: 1 });
  };

  const applyFilters = (newFilters) => {
    if (newFilters) {
      Object.assign(filters, newFilters);
      Object.assign(appliedFilters, newFilters);
    } else {
      Object.assign(appliedFilters, filters);
    }
    pagination.current_page = 1;
    return fetchIssues({ page: 1 });
  };

  const resetFilters = () => {
    Object.assign(filters, defaultFilters());
    Object.assign(appliedFilters, defaultFilters());
    pagination.current_page = 1;
    return fetchIssues({ search: '', page: 1 });
  };

  const setPage = (page) => {
    const target = Number(page);
    if (target >= 1 && target <= pagination.last_page && target !== pagination.current_page) {
      pagination.current_page = target;
      return fetchIssues({ page: target });
    }
    return Promise.resolve({ success: true, skipped: true });
  };

  const setPerPage = (count) => {
    pagination.per_page = Number(count);
    pagination.current_page = 1;
    return fetchIssues({ page: 1, per_page: Number(count) });
  };

  // Helper to generate next issue number preview
  const generateNextIssueNumber = () => {
    const now = new Date();
    const yearMonth = now.toISOString().slice(0, 7).replace('-', '');
    const seq = String(pagination.total + 1).padStart(4, '0');
    return `OUT-${yearMonth}-${seq}`;
  };

  // Create Issue (defaults to Draft when creating header without items)
  const createIssue = async (payload, isDraft = null) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: 'Permintaan sedang diproses.' };
    }
    submitting.value = true;
    try {
      const resolvedDraft = isDraft !== null
        ? Boolean(isDraft)
        : (Array.isArray(payload?.items) && payload.items.length > 0 ? Boolean(payload?.is_draft ?? payload?.isDraft ?? false) : true);

      const body = {
        ...payload,
        is_draft: resolvedDraft,
        isDraft: resolvedDraft
      };
      const res = await goodsIssuesService.createGoodsIssue(body);
      const refreshRes = await fetchIssues();
      return {
        success: true,
        data: res.data || res,
        refreshError: refreshRes?.success === false ? refreshRes.message : null
      };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal menyimpan pengeluaran barang');
      return {
        success: false,
        message: normalized.message,
        errors: normalized.fieldErrors || {},
        fieldErrors: normalized.fieldErrors || {}
      };
    } finally {
      submitting.value = false;
    }
  };

  // Update Draft Issue
  const updateIssue = async (id, payload, isDraft = true) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: 'Permintaan sedang diproses.' };
    }
    submitting.value = true;
    try {
      const body = {
        ...payload,
        is_draft: isDraft,
        isDraft: isDraft
      };
      const res = await goodsIssuesService.updateGoodsIssue(id, body);
      const refreshRes = await fetchIssues();
      return {
        success: true,
        data: res.data || res,
        refreshError: refreshRes?.success === false ? refreshRes.message : null
      };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal memperbarui draft pengeluaran barang');
      return {
        success: false,
        message: normalized.message,
        errors: normalized.fieldErrors || {},
        fieldErrors: normalized.fieldErrors || {}
      };
    } finally {
      submitting.value = false;
    }
  };

  // Finalize Draft Issue
  const finalizeIssue = async (id) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: 'Permintaan sedang diproses.' };
    }
    submitting.value = true;
    try {
      const res = await goodsIssuesService.finalizeGoodsIssue(id);
      const refreshRes = await fetchIssues();
      return {
        success: true,
        data: res.data || res,
        refreshError: refreshRes?.success === false ? refreshRes.message : null
      };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal memfinalisasi pengeluaran barang');
      return {
        success: false,
        message: normalized.message,
        errors: normalized.fieldErrors || {}
      };
    } finally {
      submitting.value = false;
    }
  };

  // Delete Draft Issue
  const deleteIssue = async (id) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: 'Permintaan sedang diproses.' };
    }
    submitting.value = true;
    try {
      await goodsIssuesService.deleteGoodsIssue(id);
      const refreshRes = await fetchIssues();
      return {
        success: true,
        refreshError: refreshRes?.success === false ? refreshRes.message : null
      };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal menghapus draft pengeluaran barang');
      return {
        success: false,
        message: normalized.message
      };
    } finally {
      submitting.value = false;
    }
  };

  // Get Single Goods Issue Detail
  const getGoodsIssue = async (id) => {
    loading.value = true;
    try {
      const res = await goodsIssuesService.getGoodsIssue(id);
      return { success: true, data: res.data || res };
    } catch (err) {
      return {
        success: false,
        message: err.response?.data?.message || 'Gagal memuat detail pengeluaran barang'
      };
    } finally {
      loading.value = false;
    }
  };

  // Add Item to Goods Issue
  const addItem = async (goodsIssueId, payload) => {
    submitting.value = true;
    try {
      const res = await goodsIssuesService.addItem(goodsIssueId, payload);
      return { success: true, data: res.data || res };
    } catch (err) {
      const normalized = normalizeApiError(err);
      return {
        success: false,
        message: normalized.message || 'Gagal menambahkan sediaan pengeluaran',
        errors: normalized.fieldErrors || {}
      };
    } finally {
      submitting.value = false;
    }
  };

  // Update Item in Goods Issue
  const updateItem = async (goodsIssueId, itemId, payload) => {
    submitting.value = true;
    try {
      const res = await goodsIssuesService.updateItem(goodsIssueId, itemId, payload);
      return { success: true, data: res.data || res };
    } catch (err) {
      const normalized = normalizeApiError(err);
      return {
        success: false,
        message: normalized.message || 'Gagal memperbarui sediaan pengeluaran',
        errors: normalized.fieldErrors || {}
      };
    } finally {
      submitting.value = false;
    }
  };

  // Delete Item from Goods Issue
  const deleteItem = async (goodsIssueId, itemId) => {
    submitting.value = true;
    try {
      const res = await goodsIssuesService.deleteItem(goodsIssueId, itemId);
      return { success: true, data: res.data || res };
    } catch (err) {
      const normalized = normalizeApiError(err);
      return { success: false, message: normalized.message || 'Gagal menghapus sediaan pengeluaran' };
    } finally {
      submitting.value = false;
    }
  };

  // Format Date to DD-MM-YYYY
  const formatDateIndo = (dateStr) => {
    if (typeof dateStr === 'string' && /^\d{2}-\d{2}-\d{4}$/.test(dateStr.trim())) {
      return dateStr.trim();
    }
    return formatDateDMY(dateStr, '-');
  };

  // Format Currency to Rupiah
  const formatRupiah = (val) => {
    const num = Number(val) || 0;
    return 'Rp ' + Math.round(num).toLocaleString('id-ID');
  };

  // Cancel Issue
  const cancelIssue = async (id, reason) => {
    if (submitting.value) {
      return { success: false, inFlight: true, message: 'Permintaan sedang diproses.' };
    }
    submitting.value = true;
    try {
      const res = await goodsIssuesService.cancelGoodsIssue(id, reason);
      const refreshRes = await fetchIssues();
      return {
        success: true,
        data: res.data || res,
        refreshError: refreshRes?.success === false ? refreshRes.message : null
      };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Gagal membatalkan transaksi pengeluaran barang');
      return {
        success: false,
        message: normalized.message,
        errors: normalized.fieldErrors || {}
      };
    } finally {
      submitting.value = false;
    }
  };

  // Export CSV
  const exportIssuesCsv = async () => {
    try {
      const params = {
        search: appliedFilters.issueNumber || undefined,
        start_date: appliedFilters.startDate || undefined,
        end_date: appliedFilters.endDate || undefined,
        warehouse: appliedFilters.warehouse !== 'Semua Gudang Asal' ? appliedFilters.warehouse : undefined,
        officer: appliedFilters.officer !== 'Semua Petugas' ? appliedFilters.officer : undefined,
        purpose: appliedFilters.purpose !== 'Semua Keperluan' ? appliedFilters.purpose : undefined
      };

      const blob = await goodsIssuesService.exportCsv(params);
      const url = window.URL.createObjectURL(new Blob([blob], { type: 'text/csv;charset=utf-8;' }));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `Daftar_Pengeluaran_Barang_${new Date().toISOString().slice(0, 10)}.csv`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      return { success: true };
    } catch {
      return { success: false, message: 'Gagal mengekspor data ke file CSV' };
    }
  };

  // Initialize on mount if called inside component setup with autoInit enabled
  if (autoInit && getCurrentInstance()) {
    onMounted(async () => {
      await Promise.allSettled([fetchFormOptions(), fetchIssues()]);
    });
  }

  return {
    issues,
    warehouses,
    officers,
    purposes,
    catalogMedicines,
    loading,
    optionsLoading,
    submitting,
    error,
    optionsError,
    filters,
    appliedFilters,
    pagination,
    summary,
    filteredIssues,
    paginatedIssues,
    paginationInfo,
    fetchIssues,
    fetchSummary,
    fetchFormOptions,
    fetchAvailableStocks,
    setSearch,
    applyFilters,
    resetFilters,
    setPage,
    setPerPage,
    generateNextIssueNumber,
    createIssue,
    updateIssue,
    finalizeIssue,
    deleteIssue,
    cancelIssue,
    exportIssuesCsv,
    getGoodsIssue,
    addItem,
    updateItem,
    deleteItem,
    formatDateIndo,
    formatRupiah
  };
}
