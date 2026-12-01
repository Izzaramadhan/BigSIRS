import { ref, reactive, computed } from 'vue';
import { invoicesService } from '@/services/logistics/invoices.service';
import { useCrudResource } from '@/composables/core/useCrudResource';
import { formatDateShort } from '@/utils/dateFormatters';
import { normalizeApiError } from '@/utils/http-error';
import {
  createLaravelMetaBridge,
  downloadCsvBlob,
  extractLookupArray,
  toCrudActionResult,
  toLaravelPaginationInfo
} from './logisticsCrud.helpers';

export function useInvoices() {
  const suppliers = ref([]);
  const medicines = ref([]);
  const warehouses = ref([]);
  const referenceError = ref(null);

  const defaultFilters = () => ({
    invoiceNumber: '',
    supplierId: '',
    status: '',
    invoiceDateStart: '',
    invoiceDateEnd: '',
    dueDateStart: '',
    dueDateEnd: '',
    search: ''
  });

  const filters = reactive(defaultFilters());
  const appliedFilters = reactive(defaultFilters());

  const serverSummary = ref(null);
  const summaryError = ref('');
  let latestSummaryRequest = 0;

  const sort = reactive({
    column: 'invoiceDate',
    direction: 'desc'
  });

  const cleanParams = (raw = {}) =>
    Object.fromEntries(
      Object.entries(raw).filter(([, value]) => value !== undefined && value !== null && value !== '')
    );

  const buildInvoiceQueryParams = ({
    includePagination = true,
    includeSort = true,
    overrides = {}
  } = {}) => {
    const base = {
      search: typeof appliedFilters.search === 'string' ? appliedFilters.search.trim() : appliedFilters.search,
      invoice_number:
        typeof appliedFilters.invoiceNumber === 'string'
          ? appliedFilters.invoiceNumber.trim()
          : appliedFilters.invoiceNumber,
      supplier_id: appliedFilters.supplierId,
      status: appliedFilters.status,
      invoice_date_start: appliedFilters.invoiceDateStart,
      invoice_date_end: appliedFilters.invoiceDateEnd,
      due_date_start: appliedFilters.dueDateStart,
      due_date_end: appliedFilters.dueDateEnd
    };

    if (includeSort) {
      base.sortBy = sort.column;
      base.sortDir = sort.direction;
    }

    if (includePagination) {
      base.page = crud.meta.page;
      base.per_page = crud.meta.perPage;
    }

    return cleanParams({ ...base, ...overrides });
  };

  const normalizeInvoiceItem = (it, idx) => ({
    id: it.id || idx + 1,
    medicineId: it.medicineId ?? it.medicine_id ?? it.item_id ?? '',
    medicineName: it.medicineName ?? it.medicine_name ?? '',
    medicineCode: it.medicineCode ?? it.medicine_code ?? '',
    batchNumber: it.batchNumber ?? it.batch_number ?? '',
    expiredDate: it.expiredDate ?? it.expired_date ?? null,
    quantity: Number(it.quantity) || 1,
    unit: it.unit || 'Box',
    isRepack: Boolean(it.isRepack ?? it.is_repack),
    price: Number(it.price ?? it.unitPrice ?? it.unit_price) || 0,
    discountType: it.discountType ?? it.discount_type ?? 'percentage',
    discount: Number(it.discount ?? it.discount_value) || 0,
    margin: it.margin != null ? Number(it.margin) : 0.28,
    subtotal: Number(it.subtotal) || 0
  });

  const normalizeInvoiceRecord = (raw, payload = null, prev = null) => {
    const resolvedStatus = raw.status ?? payload?.status ?? prev?.status ?? 'Belum Lunas';
    const isPaid = resolvedStatus === 'Lunas';
    const supplierId = Number(raw.supplierId ?? raw.supplier_id ?? payload?.supplierId ?? prev?.supplierId);
    const supplier = suppliers.value.find((s) => Number(s.id) === supplierId);
    const rawItems = raw.items || payload?.items || prev?.items || [];

    return {
      ...prev,
      id: raw.id ?? prev?.id,
      invoiceNumber: raw.invoiceNumber ?? raw.invoice_number ?? payload?.invoiceNumber ?? prev?.invoiceNumber ?? '',
      referenceNumber:
        raw.referenceNumber ?? raw.reference_number ?? payload?.referenceNumber ?? prev?.referenceNumber ?? '',
      invoiceDate: raw.invoiceDate ?? raw.invoice_date ?? payload?.invoiceDate ?? prev?.invoiceDate ?? '',
      dueDate: isPaid ? null : (raw.dueDate ?? raw.due_date ?? payload?.dueDate ?? prev?.dueDate ?? null),
      supplierId,
      supplierName:
        raw.supplierName ??
        raw.supplier_name ??
        supplier?.name ??
        payload?.supplierName ??
        prev?.supplierName ??
        'Supplier',
      supplierCity: raw.supplierCity ?? raw.supplier_city ?? supplier?.city ?? prev?.supplierCity ?? '',
      supplierNpwp: raw.supplierNpwp ?? raw.supplier_npwp ?? supplier?.npwp ?? prev?.supplierNpwp ?? '',
      supplierPhone: raw.supplierPhone ?? raw.supplier_phone ?? supplier?.phone ?? prev?.supplierPhone ?? '',
      warehouseId: Number(raw.warehouseId ?? raw.warehouse_id ?? prev?.warehouseId ?? 1),
      warehouseName: raw.warehouseName ?? raw.warehouse_name ?? prev?.warehouseName ?? 'Gudang Utama',
      status: resolvedStatus,
      taxType: raw.taxType ?? raw.tax_type ?? payload?.taxType ?? prev?.taxType ?? 'non_tax',
      taxRate: Number(raw.taxRate ?? raw.tax_rate ?? payload?.taxRate ?? prev?.taxRate ?? 0),
      notes: raw.notes ?? payload?.notes ?? prev?.notes ?? '',
      paidAt: raw.paidAt ?? raw.paid_at ?? (isPaid ? (prev?.paidAt || new Date().toISOString().split('T')[0]) : null),
      subtotalAmount: Number(raw.subtotalAmount ?? raw.subtotal_amount ?? prev?.subtotalAmount) || 0,
      discountAmount: Number(raw.discountAmount ?? raw.discount_amount ?? prev?.discountAmount) || 0,
      taxAmount: Number(raw.taxAmount ?? raw.tax_amount ?? prev?.taxAmount) || 0,
      totalAmount: Number(raw.totalAmount ?? raw.total_amount ?? payload?.totalAmount ?? prev?.totalAmount) || 0,
      paidAmount: Number(raw.paidAmount ?? raw.paid_amount ?? prev?.paidAmount) || 0,
      items: Array.isArray(rawItems) ? rawItems.map(normalizeInvoiceItem) : []
    };
  };

  const serializeInvoicePayload = (payload) => {
    const isPaid = payload.status === 'Lunas';

    return {
      invoiceNumber: payload.invoiceNumber,
      invoiceDate: payload.invoiceDate,
      dueDate: isPaid ? null : (payload.dueDate || null),
      supplierId: Number(payload.supplierId),
      status: payload.status || 'Belum Lunas',
      taxType: payload.taxType || 'non_tax',
      taxRate: Number(payload.taxRate) || 0,
      notes: payload.notes || '',
      totalAmount: Number(payload.totalAmount) || 0,
      items: (payload.items || []).map((it) => ({
        medicineId: it.medicineId,
        medicineName: it.medicineName,
        batchNumber: it.batchNumber || it.batch_number || '',
        expiredDate: it.expiredDate || it.expired_date || null,
        quantity: Number(it.quantity) || 1,
        unit: it.unit || 'Box',
        isRepack: Boolean(it.isRepack ?? it.is_repack),
        price: Number(it.price) || 0,
        discountType: it.discountType || it.discount_type || 'percentage',
        discount: Number(it.discount) || 0,
        margin: it.margin != null ? Number(it.margin) : 0.28,
        subtotal: Number(it.subtotal) || 0
      }))
    };
  };

  const crud = useCrudResource(invoicesService, {
    label: 'faktur',
    sort,
    strictMeta: true,
    clearOnError: true,
    guardInFlight: true,
    transformItem: (inv) => normalizeInvoiceRecord(inv),
    buildParams: ({ overrides }) => buildInvoiceQueryParams({ overrides })
  });

  const invoices = crud.items;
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

  // Check if a due date is overdue compared to real current date
  const isOverdue = (dueDate, status) => {
    if (status === 'Lunas' || !dueDate) return false;
    const due = new Date(dueDate);
    const now = new Date();
    due.setHours(0, 0, 0, 0);
    now.setHours(0, 0, 0, 0);
    return due < now;
  };

  const getDueStatusText = (invoice) => {
    if (!invoice || invoice.status === 'Lunas' || !invoice.dueDate) {
      return '';
    }

    const due = new Date(invoice.dueDate);
    if (isNaN(due.getTime())) return '';
    const now = new Date();
    due.setHours(0, 0, 0, 0);
    now.setHours(0, 0, 0, 0);

    const diffTime = due.getTime() - now.getTime();
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

    if (diffDays < 0) {
      return `(Lewat ${Math.abs(diffDays)} hari)`;
    }
    if (diffDays === 0) {
      return '(Jatuh tempo hari ini)';
    }
    return `(Sisa ${diffDays} hari)`;
  };

  const createEmptySummary = () => ({
    totalCount: 0,
    totalAmount: 0,
    paidCount: 0,
    paidAmount: 0,
    paidPercentage: '0',
    unpaidCount: 0,
    unpaidAmount: 0,
    unpaidPercentage: '0',
    overdueCount: 0
  });

  // Server-authoritative aggregate summary across all pages & active filters
  const summary = computed(() => {
    if (error.value) {
      return createEmptySummary();
    }
    return serverSummary.value || createEmptySummary();
  });

  // Server returns pre-filtered, pre-sorted, paginated page slices
  const filteredInvoices = computed(() => invoices.value);
  const sortedInvoices = computed(() => invoices.value);
  const paginatedInvoices = computed(() => invoices.value);

  const normalizeSummaryPayload = (raw) => {
    const payload = raw?.data && !('totalCount' in raw) && !('total_count' in raw) ? raw.data : raw;
    if (!payload || typeof payload !== 'object') {
      return null;
    }
    if (!('totalCount' in payload) && !('total_count' in payload)) {
      return null;
    }

    const totalCount = Number(payload.totalCount ?? payload.total_count ?? 0);
    const totalAmount = Number(payload.totalAmount ?? payload.total_amount ?? 0);
    const paidCount = Number(payload.paidCount ?? payload.paid_count ?? 0);
    const paidAmount = Number(payload.paidAmount ?? payload.paid_amount ?? 0);
    const unpaidCount = Number(payload.unpaidCount ?? payload.unpaid_count ?? 0);
    const unpaidAmount = Number(payload.unpaidAmount ?? payload.unpaid_amount ?? 0);
    const overdueCount = Number(payload.overdueCount ?? payload.overdue_count ?? 0);

    return {
      totalCount,
      totalAmount,
      paidCount,
      paidAmount,
      paidPercentage: String(
        payload.paidPercentage ??
          payload.paid_percentage ??
          (totalCount > 0 ? ((paidCount / totalCount) * 100).toFixed(1) : '0')
      ),
      unpaidCount,
      unpaidAmount,
      unpaidPercentage: String(
        payload.unpaidPercentage ??
          payload.unpaid_percentage ??
          (totalCount > 0 ? ((unpaidCount / totalCount) * 100).toFixed(1) : '0')
      ),
      overdueCount
    };
  };

  const fetchSummary = async (customParams = {}) => {
    const requestId = ++latestSummaryRequest;
    summaryError.value = '';

    try {
      const params = buildInvoiceQueryParams({
        includePagination: false,
        includeSort: false,
        overrides: customParams
      });
      const res = await invoicesService.getSummary(params);
      if (requestId !== latestSummaryRequest) {
        return { success: false, stale: true };
      }

      const normalized = normalizeSummaryPayload(res);
      serverSummary.value = normalized || null;
      return { success: true, data: normalized };
    } catch (err) {
      if (requestId !== latestSummaryRequest) {
        return { success: false, stale: true };
      }
      const normalizedErr = normalizeApiError(err, 'Ringkasan faktur gagal dimuat.');
      summaryError.value = normalizedErr.message;
      return { success: false, error: normalizedErr };
    }
  };

  const fetchInvoices = async (arg1 = {}, arg2 = {}) => {
    const isArg1Options =
      arg1 &&
      typeof arg1 === 'object' &&
      ('manageLoading' in arg1 || 'preserveRowsOnError' in arg1 || 'keepRowsOnError' in arg1);
    const customParams = isArg1Options ? {} : arg1 || {};
    const options = isArg1Options ? arg1 : arg2 || {};
    const manageLoading = options.manageLoading ?? true;
    const preserveRowsOnError = options.preserveRowsOnError ?? options.keepRowsOnError ?? false;

    const res = await crud.fetchItems({
      manageLoading,
      preserveRowsOnError,
      params: customParams
    });

    if (res.stale) {
      return { success: false, stale: true };
    }
    if (!res.ok) {
      if (!preserveRowsOnError) {
        serverSummary.value = null;
      }
      return { success: false, error: res.error };
    }
    return {
      success: true,
      data: invoices.value,
      meta: paginationInfo.value
    };
  };

  const setPage = (page) => {
    const target = Number(page);
    if (target >= 1 && target <= paginationInfo.value.last_page && target !== crud.meta.page) {
      crud.meta.page = target;
      return fetchInvoices({ page: target });
    }
    return Promise.resolve({ success: false, ignored: true });
  };

  const setPerPage = (perPage) => {
    const parsed = Number(perPage) || 10;
    crud.meta.perPage = parsed;
    crud.meta.page = 1;
    return fetchInvoices({ page: 1, per_page: parsed });
  };

  const setSort = (column) => {
    if (sort.column === column) {
      sort.direction = sort.direction === 'asc' ? 'desc' : 'asc';
    } else {
      sort.column = column;
      sort.direction = 'asc';
    }
    crud.meta.page = 1;
    return fetchInvoices({ page: 1, sortBy: sort.column, sortDir: sort.direction });
  };

  const applyFilters = (newFilters) => {
    if (newFilters && typeof newFilters === 'object') {
      Object.assign(filters, newFilters);
    }
    Object.assign(appliedFilters, {
      search: typeof filters.search === 'string' ? filters.search.trim() : '',
      invoiceNumber: typeof filters.invoiceNumber === 'string' ? filters.invoiceNumber.trim() : '',
      supplierId: filters.supplierId || '',
      status: filters.status || '',
      invoiceDateStart: filters.invoiceDateStart || '',
      invoiceDateEnd: filters.invoiceDateEnd || '',
      dueDateStart: filters.dueDateStart || '',
      dueDateEnd: filters.dueDateEnd || ''
    });
    crud.meta.page = 1;
    fetchSummary();
    return fetchInvoices({ page: 1 });
  };

  const resetFilters = () => {
    Object.assign(filters, defaultFilters());
    Object.assign(appliedFilters, defaultFilters());
    crud.meta.page = 1;
    fetchSummary();
    return fetchInvoices({ page: 1 });
  };

  const setSearch = (query = '') => {
    const normalized = typeof query === 'string' ? query.trim() : '';
    filters.search = query ?? '';
    appliedFilters.search = normalized;
    crud.meta.page = 1;
    fetchSummary({ search: normalized || undefined });
    return fetchInvoices({ search: normalized || undefined, page: 1 });
  };

  const fetchSuppliers = async () => {
    try {
      const res = await invoicesService.getSuppliersLookup();
      suppliers.value = extractLookupArray(res).map((s) => ({
        id: s.id,
        name: s.name,
        city: s.address || s.city || '',
        npwp: s.phone || s.npwp || '',
        phone: s.phone || ''
      }));
      return { success: true };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Data pemasok gagal dimuat.');
      suppliers.value = [];
      return { success: false, error: normalized };
    }
  };

  const fetchMedicines = async () => {
    try {
      const res = await invoicesService.getMedicinesLookup();
      medicines.value = extractLookupArray(res).map((m) => ({
        id: m.id,
        code: m.code || `MED-${m.id}`,
        name: m.name,
        generic_name: m.generic_name || '',
        kfa_code: m.kfa_code || '',
        unit: m.unit || 'Box',
        price: Number(m.price) || 0
      }));
      return { success: true };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Data obat gagal dimuat.');
      medicines.value = [];
      return { success: false, error: normalized };
    }
  };

  const fetchWarehouses = async () => {
    try {
      const res = await invoicesService.getWarehousesLookup();
      warehouses.value = extractLookupArray(res).map((w) => ({
        id: w.id,
        name: w.name,
        code: w.code || ''
      }));
      return { success: true };
    } catch (err) {
      warehouses.value = [];
      return { success: false, error: normalizeApiError(err, 'Data gudang gagal dimuat.') };
    }
  };

  const loadInitialData = async () => {
    loading.value = true;
    crud.loadError.value = '';
    referenceError.value = null;
    crud.refreshError.value = '';

    try {
      const [suppliersRes, medicinesRes] = await Promise.all([
        fetchSuppliers(),
        fetchMedicines(),
        fetchWarehouses(),
        fetchInvoices({ manageLoading: false }),
        fetchSummary()
      ]);

      const failedRefs = [];
      if (suppliersRes && !suppliersRes.success) failedRefs.push('pemasok');
      if (medicinesRes && !medicinesRes.success) failedRefs.push('obat');
      if (failedRefs.length > 0) {
        referenceError.value = `Data referensi ${failedRefs.join(' dan ')} gagal dimuat.`;
      }
    } finally {
      loading.value = false;
    }
  };

  const addInvoice = async (payload) => {
    const res = await crud.create(serializeInvoicePayload(payload), {
      beforeRefresh: () => {
        crud.meta.page = 1;
      }
    });
    if (res.ok) {
      await fetchSummary();
    }
    return toCrudActionResult(res, (record) => normalizeInvoiceRecord(record, payload));
  };

  const updateInvoice = async (id, payload) => {
    const prev = invoices.value.find((i) => Number(i.id) === Number(id)) || null;
    const res = await crud.update(id, serializeInvoicePayload(payload), {
      beforeRefresh: (raw) => {
        if (!prev) return;
        const idx = invoices.value.findIndex((i) => Number(i.id) === Number(id));
        if (idx !== -1) {
          invoices.value[idx] = normalizeInvoiceRecord(raw?.data ?? raw ?? {}, payload, prev);
        }
      }
    });
    if (res.ok) {
      await fetchSummary();
    }
    return toCrudActionResult(res, (record) => normalizeInvoiceRecord(record, payload, prev));
  };

  const deleteInvoice = async (id) => {
    const res = await crud.remove(id);
    if (res.ok) {
      await fetchSummary();
    }
    return toCrudActionResult(res);
  };

  const formatRupiah = (value) => {
    if (value === undefined || value === null) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
      style: 'currency',
      currency: 'IDR',
      minimumFractionDigits: 0,
      maximumFractionDigits: 0
    }).format(value);
  };

  const formatDateIndo = (dateStr) => formatDateShort(dateStr, '-');

  const exportInvoicesCsv = async () => {
    try {
      const params = buildInvoiceQueryParams({
        includePagination: false,
        includeSort: true
      });
      const blob = await invoicesService.exportCsv(params);
      downloadCsvBlob(blob, `Data_Faktur_${new Date().toISOString().split('T')[0]}.csv`);
      return true;
    } catch {
      return false;
    }
  };

  return {
    invoices,
    suppliers,
    medicines,
    warehouses,
    filters,
    appliedFilters,
    sort,
    pagination,
    paginationInfo,
    loading,
    submitting,
    error,
    referenceError,
    summaryError,
    refreshError,
    summary,
    filteredInvoices,
    sortedInvoices,
    paginatedInvoices,
    isOverdue,
    getDueStatusText,
    setPage,
    setPerPage,
    setSort,
    setSearch,
    applyFilters,
    resetFilters,
    fetchInvoices,
    fetchSummary,
    fetchSuppliers,
    fetchMedicines,
    fetchWarehouses,
    loadInitialData,
    addInvoice,
    updateInvoice,
    deleteInvoice,
    formatRupiah,
    formatDateIndo,
    exportInvoicesCsv
  };
}
