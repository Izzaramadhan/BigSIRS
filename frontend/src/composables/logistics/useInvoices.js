import { ref, reactive, computed } from 'vue';
import { invoicesService } from '@/services/logistics/invoices.service';
import { formatDateShort } from '@/utils/dateFormatters';
import { normalizeApiError } from '@/utils/http-error';

export function useInvoices() {
  const invoices = ref([]);
  const suppliers = ref([]);
  const medicines = ref([]);
  const warehouses = ref([]);

  const loading = ref(false);
  const submitting = ref(false);
  const error = ref(null);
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

  const sort = reactive({
    column: 'invoiceDate',
    direction: 'desc'
  });

  const pagination = reactive({
    current_page: 1,
    per_page: 10
  });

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
    } else if (diffDays === 0) {
      return '(Jatuh tempo hari ini)';
    } else {
      return `(Sisa ${diffDays} hari)`;
    }
  };

  // Summary statistics computed automatically from invoices
  const summary = computed(() => {
    const all = invoices.value;
    const totalCount = all.length;
    const totalAmount = all.reduce((sum, inv) => sum + (Number(inv.totalAmount) || 0), 0);

    const paidList = all.filter((inv) => inv.status === 'Lunas');
    const paidCount = paidList.length;
    const paidAmount = paidList.reduce((sum, inv) => sum + (Number(inv.totalAmount) || 0), 0);
    const paidPercentage = totalCount > 0 ? ((paidCount / totalCount) * 100).toFixed(1) : '0';

    const unpaidList = all.filter((inv) => inv.status !== 'Lunas');
    const unpaidCount = unpaidList.length;
    const unpaidAmount = unpaidList.reduce((sum, inv) => sum + (Number(inv.totalAmount) || 0), 0);
    const unpaidPercentage = totalCount > 0 ? ((unpaidCount / totalCount) * 100).toFixed(1) : '0';

    const overdueCount = unpaidList.filter((inv) => isOverdue(inv.dueDate, inv.status)).length;

    return {
      totalCount,
      totalAmount,
      paidCount,
      paidAmount,
      paidPercentage,
      unpaidCount,
      unpaidAmount,
      unpaidPercentage,
      overdueCount
    };
  });

  // Filtered list
  const filteredInvoices = computed(() => {
    let result = [...invoices.value];

    // Applied filters
    if (appliedFilters.invoiceNumber) {
      const q = appliedFilters.invoiceNumber.toLowerCase().trim();
      result = result.filter(
        (inv) =>
          (inv.invoiceNumber && inv.invoiceNumber.toLowerCase().includes(q)) ||
          (inv.referenceNumber && inv.referenceNumber.toLowerCase().includes(q))
      );
    }

    if (appliedFilters.supplierId) {
      result = result.filter(
        (inv) => String(inv.supplierId) === String(appliedFilters.supplierId)
      );
    }

    if (appliedFilters.status) {
      result = result.filter((inv) => inv.status === appliedFilters.status);
    }

    if (appliedFilters.invoiceDateStart) {
      result = result.filter((inv) => inv.invoiceDate >= appliedFilters.invoiceDateStart);
    }

    if (appliedFilters.invoiceDateEnd) {
      result = result.filter((inv) => inv.invoiceDate <= appliedFilters.invoiceDateEnd);
    }

    if (appliedFilters.dueDateStart) {
      result = result.filter((inv) => inv.dueDate >= appliedFilters.dueDateStart);
    }

    if (appliedFilters.dueDateEnd) {
      result = result.filter((inv) => inv.dueDate <= appliedFilters.dueDateEnd);
    }

    // Search within results (instant search)
    if (filters.search) {
      const sq = filters.search.toLowerCase().trim();
      result = result.filter((inv) => {
        return (
          (inv.invoiceNumber && inv.invoiceNumber.toLowerCase().includes(sq)) ||
          (inv.referenceNumber && inv.referenceNumber.toLowerCase().includes(sq)) ||
          (inv.supplierName && inv.supplierName.toLowerCase().includes(sq)) ||
          (inv.notes && inv.notes.toLowerCase().includes(sq)) ||
          (inv.items && inv.items.some((item) => item.medicineName && item.medicineName.toLowerCase().includes(sq)))
        );
      });
    }

    return result;
  });

  // Sorted list
  const sortedInvoices = computed(() => {
    const list = [...filteredInvoices.value];
    const { column, direction } = sort;
    const modifier = direction === 'asc' ? 1 : -1;

    return list.sort((a, b) => {
      let valA = a[column];
      let valB = b[column];

      if (column === 'totalAmount') {
        return (Number(valA) - Number(valB)) * modifier;
      }

      if (typeof valA === 'string') {
        return valA.localeCompare(valB || '') * modifier;
      }

      if (valA < valB) return -1 * modifier;
      if (valA > valB) return 1 * modifier;
      return 0;
    });
  });

  // Paginated list
  const paginatedInvoices = computed(() => {
    const start = (pagination.current_page - 1) * pagination.per_page;
    const end = start + pagination.per_page;
    return sortedInvoices.value.slice(start, end);
  });

  // Pagination info
  const paginationInfo = computed(() => {
    const total = sortedInvoices.value.length;
    const perPage = pagination.per_page;
    const lastPage = Math.max(1, Math.ceil(total / perPage));
    const currentPage = Math.min(pagination.current_page, lastPage);
    const from = total === 0 ? 0 : (currentPage - 1) * perPage + 1;
    const to = total === 0 ? 0 : Math.min(currentPage * perPage, total);

    return {
      current_page: currentPage,
      per_page: perPage,
      last_page: lastPage,
      total,
      from,
      to
    };
  });

  const setPage = (page) => {
    if (page >= 1 && page <= paginationInfo.value.last_page) {
      pagination.current_page = page;
    }
  };

  const setPerPage = (perPage) => {
    pagination.per_page = Number(perPage);
    pagination.current_page = 1;
  };

  const setSort = (column) => {
    if (sort.column === column) {
      sort.direction = sort.direction === 'asc' ? 'desc' : 'asc';
    } else {
      sort.column = column;
      sort.direction = 'asc';
    }
    pagination.current_page = 1;
  };

  const applyFilters = () => {
    loading.value = true;
    Object.assign(appliedFilters, {
      invoiceNumber: filters.invoiceNumber,
      supplierId: filters.supplierId,
      status: filters.status,
      invoiceDateStart: filters.invoiceDateStart,
      invoiceDateEnd: filters.invoiceDateEnd,
      dueDateStart: filters.dueDateStart,
      dueDateEnd: filters.dueDateEnd
    });
    pagination.current_page = 1;
    setTimeout(() => {
      loading.value = false;
    }, 150);
  };

  const resetFilters = () => {
    Object.assign(filters, defaultFilters());
    Object.assign(appliedFilters, defaultFilters());
    pagination.current_page = 1;
  };

  const extractListPayload = (res) => {
    if (Array.isArray(res)) return res;
    if (Array.isArray(res?.data)) return res.data;
    return null;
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
      referenceNumber: raw.referenceNumber ?? raw.reference_number ?? payload?.referenceNumber ?? prev?.referenceNumber ?? '',
      invoiceDate: raw.invoiceDate ?? raw.invoice_date ?? payload?.invoiceDate ?? prev?.invoiceDate ?? '',
      dueDate: isPaid ? null : (raw.dueDate ?? raw.due_date ?? payload?.dueDate ?? prev?.dueDate ?? null),
      supplierId,
      supplierName: raw.supplierName ?? raw.supplier_name ?? supplier?.name ?? payload?.supplierName ?? prev?.supplierName ?? 'Supplier',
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

  const toFailedResult = (err, fallbackMessage) => {
    const normalized = normalizeApiError(
      err,
      err?.response?.status === 422 ? 'Validasi formulir gagal.' : fallbackMessage
    );

    return {
      success: false,
      status: normalized.status,
      message: normalized.message,
      errors: normalized.fieldErrors,
      fieldErrors: normalized.fieldErrors,
      isValidation: normalized.isValidation,
      error: normalized
    };
  };

  /**
   * Fetch active suppliers from backend database lookup
   */
  const fetchSuppliers = async () => {
    try {
      const res = await invoicesService.getSuppliersLookup();
      const list = extractListPayload(res) || [];
      suppliers.value = list.map((s) => ({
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

  /**
   * Fetch active medicines from backend database lookup
   */
  const fetchMedicines = async () => {
    try {
      const res = await invoicesService.getMedicinesLookup();
      const list = extractListPayload(res) || [];
      medicines.value = list.map((m) => ({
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

  /**
   * Fetch all invoices from backend database
   */
  const fetchInvoices = async ({ manageLoading = true } = {}) => {
    if (manageLoading) {
      loading.value = true;
    }
    error.value = null;

    try {
      const res = await invoicesService.getInvoices({ per_page: 'all' });
      const items = extractListPayload(res) || [];
      invoices.value = items.map((inv) => normalizeInvoiceRecord(inv));
      return { success: true, data: invoices.value };
    } catch (err) {
      const normalized = normalizeApiError(err, 'Data faktur gagal dimuat.');
      error.value = normalized.message;
      invoices.value = [];
      return { success: false, error: normalized };
    } finally {
      if (manageLoading) {
        loading.value = false;
      }
    }
  };

  /**
   * Fetch active warehouses from backend database lookup
   */
  const fetchWarehouses = async () => {
    try {
      const res = await invoicesService.getWarehousesLookup();
      const list = extractListPayload(res) || [];
      warehouses.value = list.map((w) => ({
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

  /**
   * Load all initial data from backend database
   */
  const loadInitialData = async () => {
    loading.value = true;
    error.value = null;
    referenceError.value = null;

    try {
      const [suppliersRes, medicinesRes] = await Promise.all([
        fetchSuppliers(),
        fetchMedicines(),
        fetchWarehouses(),
        fetchInvoices({ manageLoading: false })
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

  // Add invoice to backend and update state
  const addInvoice = async (payload) => {
    if (submitting.value) {
      return { success: false, message: 'Permintaan sebelumnya masih diproses.' };
    }

    submitting.value = true;

    try {
      const res = await invoicesService.createInvoice(serializeInvoicePayload(payload));
      const newRecord = res?.data || res;
      const formatted = normalizeInvoiceRecord(newRecord, payload);

      invoices.value.unshift(formatted);
      return { success: true, data: formatted };
    } catch (err) {
      return toFailedResult(err, 'Data Faktur gagal ditambahkan.');
    } finally {
      submitting.value = false;
    }
  };

  // Update existing invoice in backend and update state
  const updateInvoice = async (id, payload) => {
    if (submitting.value) {
      return { success: false, message: 'Permintaan sebelumnya masih diproses.' };
    }

    submitting.value = true;

    try {
      const res = await invoicesService.updateInvoice(id, serializeInvoicePayload(payload));
      const updatedRecord = res?.data || res;
      const index = invoices.value.findIndex((i) => Number(i.id) === Number(id));
      const prev = index !== -1 ? invoices.value[index] : null;
      const formatted = normalizeInvoiceRecord(updatedRecord, payload, prev);

      if (index !== -1) {
        invoices.value[index] = formatted;
      }

      return { success: true, data: formatted };
    } catch (err) {
      return toFailedResult(err, 'Data Faktur gagal diperbarui.');
    } finally {
      submitting.value = false;
    }
  };

  // Delete invoice from backend and update state
  const deleteInvoice = async (id) => {
    if (submitting.value) {
      return { success: false, message: 'Permintaan sebelumnya masih diproses.' };
    }

    submitting.value = true;

    try {
      await invoicesService.deleteInvoice(id);
      invoices.value = invoices.value.filter((i) => Number(i.id) !== Number(id));
      return { success: true };
    } catch (err) {
      return toFailedResult(err, 'Data Faktur gagal dihapus.');
    } finally {
      submitting.value = false;
    }
  };

  // Format currency helper
  const formatRupiah = (value) => {
    if (value === undefined || value === null) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
      style: 'currency',
      currency: 'IDR',
      minimumFractionDigits: 0,
      maximumFractionDigits: 0
    }).format(value);
  };

  // Format date helper (e.g. 12 Sep 2026)
  const formatDateIndo = (dateStr) => formatDateShort(dateStr, '-');

  // Export to CSV
  const exportInvoicesCsv = async () => {
    try {
      const blob = await invoicesService.exportCsv();
      const url = window.URL.createObjectURL(new Blob([blob], { type: 'text/csv' }));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `Data_Faktur_${new Date().toISOString().split('T')[0]}.csv`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
      return true;
    } catch {
      // Fallback to client-side CSV generator if backend stream unavailable
      const list = sortedInvoices.value;
      const headers = ['No', 'Nomor Faktur', 'Nomor PO', 'Tanggal Faktur', 'Supplier', 'NPWP', 'Total (IDR)', 'Status', 'Jatuh Tempo'];
      const rows = list.map((inv, idx) => [
        idx + 1,
        inv.invoiceNumber,
        inv.referenceNumber || '-',
        inv.invoiceDate,
        `"${inv.supplierName}"`,
        inv.supplierNpwp || '-',
        inv.totalAmount,
        inv.status,
        inv.dueDate
      ]);

      const csvContent = 'data:text/csv;charset=utf-8,' + [headers.join(','), ...rows.map((r) => r.join(','))].join('\n');
      const encodedUri = encodeURI(csvContent);
      const link = document.createElement('a');
      link.setAttribute('href', encodedUri);
      link.setAttribute('download', `Data_Faktur_${new Date().toISOString().split('T')[0]}.csv`);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      return true;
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
    summary,
    filteredInvoices,
    sortedInvoices,
    paginatedInvoices,
    isOverdue,
    getDueStatusText,
    setPage,
    setPerPage,
    setSort,
    applyFilters,
    resetFilters,
    fetchInvoices,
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
