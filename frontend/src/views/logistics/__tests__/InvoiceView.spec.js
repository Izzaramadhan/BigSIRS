import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import InvoiceView from '../InvoiceView.vue';
import InvoiceSummaryCards from '../components/InvoiceSummaryCards.vue';
import InvoiceFilters from '../components/InvoiceFilters.vue';
import InvoiceTable from '../components/InvoiceTable.vue';
import InvoiceStatusBadge from '../components/InvoiceStatusBadge.vue';
import InvoiceFormModal from '../components/InvoiceFormModal.vue';
import InvoiceDetailModal from '../components/InvoiceDetailModal.vue';
import InvoiceDeleteDialog from '../components/InvoiceDeleteDialog.vue';
import { invoicesService } from '@/services/logistics/invoices.service';
import { useInvoices } from '@/composables/logistics/useInvoices';
import { useToast } from '@/composables/core/useToast';
import { initialInvoices, mockSuppliers, mockMedicines } from './fixtures/invoices.fixture';

vi.mock('@/services/logistics/invoices.service', () => {
  const createMockService = () => ({
    list: vi.fn(),
    get: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    remove: vi.fn(),
    getInvoices: vi.fn(),
    getSummary: vi.fn(),
    getInvoice: vi.fn(),
    createInvoice: vi.fn(),
    updateInvoice: vi.fn(),
    deleteInvoice: vi.fn(),
    getSuppliersLookup: vi.fn(),
    getMedicinesLookup: vi.fn(),
    getWarehousesLookup: vi.fn(),
    exportCsv: vi.fn()
  });
  const svc = createMockService();
  return {
    invoicesService: svc,
    default: svc
  };
});

const cloneFixture = (value) => JSON.parse(JSON.stringify(value));

const computeFixtureSummary = (list) => {
  const totalCount = list.length;
  const totalAmount = list.reduce((sum, inv) => sum + Number(inv.totalAmount || 0), 0);
  const paidList = list.filter((inv) => inv.status === 'Lunas');
  const paidCount = paidList.length;
  const paidAmount = paidList.reduce((sum, inv) => sum + Number(inv.totalAmount || 0), 0);
  const unpaidList = list.filter((inv) => inv.status !== 'Lunas');
  const unpaidCount = unpaidList.length;
  const unpaidAmount = unpaidList.reduce((sum, inv) => sum + Number(inv.totalAmount || 0), 0);
  const overdueCount = unpaidList.filter((inv) => inv.dueDate && inv.dueDate < '2026-11-30').length;

  return {
    totalCount,
    totalAmount,
    paidCount,
    paidAmount,
    paidPercentage: totalCount > 0 ? ((paidCount / totalCount) * 100).toFixed(1) : '0',
    unpaidCount,
    unpaidAmount,
    unpaidPercentage: totalCount > 0 ? ((unpaidCount / totalCount) * 100).toFixed(1) : '0',
    overdueCount
  };
};

const filterFixtureInvoices = (list, params = {}) => {
  let result = cloneFixture(list);

  if (params.search) {
    const q = String(params.search).toLowerCase().trim();
    result = result.filter(
      (inv) =>
        (inv.invoiceNumber || '').toLowerCase().includes(q) ||
        (inv.referenceNumber || '').toLowerCase().includes(q) ||
        (inv.supplierName || '').toLowerCase().includes(q) ||
        (inv.notes || '').toLowerCase().includes(q) ||
        (inv.items || []).some((it) => (it.medicineName || '').toLowerCase().includes(q))
    );
  }
  if (params.invoice_number) {
    const q = String(params.invoice_number).toLowerCase().trim();
    result = result.filter(
      (inv) =>
        (inv.invoiceNumber || '').toLowerCase().includes(q) ||
        (inv.referenceNumber || '').toLowerCase().includes(q)
    );
  }
  if (params.supplier_id) {
    result = result.filter((inv) => String(inv.supplierId) === String(params.supplier_id));
  }
  if (params.status) {
    result = result.filter((inv) => inv.status === params.status);
  }
  if (params.invoice_date_start) {
    result = result.filter((inv) => inv.invoiceDate >= params.invoice_date_start);
  }
  if (params.invoice_date_end) {
    result = result.filter((inv) => inv.invoiceDate <= params.invoice_date_end);
  }
  if (params.due_date_start) {
    result = result.filter((inv) => inv.dueDate >= params.due_date_start);
  }
  if (params.due_date_end) {
    result = result.filter((inv) => inv.dueDate <= params.due_date_end);
  }

  return result;
};

const seedDefaultApiMocks = (sourceList = initialInvoices) => {
  invoicesService.list.mockImplementation(async (params = {}) => {
    const filtered = filterFixtureInvoices(sourceList, params);
    const sortBy = params.sortBy || 'invoiceDate';
    const modifier = params.sortDir === 'asc' ? 1 : -1;

    filtered.sort((a, b) => {
      if (sortBy === 'totalAmount') {
        return (Number(a.totalAmount || 0) - Number(b.totalAmount || 0)) * modifier;
      }
      return String(a[sortBy] || '').localeCompare(String(b[sortBy] || '')) * modifier;
    });

    const perPage = Number(params.per_page) || 10;
    const total = filtered.length;
    const lastPage = Math.max(1, Math.ceil(total / perPage));
    const currentPage = Math.min(Math.max(1, Number(params.page) || 1), lastPage);
    const start = (currentPage - 1) * perPage;
    const pageRows = filtered.slice(start, start + perPage);

    return {
      data: pageRows,
      meta: {
        current_page: currentPage,
        per_page: perPage,
        last_page: lastPage,
        total,
        from: total === 0 ? 0 : start + 1,
        to: total === 0 ? 0 : start + pageRows.length
      }
    };
  });
  invoicesService.getInvoices.mockImplementation((params) => invoicesService.list(params));

  invoicesService.getSummary.mockImplementation(async (params = {}) => {
    const filtered = filterFixtureInvoices(sourceList, params);
    return computeFixtureSummary(filtered);
  });

  invoicesService.getSuppliersLookup.mockResolvedValue(cloneFixture(mockSuppliers));
  invoicesService.getMedicinesLookup.mockResolvedValue(cloneFixture(mockMedicines));
  invoicesService.getWarehousesLookup.mockResolvedValue([{ id: 1, name: 'Gudang Utama', code: 'GDF' }]);
};

describe('Invoice Module Tests', () => {
  beforeEach(() => {
    vi.resetAllMocks();
    useToast().clear();
    seedDefaultApiMocks();
  });

  describe('useInvoices Composable', () => {
    let composable;

    beforeEach(() => {
      composable = useInvoices();
    });

    afterEach(() => {
      vi.restoreAllMocks();
    });

    it('initializes empty before API load and populates paginated list, meta, summary, and references from API', async () => {
      expect(composable.invoices.value).toEqual([]);
      expect(composable.suppliers.value).toEqual([]);
      expect(composable.medicines.value).toEqual([]);
      expect(composable.summary.value.totalCount).toBe(0);

      await composable.loadInitialData();

      expect(invoicesService.list).toHaveBeenCalledTimes(1);
      expect(invoicesService.list).toHaveBeenCalledWith(
        expect.objectContaining({ page: 1, per_page: 10 })
      );
      expect(invoicesService.list).not.toHaveBeenCalledWith(
        expect.objectContaining({ per_page: 'all' })
      );
      expect(invoicesService.getSummary).toHaveBeenCalledTimes(1);
      expect(invoicesService.getSuppliersLookup).toHaveBeenCalledTimes(1);
      expect(invoicesService.getMedicinesLookup).toHaveBeenCalledTimes(1);

      expect(composable.invoices.value.length).toBe(10);
      expect(composable.paginationInfo.value.total).toBe(initialInvoices.length);
      expect(composable.paginationInfo.value.last_page).toBe(2);
      expect(composable.suppliers.value.length).toBe(mockSuppliers.length);
      expect(composable.medicines.value.length).toBe(mockMedicines.length);
      expect(composable.summary.value.totalCount).toBe(initialInvoices.length);
      expect(composable.summary.value.paidCount).toBeGreaterThan(0);
      expect(composable.summary.value.unpaidCount).toBeGreaterThan(0);
      expect(composable.summary.value.totalAmount).toBeGreaterThan(0);
      expect(Number(composable.summary.value.paidAmount) + Number(composable.summary.value.unpaidAmount))
        .toBe(composable.summary.value.totalAmount);
    });

    it('calculates overdue status correctly', () => {
      expect(composable.isOverdue('2020-01-01', 'Belum Lunas')).toBe(true);
      expect(composable.isOverdue('2020-01-01', 'Lunas')).toBe(false);
      expect(composable.isOverdue('2099-01-01', 'Belum Lunas')).toBe(false);
    });

    it('adds, updates, and deletes an invoice and refreshes paginated state and summary from server', async () => {
      const statefulList = cloneFixture(initialInvoices);
      seedDefaultApiMocks(statefulList);

      await composable.loadInitialData();
      expect(composable.paginationInfo.value.total).toBe(initialInvoices.length);

      invoicesService.create.mockImplementationOnce(async (payload) => {
        const created = {
          id: 9999,
          invoiceNumber: payload.invoiceNumber || 'FKT-TEST-999',
          referenceNumber: payload.referenceNumber || 'PO-TEST-999',
          invoiceDate: '2026-09-25',
          dueDate: '2026-10-25',
          supplierId: 1,
          supplierName: 'PT Kimia Farma Trading & Distribution',
          status: 'Belum Lunas',
          notes: 'Test note',
          totalAmount: 500000,
          items: [
            { id: 1, medicineId: 1, medicineName: 'Paracetamol 500 mg Tablet', quantity: 10, unit: 'Box', price: 50000, discount: 0, subtotal: 500000 }
          ]
        };
        statefulList.unshift(created);
        return { data: created };
      });
      invoicesService.update.mockImplementationOnce(async (id, payload) => {
        const target = statefulList.find((inv) => inv.id === id);
        Object.assign(target, {
          invoiceNumber: payload.invoiceNumber,
          status: payload.status,
          totalAmount: 1000000
        });
        return { data: { ...target } };
      });
      invoicesService.remove.mockImplementationOnce(async (id) => {
        const idx = statefulList.findIndex((inv) => inv.id === id);
        if (idx !== -1) statefulList.splice(idx, 1);
        return { success: true };
      });

      // Add
      const addRes = await composable.addInvoice({
        invoiceNumber: 'FKT-TEST-999',
        referenceNumber: 'PO-TEST-999',
        invoiceDate: '2026-09-25',
        dueDate: '2026-10-25',
        supplierId: 1,
        status: 'Belum Lunas',
        notes: 'Test note',
        items: [
          { medicineId: 1, medicineName: 'Paracetamol 500 mg Tablet', quantity: 10, unit: 'Box', price: 50000, discount: 0, subtotal: 500000 }
        ]
      });

      expect(addRes.success).toBe(true);
      expect(composable.paginationInfo.value.total).toBe(initialInvoices.length + 1);
      expect(composable.summary.value.totalCount).toBe(initialInvoices.length + 1);
      expect(composable.invoices.value[0].invoiceNumber).toBe('FKT-TEST-999');

      const createdId = addRes.data.id;

      // Update
      const updateRes = await composable.updateInvoice(createdId, {
        invoiceNumber: 'FKT-TEST-999-EDITED',
        referenceNumber: 'PO-TEST-999',
        invoiceDate: '2026-09-25',
        dueDate: '2026-10-25',
        supplierId: 1,
        status: 'Lunas',
        items: [
          { medicineId: 1, medicineName: 'Paracetamol 500 mg Tablet', quantity: 20, unit: 'Box', price: 50000, discount: 0, subtotal: 1000000 }
        ]
      });

      expect(updateRes.success).toBe(true);
      const updated = composable.invoices.value.find((i) => i.id === createdId);
      expect(updated.invoiceNumber).toBe('FKT-TEST-999-EDITED');
      expect(updated.status).toBe('Lunas');
      expect(updated.totalAmount).toBe(1000000);

      // Delete
      const deleteRes = await composable.deleteInvoice(createdId);
      expect(deleteRes.success).toBe(true);
      expect(composable.paginationInfo.value.total).toBe(initialInvoices.length);
      expect(composable.summary.value.totalCount).toBe(initialInvoices.length);
    });

    it('returns normalized failure from addInvoice and updateInvoice without mutating state when API rejects', async () => {
      await composable.loadInitialData();
      const initialCount = composable.invoices.value.length;
      const originalFirst = { ...composable.invoices.value[0] };

      invoicesService.create.mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Validasi formulir faktur gagal.',
            errors: {
              invoice_number: ['Nomor faktur sudah pernah digunakan.'],
              'items.0.quantity': ['Kuantitas obat harus lebih besar dari 0.']
            }
          }
        }
      });

      const add422 = await composable.addInvoice({
        invoiceNumber: originalFirst.invoiceNumber,
        invoiceDate: '2026-09-15',
        dueDate: '2026-10-15',
        supplierId: 1,
        status: 'Belum Lunas',
        items: [{ medicineId: 1, medicineName: 'Paracetamol', quantity: 1, price: 10000, subtotal: 10000 }]
      });

      expect(add422).toMatchObject({
        success: false,
        status: 422,
        isValidation: true,
        message: 'Validasi formulir faktur gagal.',
        fieldErrors: {
          invoice_number: 'Nomor faktur sudah pernah digunakan.',
          'items.0.quantity': 'Kuantitas obat harus lebih besar dari 0.'
        },
        errors: {
          invoice_number: 'Nomor faktur sudah pernah digunakan.',
          'items.0.quantity': 'Kuantitas obat harus lebih besar dari 0.'
        }
      });
      expect(composable.invoices.value.length).toBe(initialCount);
      expect(composable.submitting.value).toBe(false);
      expect(composable.error.value).toBeNull();

      invoicesService.create.mockRejectedValueOnce({
        response: {
          status: 500,
          data: { message: 'Server gagal menyimpan faktur.' }
        }
      });

      const add500 = await composable.addInvoice({
        invoiceNumber: 'FKT-FAIL-500',
        invoiceDate: '2026-09-15',
        dueDate: '2026-10-15',
        supplierId: 1,
        status: 'Belum Lunas',
        items: [{ medicineId: 1, medicineName: 'Paracetamol', quantity: 1, price: 10000, subtotal: 10000 }]
      });

      expect(add500).toMatchObject({
        success: false,
        status: 500,
        isValidation: false,
        message: 'Server gagal menyimpan faktur.',
        fieldErrors: {}
      });
      expect(composable.invoices.value.length).toBe(initialCount);
      expect(composable.submitting.value).toBe(false);
      expect(composable.error.value).toBeNull();

      invoicesService.update.mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Perubahan faktur ditolak.',
            errors: { invoice_number: ['Nomor faktur bentrok.'] }
          }
        }
      });

      const update422 = await composable.updateInvoice(originalFirst.id, {
        invoiceNumber: 'DUP-001',
        invoiceDate: '2026-09-15',
        dueDate: '2026-10-15',
        supplierId: 1,
        status: 'Belum Lunas',
        items: [{ medicineId: 1, medicineName: 'Paracetamol', quantity: 1, price: 10000, subtotal: 10000 }]
      });

      expect(update422).toMatchObject({
        success: false,
        status: 422,
        isValidation: true,
        message: 'Perubahan faktur ditolak.',
        fieldErrors: { invoice_number: 'Nomor faktur bentrok.' }
      });
      expect(composable.invoices.value[0].invoiceNumber).toBe(originalFirst.invoiceNumber);
      expect(composable.submitting.value).toBe(false);
      expect(composable.error.value).toBeNull();
    });

    it('keeps row in list and returns normalized failure when deleteInvoice rejects', async () => {
      await composable.loadInitialData();
      const targetId = composable.invoices.value[0].id;
      const initialCount = composable.invoices.value.length;

      invoicesService.remove.mockRejectedValueOnce({
        response: {
          status: 409,
          data: { message: 'Faktur tidak dapat dihapus karena masih memiliki stok aktif.' }
        }
      });

      const res = await composable.deleteInvoice(targetId);

      expect(res).toMatchObject({
        success: false,
        status: 409,
        message: 'Faktur tidak dapat dihapus karena masih memiliki stok aktif.'
      });
      expect(composable.invoices.value.length).toBe(initialCount);
      expect(composable.invoices.value.some((i) => i.id === targetId)).toBe(true);
      expect(composable.submitting.value).toBe(false);
    });

    it('sets error and clears invoices when initial fetch fails without falling back to mocks', async () => {
      invoicesService.list.mockRejectedValueOnce(new Error('Network down'));

      await composable.loadInitialData();

      expect(composable.invoices.value).toEqual([]);
      expect(composable.error.value).toBe('Data faktur gagal dimuat.');
      expect(composable.loading.value).toBe(false);
    });

    it('strictly rejects plain array or missing meta responses without calculating local pagination', async () => {
      // Plain array returned instead of { data, meta }
      invoicesService.list.mockResolvedValueOnce(cloneFixture(initialInvoices));
      const arrayRes = await composable.fetchInvoices();
      expect(arrayRes.success).toBe(false);
      expect(composable.invoices.value).toEqual([]);
      expect(composable.error.value).toContain('{ data, meta }');
      expect(composable.paginationInfo.value).toMatchObject({ total: 0, last_page: 1, from: 0, to: 0 });

      // Object with 25 rows but missing meta -> must fail cleanly, NOT compute last_page = 3 locally
      const twentyFiveRows = Array.from({ length: 25 }, (_, i) => ({
        id: 4000 + i,
        invoiceNumber: `INV-NO-META-${i}`,
        invoiceDate: '2026-10-01',
        supplierId: 1,
        status: 'Belum Lunas',
        totalAmount: 10000,
        items: []
      }));
      invoicesService.list.mockResolvedValueOnce({ data: twentyFiveRows });
      const missingMetaRes = await composable.fetchInvoices();
      expect(missingMetaRes.success).toBe(false);
      expect(composable.invoices.value).toEqual([]);
      expect(composable.error.value).toContain('{ data, meta }');
      expect(composable.paginationInfo.value.total).toBe(0);
      expect(composable.paginationInfo.value.last_page).toBe(1);

      // Partial meta with only { total: 20 } must be rejected instead of defaulting to 1 page
      invoicesService.list.mockResolvedValueOnce({
        data: twentyFiveRows.slice(0, 10),
        meta: { total: 20 }
      });
      const partialMetaRes = await composable.fetchInvoices();
      expect(partialMetaRes.success).toBe(false);
      expect(composable.invoices.value).toEqual([]);
      expect(composable.error.value).toContain('current_page');
      expect(composable.paginationInfo.value).toMatchObject({ total: 0, last_page: 1, from: 0, to: 0 });
    });

    it('clears loading after save refresh supersedes an in-flight slow search', async () => {
      let resolveSlowSearch;
      invoicesService.list
        .mockImplementationOnce(() => new Promise((resolve) => { resolveSlowSearch = resolve; }))
        .mockResolvedValueOnce({
          data: [{ id: 901, invoiceNumber: 'FKT-BARU-SAVE', invoiceDate: '2026-11-30', supplierId: 1, status: 'Belum Lunas', totalAmount: 50000, items: [] }],
          meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 }
        });
      invoicesService.create.mockResolvedValueOnce({
        data: { id: 901, invoiceNumber: 'FKT-BARU-SAVE', invoiceDate: '2026-11-30', supplierId: 1, status: 'Belum Lunas', totalAmount: 50000, items: [] }
      });

      const slowSearch = composable.setSearch('cari-lama');
      expect(composable.loading.value).toBe(true);

      const addRes = await composable.addInvoice({
        invoiceNumber: 'FKT-BARU-SAVE',
        invoiceDate: '2026-11-30',
        dueDate: '2026-12-30',
        supplierId: 1,
        status: 'Belum Lunas',
        items: [{ medicineId: 1, medicineName: 'Paracetamol', quantity: 1, price: 50000, subtotal: 50000 }]
      });
      expect(addRes.success).toBe(true);
      expect(composable.loading.value).toBe(false);

      resolveSlowSearch({
        data: [{ id: 1, invoiceNumber: 'FKT-LAMA', invoiceDate: '2026-11-01', supplierId: 1, status: 'Lunas', totalAmount: 1000, items: [] }],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 }
      });
      const slowRes = await slowSearch;
      expect(slowRes.stale).toBe(true);
      expect(composable.invoices.value[0].invoiceNumber).toBe('FKT-BARU-SAVE');
      expect(composable.loading.value).toBe(false);
    });

    it('paginates, searches across pages, sorts, filters summary, ignores stale responses, and exports CSV with active filters', async () => {
      // Simulate 20 invoices across 2 pages (15 per page on page 1, 5 on page 2)
      const twentyInvoices = Array.from({ length: 20 }, (_, i) => {
        const seq = String(20 - i).padStart(3, '0');
        return {
          id: 2000 + i,
          invoiceNumber: `INV-PAGE-${seq}`,
          referenceNumber: `PO-${seq}`,
          invoiceDate: `2026-10-${String(20 - i).padStart(2, '0')}`,
          dueDate: i % 2 === 0 ? null : '2026-12-31',
          supplierId: 1,
          supplierName: 'PT Kimia Farma Trading & Distribution',
          status: i % 2 === 0 ? 'Lunas' : 'Belum Lunas',
          totalAmount: (i + 1) * 100000,
          items: []
        };
      });
      seedDefaultApiMocks(twentyInvoices);

      composable.pagination.per_page = 15;
      await composable.loadInitialData();

      // Page 1 returns 15 rows, yet meta & summary report all 20
      expect(composable.invoices.value).toHaveLength(15);
      expect(composable.paginationInfo.value).toMatchObject({
        current_page: 1,
        per_page: 15,
        last_page: 2,
        total: 20,
        from: 1,
        to: 15
      });
      expect(composable.summary.value.totalCount).toBe(20);

      // Navigate to page 2 -> remaining 5 rows loaded cleanly from server
      await composable.setPage(2);
      expect(invoicesService.list).toHaveBeenLastCalledWith(
        expect.objectContaining({ page: 2, per_page: 15 })
      );
      expect(composable.invoices.value).toHaveLength(5);
      expect(composable.paginationInfo.value.current_page).toBe(2);

      // Searching an invoice located on page 2 resets to page 1 and finds it on server
      await composable.setSearch('INV-PAGE-002');
      expect(invoicesService.list).toHaveBeenLastCalledWith(
        expect.objectContaining({ page: 1, per_page: 15, search: 'INV-PAGE-002' })
      );
      expect(composable.invoices.value).toHaveLength(1);
      expect(composable.invoices.value[0].invoiceNumber).toBe('INV-PAGE-002');
      expect(composable.summary.value.totalCount).toBe(1);

      // Filter by status & reset
      await composable.applyFilters({ status: 'Lunas' });
      expect(invoicesService.list).toHaveBeenLastCalledWith(
        expect.objectContaining({ page: 1, status: 'Lunas' })
      );
      expect(composable.invoices.value.every((inv) => inv.status === 'Lunas')).toBe(true);

      await composable.resetFilters();
      expect(composable.paginationInfo.value.total).toBe(20);

      // Server sort
      await composable.setSort('totalAmount');
      expect(invoicesService.list).toHaveBeenLastCalledWith(
        expect.objectContaining({ page: 1, sortBy: 'totalAmount', sortDir: 'asc' })
      );
      const sorted = composable.sortedInvoices.value;
      for (let i = 0; i < sorted.length - 1; i++) {
        expect(sorted[i].totalAmount).toBeLessThanOrEqual(sorted[i + 1].totalAmount);
      }

      // Export CSV forwards active filter/sort params without page/per_page
      invoicesService.exportCsv.mockResolvedValueOnce(new Blob(['csv'], { type: 'text/csv' }));
      const originalCreateObjectURL = window.URL.createObjectURL;
      const originalRevokeObjectURL = window.URL.revokeObjectURL;
      window.URL.createObjectURL = vi.fn(() => 'blob:mock');
      window.URL.revokeObjectURL = vi.fn();
      await composable.applyFilters({ status: 'Lunas' });
      const exported = await composable.exportInvoicesCsv();
      expect(exported).toBe(true);
      expect(invoicesService.exportCsv).toHaveBeenCalledWith(
        expect.objectContaining({ status: 'Lunas', sortBy: 'totalAmount', sortDir: 'asc' })
      );
      window.URL.createObjectURL = originalCreateObjectURL;
      window.URL.revokeObjectURL = originalRevokeObjectURL;

      // Ignores stale out-of-order search response
      let resolveOld;
      let resolveNew;
      invoicesService.list
        .mockImplementationOnce(() => new Promise((r) => { resolveOld = r; }))
        .mockImplementationOnce(() => new Promise((r) => { resolveNew = r; }));

      const oldReq = composable.setSearch('LAMA');
      const newReq = composable.setSearch('BARU');
      resolveNew({
        data: [{ id: 888, invoiceNumber: 'FKT-BARU', status: 'Lunas', totalAmount: 1000, items: [] }],
        meta: { current_page: 1, per_page: 15, last_page: 1, total: 1, from: 1, to: 1 }
      });
      await newReq;
      resolveOld({
        data: [{ id: 777, invoiceNumber: 'FKT-LAMA', status: 'Lunas', totalAmount: 1000, items: [] }],
        meta: { current_page: 1, per_page: 15, last_page: 1, total: 1, from: 1, to: 1 }
      });
      const oldRes = await oldReq;
      expect(oldRes.stale).toBe(true);
      expect(composable.invoices.value[0].invoiceNumber).toBe('FKT-BARU');
    });

    it('provides fetchInvoices, fetchSuppliers, fetchMedicines, and loadInitialData methods', async () => {
      expect(typeof composable.fetchInvoices).toBe('function');
      expect(typeof composable.fetchSuppliers).toBe('function');
      expect(typeof composable.fetchMedicines).toBe('function');
      expect(typeof composable.loadInitialData).toBe('function');

      await expect(composable.loadInitialData()).resolves.toBeUndefined();
    });
  });

  describe('InvoiceStatusBadge Component', () => {
    it('renders Lunas badge correctly', () => {
      const wrapper = mount(InvoiceStatusBadge, {
        props: { status: 'Lunas', isOverdue: false }
      });
      expect(wrapper.text()).toContain('Lunas');
      expect(wrapper.text()).not.toContain('Lewat Jatuh Tempo');
      expect(wrapper.html()).toContain('bg-success-subtle');
    });

    it('renders Belum Lunas with Lewat Jatuh Tempo badge when overdue', () => {
      const wrapper = mount(InvoiceStatusBadge, {
        props: { status: 'Belum Lunas', isOverdue: true }
      });
      expect(wrapper.text()).toContain('Belum Lunas');
      expect(wrapper.text()).toContain('Lewat Jatuh Tempo');
      expect(wrapper.html()).toContain('bg-danger-subtle');
    });
  });

  describe('InvoiceSummaryCards Component', () => {
    it('displays summary metrics matching props', () => {
      const summaryMock = {
        totalCount: 148,
        totalAmount: 1485620000,
        paidCount: 112,
        paidAmount: 1120450000,
        paidPercentage: '75.7',
        unpaidCount: 36,
        unpaidAmount: 365170000,
        unpaidPercentage: '24.3',
        overdueCount: 12
      };

      const wrapper = mount(InvoiceSummaryCards, {
        props: {
          summary: summaryMock,
          formatRupiah: (val) => `Rp ${val}`
        }
      });

      expect(wrapper.text()).toContain('TOTAL FAKTUR');
      expect(wrapper.text()).toContain('148');
      expect(wrapper.text()).toContain('FAKTUR LUNAS');
      expect(wrapper.text()).toContain('112');
      expect(wrapper.text()).toContain('75.7%');
      expect(wrapper.text()).toContain('FAKTUR BELUM LUNAS');
      expect(wrapper.text()).toContain('36');
      expect(wrapper.text()).toContain('12 Lewat Jatuh Tempo');
    });
  });

  describe('InvoiceFilters Component', () => {
    it('emits apply and reset events', async () => {
      const filters = {
        invoiceNumber: '',
        supplierId: '',
        status: '',
        invoiceDateStart: '',
        invoiceDateEnd: '',
        dueDateStart: '',
        dueDateEnd: ''
      };

      const wrapper = mount(InvoiceFilters, {
        props: {
          filters,
          suppliers: [{ id: 1, name: 'PT Test' }],
          loading: false
        }
      });

      expect(wrapper.find('h2').text()).toBe('Pencarian Faktur');

      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('apply')).toBeTruthy();

      const resetBtn = wrapper.findAll('button').find((b) => b.text().includes('Reset Filter'));
      expect(resetBtn).toBeDefined();
      await resetBtn.trigger('click');
      expect(wrapper.emitted('reset')).toBeTruthy();
    });
  });

  describe('InvoiceTable Component', () => {
    it('renders table headers and rows correctly', () => {
      const itemsMock = [
        {
          id: 1,
          invoiceNumber: 'FKT-001',
          referenceNumber: 'PO-001',
          invoiceDate: '2026-09-12',
          dueDate: '2026-10-12',
          supplierName: 'PT Kalbe Farma',
          supplierCity: 'Cikarang',
          supplierNpwp: '01.234',
          totalAmount: 10000000,
          status: 'Lunas',
          paidAt: '2026-09-14'
        }
      ];

      const paginationInfoMock = {
        current_page: 1,
        per_page: 10,
        last_page: 1,
        total: 1,
        from: 1,
        to: 1
      };

      const wrapper = mount(InvoiceTable, {
        props: {
          items: itemsMock,
          paginationInfo: paginationInfoMock,
          sort: { column: 'invoiceDate', direction: 'desc' },
          searchQuery: '',
          loading: false,
          formatRupiah: (v) => `Rp ${v}`,
          formatDateIndo: (d) => d,
          isOverdue: () => false,
          getDueStatusText: () => '(Lunas)'
        }
      });

      expect(wrapper.text()).toContain('FKT-001');
      expect(wrapper.text()).toContain('PT Kalbe Farma');
      expect(wrapper.find('button[aria-label^="Lihat Detail"]').exists()).toBe(true);
      expect(wrapper.find('button[aria-label^="Edit"]').exists()).toBe(true);
      expect(wrapper.find('button[aria-label^="Hapus"]').exists()).toBe(true);
    });
  });

  describe('InvoiceFormModal Component', () => {
    it('renders Add Invoice modal with calculated totals and validates required fields', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: [{ id: 1, name: 'PT Supplier A', city: 'Jakarta' }],
          medicines: [{ id: 1, name: 'Paracetamol', price: 10000, unit: 'Box' }],
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      expect(wrapper.find('h2').text()).toBe('Tambah Faktur');

      // Submit without required fields triggers validation
      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.find('[role="alert"]').exists()).toBe(true);
      expect(wrapper.find('#form-invoice-number').attributes('aria-describedby')).toContain('form-invoice-number-message');
      expect(wrapper.emitted('submit')).toBeFalsy();
    });

    it('renders Edit Faktur title in edit mode', () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 1,
            invoiceNumber: 'FKT-001',
            invoiceDate: '2026-09-01',
            dueDate: '2026-10-01',
            supplierId: 1,
            status: 'Belum Lunas',
            items: [
              { medicineId: 1, medicineName: 'Paracetamol', quantity: 2, unit: 'Box', price: 10000, discount: 0, subtotal: 20000 }
            ]
          },
          suppliers: [{ id: 1, name: 'PT Supplier A', city: 'Jakarta' }],
          medicines: [{ id: 1, name: 'Paracetamol', price: 10000, unit: 'Box' }],
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      expect(wrapper.find('h2').text()).toBe('Edit Faktur');
    });

    it('updates phone and address when selecting and clearing supplier', async () => {
      const mockSuppliers = [
        { id: 1, name: 'PT Kalbe Farma', city: 'Jl. Ahmad Yani No. 10', phone: '021-428738' }
      ];

      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: mockSuppliers,
          medicines: [],
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      // Initially empty
      const phoneInput = wrapper.find('#form-supplier-phone');
      expect(phoneInput.element.value).toBe('-');

      // Focus and select supplier
      const searchInput = wrapper.find('#supplier-search-input');
      await searchInput.trigger('focus');
      const item = wrapper.find('[role="listbox"][aria-label="Pilihan Supplier"] [role="option"]');
      await item.trigger('click');

      expect(wrapper.find('#form-supplier-phone').element.value).toBe('021-428738');
      expect(wrapper.find('#form-supplier-address').element.value).toBe('Jl. Ahmad Yani No. 10');

      // Clear supplier
      const clearBtn = wrapper.find('button[aria-label="Hapus Pilihan Supplier"]');
      await clearBtn.trigger('click');
      expect(wrapper.find('#form-supplier-phone').element.value).toBe('-');
      expect(wrapper.find('#form-supplier-address').element.value).toBe('-');
    });

    it('adds medicine from search and increments qty if duplicate chosen', async () => {
      const mockMedicines = [
        { id: 10, name: 'Amoxicillin 500 mg', code: 'MED-AMX', unit: 'Strip', price: 25000 }
      ];

      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: [{ id: 1, name: 'PT Supplier' }],
          medicines: mockMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      // Search medicine
      const searchInput = wrapper.find('input[aria-label="Cari Nama atau Kode Obat"]');
      await searchInput.setValue('Amox');
      await searchInput.trigger('focus');

      const medItem = wrapper.find('[role="listbox"][aria-label="Pilihan Obat"] [role="option"]');
      expect(medItem.exists()).toBe(true);
      await medItem.trigger('click');

      // 1 item added
      expect(wrapper.findAll('input[aria-label="Subtotal Item"]').length).toBe(1);
      expect(wrapper.text()).toContain('Amoxicillin 500 mg');

      // Select same medicine again -> duplicate prevented, qty incremented
      await searchInput.setValue('Amox');
      await searchInput.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Obat"] [role="option"]').trigger('click');

      expect(wrapper.findAll('input[aria-label="Subtotal Item"]').length).toBe(1);
      expect(wrapper.text()).toContain('sudah ada di daftar. Kuantitas ditambahkan');
    });

    it('recalculates preview subtotal when quantity, price, or discount changes', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 1,
            invoiceNumber: 'FKT-001',
            invoiceDate: '2026-10-28',
            dueDate: '2026-11-28',
            supplierId: 1,
            status: 'Belum Lunas',
            items: [
              { medicineId: 1, medicineName: 'Paracetamol', quantity: 2, unit: 'Box', price: 10000, discount: 0, subtotal: 20000 }
            ]
          },
          suppliers: [{ id: 1, name: 'PT Supplier' }],
          medicines: [],
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      expect(wrapper.text()).toContain('20.000');

      // Change QTY to 5
      const qtyInput = wrapper.find('input[type="number"][min="1"]');
      await qtyInput.setValue(5);
      expect(wrapper.text()).toContain('50.000');

      // Change discount to 10%
      const discInput = wrapper.find('input[placeholder="0"][aria-label="Diskon Item"]');
      await discInput.setValue(10);
      // 5 * 10000 - 10% = 45000
      expect(wrapper.text()).toContain('45.000');
    });

    it('calculates PPN 11% when PPN is selected and updates remaining bill on Lunas', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 1,
            invoiceNumber: 'FKT-001',
            invoiceDate: '2026-10-28',
            dueDate: '2026-11-28',
            supplierId: 1,
            status: 'Belum Lunas',
            taxType: 'non_tax',
            items: [
              { medicineId: 1, medicineName: 'Paracetamol', quantity: 10, unit: 'Box', price: 10000, discount: 0, subtotal: 100000 }
            ]
          },
          suppliers: [{ id: 1, name: 'PT Supplier' }],
          medicines: [],
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      // NON PPN: total = 100.000
      expect(wrapper.find('[aria-label="Total Faktur"]').text()).toContain('100.000');
      expect(wrapper.find('[aria-label="Sisa Tagihan"]').text()).toContain('100.000');

      // Select PPN (11%)
      const ppnRadio = wrapper.find('input[type="radio"][value="ppn_11"]');
      await ppnRadio.setValue(true);

      // PPN = 11.000, Total = 111.000
      expect(wrapper.find('[aria-label="Total Faktur"]').text()).toContain('111.000');
      expect(wrapper.find('[aria-label="Sisa Tagihan"]').text()).toContain('111.000');

      // Change status to Lunas
      const lunasRadio = wrapper.find('input[type="radio"][value="Lunas"]');
      await lunasRadio.setValue(true);

      // Sisa tagihan becomes 0
      expect(wrapper.find('[aria-label="Sisa Tagihan"]').text()).toContain('Rp. 0');
    });

    it('removes item row and updates total amount', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 1,
            invoiceNumber: 'FKT-001',
            invoiceDate: '2026-10-28',
            dueDate: '2026-11-28',
            supplierId: 1,
            status: 'Belum Lunas',
            items: [
              { medicineId: 1, medicineName: 'Item 1', quantity: 1, price: 50000, subtotal: 50000 },
              { medicineId: 2, medicineName: 'Item 2', quantity: 1, price: 30000, subtotal: 30000 }
            ]
          },
          suppliers: [{ id: 1, name: 'PT Supplier' }],
          medicines: [],
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      expect(wrapper.findAll('input[aria-label="Subtotal Item"]').length).toBe(2);
      expect(wrapper.find('[aria-label="Total Faktur"]').text()).toContain('80.000');

      // Delete first item
      await wrapper.find('button[aria-label="Hapus Item 1"]').trigger('click');
      expect(wrapper.findAll('input[aria-label="Subtotal Item"]').length).toBe(1);
      expect(wrapper.find('[aria-label="Total Faktur"]').text()).toContain('30.000');
    });

    it('disables submit button and shows loading spinner when isSubmitting is true', () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: [],
          medicines: [],
          isSubmitting: true,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      const submitBtn = wrapper.find('button[type="submit"]');
      expect(submitBtn.attributes('disabled')).toBeDefined();
      expect(submitBtn.attributes('aria-busy')).toBe('true');
      expect(wrapper.find('.animate-spin').exists()).toBe(true);
      expect(submitBtn.text()).toContain('Menyimpan...');
    });

    it('guards handleSubmit from emitting when isSubmitting is true', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 1,
            invoiceNumber: 'FKT-001',
            invoiceDate: '2026-09-01',
            dueDate: '2026-10-01',
            supplierId: 1,
            status: 'Belum Lunas',
            items: [
              { medicineId: 1, medicineName: 'Paracetamol', quantity: 2, unit: 'Box', price: 10000, discount: 0, subtotal: 20000 }
            ]
          },
          suppliers: [{ id: 1, name: 'PT Supplier A', city: 'Jakarta' }],
          medicines: [{ id: 1, name: 'Paracetamol', price: 10000, unit: 'Box' }],
          isSubmitting: true,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: {
          stubs: { teleport: true }
        }
      });

      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('submit')).toBeFalsy();
    });
  });

  describe('InvoiceDetailModal Component', () => {
    it('displays invoice and item details correctly and triggers window.print on Cetak Faktur', async () => {
      const invoiceMock = {
        id: 1,
        invoiceNumber: 'FKT-001',
        referenceNumber: 'PO-001',
        invoiceDate: '2026-09-12',
        dueDate: '2026-10-12',
        supplierName: 'PT Kalbe Farma',
        supplierCity: 'Cikarang',
        supplierNpwp: '01.234',
        totalAmount: 5000000,
        status: 'Lunas',
        notes: 'Catatan pengiriman',
        items: [
          { id: 1, medicineName: 'Amoxicillin', quantity: 50, unit: 'Box', price: 100000, discount: 0, subtotal: 5000000 }
        ]
      };

      const wrapper = mount(InvoiceDetailModal, {
        props: {
          isOpen: true,
          invoice: invoiceMock,
          formatRupiah: (v) => `Rp ${v}`,
          formatDateIndo: (d) => d,
          isOverdue: () => false,
          getDueStatusText: () => '(Lunas)'
        },
        global: {
          stubs: { teleport: true }
        }
      });

      expect(wrapper.text()).toContain('FKT-001');
      expect(wrapper.text()).toContain('PT Kalbe Farma');
      expect(wrapper.text()).toContain('Amoxicillin');
      expect(wrapper.text()).toContain('Catatan pengiriman');

      const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {});
      const printBtn = wrapper.findAll('button').find((b) => b.text().includes('Cetak Faktur'));
      expect(printBtn).toBeDefined();
      await printBtn.trigger('click');
      expect(printSpy).toHaveBeenCalledTimes(1);
      printSpy.mockRestore();
    });
  });

  describe('InvoiceDeleteDialog Component', () => {
    it('renders delete confirmation and emits confirm', async () => {
      const invoiceMock = {
        id: 1,
        invoiceNumber: 'FKT-001',
        supplierName: 'PT Kalbe Farma'
      };

      const wrapper = mount(InvoiceDeleteDialog, {
        props: {
          isOpen: true,
          invoice: invoiceMock,
          isSubmitting: false
        },
        global: {
          stubs: { teleport: true }
        }
      });

      expect(wrapper.text()).toContain('FKT-001');
      const confirmBtn = wrapper.findAll('button').find((b) => b.text().includes('Ya, Hapus Faktur'));
      expect(confirmBtn).toBeDefined();
      await confirmBtn.trigger('click');
      expect(wrapper.emitted('confirm')).toBeTruthy();
    });
  });

  describe('InvoiceView Page Integration', () => {
    const mountInvoiceView = async () => {
      const wrapper = mount(InvoiceView, {
        global: {
          stubs: { Teleport: true }
        }
      });
      await flushPromises();
      return wrapper;
    };

    const fillValidNewInvoiceForm = async (wrapper) => {
      await wrapper.find('#form-invoice-number').setValue('FKT-NEW-2026-001');
      await wrapper.find('#form-invoice-date').setValue('2026-09-20');
      await wrapper.find('#form-due-date').setValue('2026-10-20');

      const supplierInput = wrapper.find('#supplier-search-input');
      await supplierInput.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Supplier"] [role="option"]').trigger('click');

      const medSearch = wrapper.find('input[aria-label="Cari Nama atau Kode Obat"]');
      await medSearch.setValue('Paracetamol');
      await medSearch.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Obat"] [role="option"]').trigger('click');

      await wrapper.find('input[aria-label="Nomor Batch"]').setValue('B-991');
      await wrapper.find('input[aria-label="Jumlah Kuantitas"]').setValue(5);
      await wrapper.find('input[aria-label="Harga Beli Satuan"]').setValue(48000);
    };

    const findConfirmDeleteBtn = (root) =>
      root.findAll('button').find((b) => b.text().includes('Ya, Hapus Faktur') || b.text().includes('Menghapus...'));
    const toastMessages = () => useToast().toasts.value.map((t) => `${t.title}: ${t.message}`).join(' ');

    it('renders page header, breadcrumbs, summary cards, and table', async () => {
      const wrapper = await mountInvoiceView();

      expect(wrapper.find('h1').text()).toBe('Data Faktur');
      expect(wrapper.text()).toContain('Kelola faktur pembelian obat');
      expect(wrapper.text()).toContain('Logistik');
      expect(wrapper.text()).toContain('Faktur');
      expect(wrapper.findComponent(InvoiceSummaryCards).exists()).toBe(true);
      expect(wrapper.findComponent(InvoiceFilters).exists()).toBe(true);
      expect(wrapper.findComponent(InvoiceTable).exists()).toBe(true);
      expect(wrapper.text()).toContain(initialInvoices[0].invoiceNumber);
    });

    it('shows failure message and Coba Lagi button when invoice load fails and retries cleanly', async () => {
      invoicesService.list.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Koneksi ke server faktur terputus.' } }
      });

      const wrapper = await mountInvoiceView();

      expect(wrapper.text()).toContain('Koneksi ke server faktur terputus.');
      expect(wrapper.text()).not.toContain('Data Faktur Tidak Ditemukan');
      const retryBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Coba Lagi');
      expect(retryBtn).toBeDefined();

      seedDefaultApiMocks();
      await retryBtn.trigger('click');
      await flushPromises();

      expect(invoicesService.list).toHaveBeenCalledTimes(2);
      expect(wrapper.text()).toContain(initialInvoices[0].invoiceNumber);
      expect(wrapper.text()).not.toContain('Koneksi ke server faktur terputus.');
    });

    it('shows reference error banner with Coba Lagi when suppliers or medicines lookup fails', async () => {
      invoicesService.getSuppliersLookup.mockRejectedValueOnce(new Error('Network error'));

      const wrapper = await mountInvoiceView();

      expect(wrapper.text()).toContain('Data referensi pemasok gagal dimuat.');
      expect(wrapper.text()).toContain(initialInvoices[0].invoiceNumber);

      const refAlert = wrapper.findAll('[role="alert"]').find((el) => el.text().includes('Data referensi pemasok gagal dimuat.'));
      expect(refAlert).toBeDefined();
      const retryRefBtn = refAlert.findAll('button').find((b) => b.text().includes('Coba Lagi'));
      expect(retryRefBtn).toBeDefined();

      seedDefaultApiMocks();
      await retryRefBtn.trigger('click');
      await flushPromises();

      expect(wrapper.text()).not.toContain('Data referensi pemasok gagal dimuat.');
    });

    it('keeps add modal and all form inputs including items when API rejects with 422 and displays field errors via onError', async () => {
      invoicesService.create.mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Validasi formulir gagal.',
            errors: {
              invoice_number: ['Nomor faktur sudah pernah digunakan.'],
              'items.0.quantity': ['Kuantitas obat harus lebih besar dari 0.'],
              'items.0.unit_price': ['Harga beli obat tidak boleh bernilai negatif.']
            }
          }
        }
      });

      const wrapper = await mountInvoiceView();
      const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Tambah Faktur'));
      await addBtn.trigger('click');

      await fillValidNewInvoiceForm(wrapper);
      const modal = wrapper.findComponent(InvoiceFormModal);
      await modal.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(modal.props('isOpen')).toBe(true);
      expect(wrapper.find('#form-invoice-number').element.value).toBe('FKT-NEW-2026-001');
      expect(wrapper.find('input[aria-label="Nomor Batch"]').element.value).toBe('B-991');
      expect(wrapper.find('input[aria-label="Jumlah Kuantitas"]').element.value).toBe('5');
      expect(wrapper.find('input[aria-label="Harga Beli Satuan"]').element.value).toBe('48000');
      expect(wrapper.findAll('input[aria-label="Subtotal Item"]')).toHaveLength(1);
      expect(wrapper.text()).toContain('Nomor faktur sudah pernah digunakan.');
      expect(wrapper.text()).toContain('Kuantitas obat harus lebih besar dari 0.');
      expect(wrapper.text()).toContain('Harga beli obat tidak boleh bernilai negatif.');
      expect(wrapper.find('#form-invoice-number').attributes('aria-describedby')).toContain('form-invoice-number-message');
      expect(wrapper.find('input[aria-label="Jumlah Kuantitas"]').attributes('aria-describedby')).toBe('invoice-item-0-quantity-error');
      expect(wrapper.find('input[aria-label="Harga Beli Satuan"]').attributes('aria-describedby')).toBe('invoice-item-0-price-error');
      expect(toastMessages()).toContain('Validasi formulir gagal.');
    });

    it('keeps edit modal and edited inputs intact when updateInvoice rejects', async () => {
      invoicesService.update.mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Gagal memperbarui faktur.',
            errors: {
              invoice_number: ['Nomor faktur sudah digunakan faktur lain.']
            }
          }
        }
      });

      const wrapper = await mountInvoiceView();
      await wrapper.find('button[aria-label^="Edit "]').trigger('click');

      await wrapper.find('#form-invoice-number').setValue('FKT-EDITED-CONFLICT');
      await wrapper.find('input[aria-label="Nomor Batch"]').setValue('B-EDIT-01');
      const modal = wrapper.findComponent(InvoiceFormModal);
      await modal.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(modal.props('isOpen')).toBe(true);
      expect(wrapper.find('#form-invoice-number').element.value).toBe('FKT-EDITED-CONFLICT');
      expect(wrapper.find('input[aria-label="Nomor Batch"]').element.value).toBe('B-EDIT-01');
      expect(wrapper.text()).toContain('Nomor faktur sudah digunakan faktur lain.');
      expect(toastMessages()).toContain('Gagal memperbarui faktur.');
      expect(wrapper.text()).toContain(initialInvoices[0].invoiceNumber);
    });

    it('keeps row and delete dialog with error message when deleteInvoice fails, then deletes on retry', async () => {
      const statefulList = cloneFixture(initialInvoices);
      seedDefaultApiMocks(statefulList);
      invoicesService.remove
        .mockRejectedValueOnce({
          response: {
            status: 500,
            data: { message: 'Faktur gagal dihapus karena terkunci.' }
          }
        })
        .mockImplementationOnce(async (id) => {
          const idx = statefulList.findIndex((i) => Number(i.id) === Number(id));
          if (idx !== -1) statefulList.splice(idx, 1);
          return { success: true };
        });

      const wrapper = await mountInvoiceView();
      const targetInvoiceNumber = initialInvoices[0].invoiceNumber;

      await wrapper.find('button[aria-label^="Hapus "]').trigger('click');
      const deleteDialog = wrapper.findComponent(InvoiceDeleteDialog);
      expect(deleteDialog.props('isOpen')).toBe(true);

      await findConfirmDeleteBtn(deleteDialog).trigger('click');
      await flushPromises();

      expect(deleteDialog.props('isOpen')).toBe(true);
      expect(deleteDialog.text()).toContain('Faktur gagal dihapus karena terkunci.');
      expect(toastMessages()).toContain('Faktur gagal dihapus karena terkunci.');
      expect(wrapper.find('table').text()).toContain(targetInvoiceNumber);

      await findConfirmDeleteBtn(deleteDialog).trigger('click');
      await flushPromises();

      expect(deleteDialog.props('isOpen')).toBe(false);
      expect(wrapper.find('table').text()).not.toContain(targetInvoiceNumber);
      expect(toastMessages()).toContain('Data Faktur berhasil dihapus.');
    });

    it('uses submitting guard to prevent double submit and releases submitting status when request settles', async () => {
      let rejectCreate;
      invoicesService.create.mockImplementationOnce(
        () => new Promise((_, reject) => {
          rejectCreate = reject;
        })
      );

      const wrapper = await mountInvoiceView();
      const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Tambah Faktur'));
      await addBtn.trigger('click');
      await fillValidNewInvoiceForm(wrapper);

      const modal = wrapper.findComponent(InvoiceFormModal);

      await modal.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(modal.props('isSubmitting')).toBe(true);
      const pendingBtn = modal.find('button[type="submit"]');
      expect(pendingBtn.attributes('disabled')).toBeDefined();
      expect(pendingBtn.text()).toContain('Menyimpan...');

      // Trigger double submit while first request is still pending
      await modal.find('form').trigger('submit.prevent');
      await pendingBtn.trigger('click');
      await flushPromises();
      expect(invoicesService.create).toHaveBeenCalledTimes(1);

      // Reject first request -> submitting released, user can retry
      rejectCreate({ response: { status: 500, data: { message: 'Timeout' } } });
      await flushPromises();

      expect(modal.props('isSubmitting')).toBe(false);
      const releasedBtn = modal.find('button[type="submit"]');
      expect(releasedBtn.attributes('disabled')).toBeUndefined();
      expect(releasedBtn.text()).toContain('Simpan Faktur');
    });

    it('uses submitting guard to prevent double delete and releases submitting status when request settles', async () => {
      let rejectDelete;
      invoicesService.remove.mockImplementationOnce(
        () => new Promise((_, reject) => {
          rejectDelete = reject;
        })
      );

      const wrapper = await mountInvoiceView();
      await wrapper.find('button[aria-label^="Hapus "]').trigger('click');
      await flushPromises();

      const deleteDialog = wrapper.findComponent(InvoiceDeleteDialog);
      await findConfirmDeleteBtn(deleteDialog).trigger('click');
      await flushPromises();

      expect(deleteDialog.props('isSubmitting')).toBe(true);
      const pendingDeleteBtn = findConfirmDeleteBtn(deleteDialog);
      expect(pendingDeleteBtn.attributes('disabled')).toBeDefined();
      expect(pendingDeleteBtn.text()).toContain('Menghapus...');

      // Trigger confirm again while request is pending
      deleteDialog.vm.$emit('confirm');
      await pendingDeleteBtn.trigger('click');
      await flushPromises();
      expect(invoicesService.remove).toHaveBeenCalledTimes(1);

      rejectDelete({ response: { status: 500, data: { message: 'Gagal hapus' } } });
      await flushPromises();

      expect(deleteDialog.props('isSubmitting')).toBe(false);
      const releasedDeleteBtn = findConfirmDeleteBtn(deleteDialog);
      expect(releasedDeleteBtn.attributes('disabled')).toBeUndefined();
      expect(releasedDeleteBtn.text()).toContain('Ya, Hapus Faktur');
    });

    it('resets active search filter from empty table state and restores rows', async () => {
      vi.useFakeTimers();
      try {
        const wrapper = await mountInvoiceView();
        const tableSearch = wrapper.find('input[aria-label="Cari dalam hasil"]');
        await tableSearch.setValue('FAKTUR-TIDAK-ADA-999');
        vi.advanceTimersByTime(350);
        await flushPromises();

        expect(wrapper.text()).toContain('Data Faktur Tidak Ditemukan');
        const tableResetBtn = wrapper.findComponent(InvoiceTable).findAll('button').find((b) => b.text().includes('Reset'));
        expect(tableResetBtn).toBeDefined();
        await tableResetBtn.trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain(initialInvoices[0].invoiceNumber);
      } finally {
        vi.useRealTimers();
      }
    });

    it('renders full server total on summary cards and finds second-page invoice via debounced server search', async () => {
      vi.useFakeTimers();
      try {
        const twentyInvoices = Array.from({ length: 20 }, (_, i) => {
          const seq = String(20 - i).padStart(3, '0');
          return {
            id: 3000 + i,
            invoiceNumber: `FKT-SRV-${seq}`,
            referenceNumber: `PO-${seq}`,
            invoiceDate: `2026-10-${String(20 - i).padStart(2, '0')}`,
            dueDate: '2026-12-31',
            supplierId: 1,
            supplierName: 'PT Kimia Farma Trading & Distribution',
            status: 'Belum Lunas',
            totalAmount: 100000,
            items: []
          };
        });
        seedDefaultApiMocks(twentyInvoices);

        const wrapper = await mountInvoiceView();

        // Page 1 shows 10 rows while summary displays all 20 invoices
        expect(wrapper.findAll('tbody tr')).toHaveLength(10);
        expect(wrapper.findComponent(InvoiceSummaryCards).text()).toContain('20');
        expect(wrapper.text()).toContain('Menampilkan 1–10 dari 20');
        expect(wrapper.text()).not.toContain('FKT-SRV-002');

        // Navigate to page 2 directly -> shows remaining rows
        const page2Btn = wrapper.findComponent(InvoiceTable).findAll('button').find((b) => b.text().trim() === '2');
        await page2Btn.trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('FKT-SRV-002');

        // Searching FKT-SRV-001 returns to page 1 with single match
        const tableSearch = wrapper.find('input[aria-label="Cari dalam hasil"]');
        await tableSearch.setValue('FKT-SRV-001');
        vi.advanceTimersByTime(350);
        await flushPromises();

        expect(invoicesService.list).toHaveBeenLastCalledWith(
          expect.objectContaining({ page: 1, search: 'FKT-SRV-001' })
        );
        expect(wrapper.text()).toContain('FKT-SRV-001');
        expect(wrapper.findAll('tbody tr')).toHaveLength(1);
      } finally {
        vi.useRealTimers();
      }
    });
  });

  describe('Form Faktur UI & Conditional Due Date Requirements', () => {
    const baseSuppliers = [{ id: 1, name: 'PT Kalbe Farma', phone: '021-123', city: 'Jakarta' }];
    const baseMedicines = [{ id: 1, name: 'Paracetamol', price: 10000, unit: 'Box' }];

    // 1. Default status Belum Lunas menampilkan Tanggal Jatuh Tempo.
    it('1. Default status Belum Lunas menampilkan Tanggal Jatuh Tempo', () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      const belumLunasRadio = wrapper.find('input[type="radio"][value="Belum Lunas"]');
      expect(belumLunasRadio.element.checked).toBe(true);
      expect(wrapper.find('#form-due-date').exists()).toBe(true);
    });

    // 2. Memilih Lunas menyembunyikan Tanggal Jatuh Tempo.
    it('2. Memilih Lunas menyembunyikan Tanggal Jatuh Tempo', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      expect(wrapper.find('#form-due-date').exists()).toBe(true);
      await wrapper.find('input[type="radio"][value="Lunas"]').setValue(true);
      expect(wrapper.find('#form-due-date').exists()).toBe(false);
    });

    // 3. Memilih Lunas membersihkan nilai Jatuh Tempo.
    it('3. Memilih Lunas membersihkan nilai Jatuh Tempo', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      const dueDateInput = wrapper.find('#form-due-date');
      await dueDateInput.setValue('2026-11-28');
      expect(dueDateInput.element.value).toBe('2026-11-28');

      await wrapper.find('input[type="radio"][value="Lunas"]').setValue(true);
      expect(wrapper.find('#form-due-date').exists()).toBe(false);

      // Check that when switching back, it's empty
      await wrapper.find('input[type="radio"][value="Belum Lunas"]').setValue(true);
      expect(wrapper.find('#form-due-date').element.value).toBe('');
    });

    // 4. Memilih Lunas membersihkan error Jatuh Tempo.
    it('4. Memilih Lunas membersihkan error Jatuh Tempo', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      // Fill invoice number & date
      await wrapper.find('#form-invoice-number').setValue('INV-001');
      await wrapper.find('#form-invoice-date').setValue('2026-10-28');

      // Submit while Belum Lunas without dueDate -> triggers dueDate error
      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.text()).toContain('Tanggal jatuh tempo wajib diisi.');

      // Switch to Lunas -> dueDate error cleared
      await wrapper.find('input[type="radio"][value="Lunas"]').setValue(true);
      expect(wrapper.text()).not.toContain('Tanggal jatuh tempo wajib diisi.');
    });

    // 5. Mengubah kembali ke Belum Lunas menampilkan field kosong.
    it('5. Mengubah kembali ke Belum Lunas menampilkan field kosong', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-due-date').setValue('2026-12-31');
      await wrapper.find('input[type="radio"][value="Lunas"]').setValue(true);
      await wrapper.find('input[type="radio"][value="Belum Lunas"]').setValue(true);

      const dueDateInput = wrapper.find('#form-due-date');
      expect(dueDateInput.exists()).toBe(true);
      expect(dueDateInput.element.value).toBe('');
    });

    // 6. Belum Lunas tanpa Jatuh Tempo tidak dapat disimpan.
    it('6. Belum Lunas tanpa Jatuh Tempo tidak dapat disimpan', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-invoice-number').setValue('INV-001');
      await wrapper.find('#form-invoice-date').setValue('2026-10-28');
      // Select supplier
      const searchInput = wrapper.find('#supplier-search-input');
      await searchInput.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Supplier"] [role="option"]').trigger('click');

      // Add 1 item
      const medSearch = wrapper.find('input[aria-label="Cari Nama atau Kode Obat"]');
      await medSearch.setValue('Para');
      await medSearch.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Obat"] [role="option"]').trigger('click');

      // Submit without due date
      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('submit')).toBeFalsy();
      expect(wrapper.text()).toContain('Tanggal jatuh tempo wajib diisi.');
    });

    // 7. Lunas tanpa Jatuh Tempo dapat disimpan.
    it('7. Lunas tanpa Jatuh Tempo dapat disimpan', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-invoice-number').setValue('INV-PAID-001');
      await wrapper.find('#form-invoice-date').setValue('2026-10-28');
      await wrapper.find('input[type="radio"][value="Lunas"]').setValue(true);

      // Select supplier
      const searchInput = wrapper.find('#supplier-search-input');
      await searchInput.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Supplier"] [role="option"]').trigger('click');

      // Add item
      const medSearch = wrapper.find('input[aria-label="Cari Nama atau Kode Obat"]');
      await medSearch.setValue('Para');
      await medSearch.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Obat"] [role="option"]').trigger('click');

      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('submit')).toBeTruthy();
      const emittedPayload = wrapper.emitted('submit')[0][0].payload;
      expect(emittedPayload.status).toBe('Lunas');
      expect(emittedPayload.dueDate).toBeNull();
    });

    // 8. Gudang Tujuan tidak tampil.
    it('8. Gudang Tujuan tidak tampil', () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      expect(wrapper.find('#form-warehouse').exists()).toBe(false);
      expect(wrapper.text()).not.toContain('Gudang Tujuan');
    });

    // 9. Nomor PO tidak tampil.
    it('9. Nomor PO tidak tampil', () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      expect(wrapper.find('#form-po-number').exists()).toBe(false);
      expect(wrapper.find('#form-reference-number').exists()).toBe(false);
      expect(wrapper.text()).not.toContain('Nomor PO');
      expect(wrapper.text()).not.toContain('Nomor Referensi/PO');
    });

    // 10. Payload tidak memuat Gudang Tujuan dan Nomor PO.
    it('10. Payload tidak memuat Gudang Tujuan dan Nomor PO', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: null,
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-invoice-number').setValue('INV-TEST-001');
      await wrapper.find('#form-invoice-date').setValue('2026-10-28');
      await wrapper.find('#form-due-date').setValue('2026-11-28');

      // Select supplier
      const searchInput = wrapper.find('#supplier-search-input');
      await searchInput.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Supplier"] [role="option"]').trigger('click');

      // Add item
      const medSearch = wrapper.find('input[aria-label="Cari Nama atau Kode Obat"]');
      await medSearch.setValue('Para');
      await medSearch.trigger('focus');
      await wrapper.find('[role="listbox"][aria-label="Pilihan Obat"] [role="option"]').trigger('click');

      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('submit')).toBeTruthy();
      const payload = wrapper.emitted('submit')[0][0].payload;

      expect(payload).not.toHaveProperty('warehouseId');
      expect(payload).not.toHaveProperty('warehouse_id');
      expect(payload).not.toHaveProperty('referenceNumber');
      expect(payload).not.toHaveProperty('reference_number');
      expect(payload).not.toHaveProperty('purchase_order_number');
    });

    // 11. Payload Lunas tidak membawa tanggal Jatuh Tempo lama.
    it('11. Payload Lunas tidak membawa tanggal Jatuh Tempo lama', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 1,
            invoiceNumber: 'INV-EDIT-001',
            invoiceDate: '2026-10-28',
            dueDate: '2026-11-28',
            supplierId: 1,
            status: 'Belum Lunas',
            taxType: 'non_tax',
            items: [{ medicineId: 1, medicineName: 'Paracetamol', quantity: 1, price: 10000, subtotal: 10000 }]
          },
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      // Switch to Lunas
      await wrapper.find('input[type="radio"][value="Lunas"]').setValue(true);

      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('submit')).toBeTruthy();
      const payload = wrapper.emitted('submit')[0][0].payload;
      expect(payload.status).toBe('Lunas');
      expect(payload.dueDate).toBeNull();
    });

    // 12. Mode Edit Lunas tidak menampilkan Jatuh Tempo.
    it('12. Mode Edit Lunas tidak menampilkan Jatuh Tempo', () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 2,
            invoiceNumber: 'INV-EDIT-PAID',
            invoiceDate: '2026-10-28',
            dueDate: null,
            supplierId: 1,
            status: 'Lunas',
            taxType: 'non_tax',
            items: [{ medicineId: 1, medicineName: 'Paracetamol', quantity: 1, price: 10000, subtotal: 10000 }]
          },
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      expect(wrapper.find('input[type="radio"][value="Lunas"]').element.checked).toBe(true);
      expect(wrapper.find('#form-due-date').exists()).toBe(false);
    });

    // 13. Mode Edit Belum Lunas menampilkan Jatuh Tempo lama.
    it('13. Mode Edit Belum Lunas menampilkan Jatuh Tempo lama', () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 3,
            invoiceNumber: 'INV-EDIT-UNPAID',
            invoiceDate: '2026-10-28',
            dueDate: '2026-12-15',
            supplierId: 1,
            status: 'Belum Lunas',
            taxType: 'non_tax',
            items: [{ medicineId: 1, medicineName: 'Paracetamol', quantity: 1, price: 10000, subtotal: 10000 }]
          },
          suppliers: baseSuppliers,
          medicines: baseMedicines,
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      expect(wrapper.find('input[type="radio"][value="Belum Lunas"]').element.checked).toBe(true);
      const dueDateInput = wrapper.find('#form-due-date');
      expect(dueDateInput.exists()).toBe(true);
      expect(dueDateInput.element.value).toBe('2026-12-15');
    });
  });

  describe('Detail Data Faktur Currency Input Group & Sub Total Formatting', () => {
    it('renders Sub Total with separated currency prefix Rp. and formatted Indonesian number', () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 1,
            invoiceNumber: 'FKT-001',
            invoiceDate: '2026-10-28',
            dueDate: '2026-11-28',
            supplierId: 1,
            status: 'Belum Lunas',
            taxType: 'non_tax',
            items: [
              { medicineId: 1, medicineName: 'Paracetamol', quantity: 2, unit: 'Box', price: 8000, discount: 0, subtotal: 16000 }
            ]
          },
          suppliers: [{ id: 1, name: 'PT Supplier' }],
          medicines: [],
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      // Find Sub Total input container
      const subtotalInput = wrapper.find('input[aria-label="Subtotal Item"]');
      expect(subtotalInput.exists()).toBe(true);
      expect(subtotalInput.attributes('readonly')).toBeDefined();
      // Value should be formatted without Rp inside the input itself
      expect(subtotalInput.element.value).toBe('16.000');

      // The prefix element should exist as a separate element in the currency input group
      const inputGroup = subtotalInput.element.parentElement;
      expect(inputGroup).not.toBeNull();
      expect(inputGroup.textContent).toContain('Rp.');
      expect(subtotalInput.attributes('readonly')).toBeDefined();
    });

    it('updates Sub Total in real-time when QTY, price, or discount changes and keeps payload numeric', async () => {
      const wrapper = mount(InvoiceFormModal, {
        props: {
          isOpen: true,
          invoice: {
            id: 1,
            invoiceNumber: 'FKT-001',
            invoiceDate: '2026-10-28',
            dueDate: '2026-11-28',
            supplierId: 1,
            status: 'Belum Lunas',
            taxType: 'non_tax',
            items: [
              { medicineId: 1, medicineName: 'Paracetamol', quantity: 2, unit: 'Box', price: 10000, discount: 20, discountType: 'percentage', subtotal: 16000 }
            ]
          },
          suppliers: [{ id: 1, name: 'PT Supplier' }],
          medicines: [],
          isSubmitting: false,
          formatRupiah: (v) => `Rp ${v}`
        },
        global: { stubs: { teleport: true } }
      });

      const subtotalInput = wrapper.find('input[aria-label="Subtotal Item"]');
      expect(subtotalInput.element.value).toBe('16.000');

      // Change price from 10000 to 20000 -> 2 * 20000 - 20% = 32000
      const priceInput = wrapper.find('input[aria-label="Harga Beli Satuan"]');
      await priceInput.setValue(20000);
      expect(wrapper.find('input[aria-label="Subtotal Item"]').element.value).toBe('32.000');

      // Change discount to 5000 nominal -> 2 * 20000 - 5000 = 35000
      const discType = wrapper.find('select[aria-label="Tipe Diskon"]');
      await discType.setValue('nominal');
      const discVal = wrapper.find('input[aria-label="Diskon Item"]');
      await discVal.setValue(5000);
      expect(wrapper.find('input[aria-label="Subtotal Item"]').element.value).toBe('35.000');

      // Change QTY from 2 to 3 -> 3 * 20000 - 5000 = 55000
      const qtyInput = wrapper.find('input[aria-label="Jumlah Kuantitas"]');
      await qtyInput.setValue(3);
      expect(wrapper.find('input[aria-label="Subtotal Item"]').element.value).toBe('55.000');

      // Submit form and verify subtotal in emitted payload remains a pure numeric value
      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('submit')).toBeTruthy();
      const emittedItem = wrapper.emitted('submit')[0][0].payload.items[0];
      expect(typeof emittedItem.subtotal).toBe('number');
      expect(emittedItem.subtotal).toBe(55000);
    });
  });

  describe('Invoice Date Formatting via dateFormatters (FE-REF-03B.1)', () => {
    it('formats YYYY-MM-DD, SQL datetime, month/year boundaries, and handles null/invalid safely', () => {
      const { formatDateIndo } = useInvoices();

      expect(formatDateIndo('2026-09-12')).toBe('12 Sep 2026');
      expect(formatDateIndo('2025-12-31')).toBe('31 Des 2025');
      expect(formatDateIndo('2026-01-01')).toBe('01 Jan 2026');
      expect(formatDateIndo('2026-11-20 14:30:00')).toBe('20 Nov 2026');
      expect(formatDateIndo(null)).toBe('-');
      expect(formatDateIndo(undefined)).toBe('-');
      expect(formatDateIndo('')).toBe('-');
      expect(formatDateIndo('2026-02-30')).toBe('2026-02-30');
      expect(formatDateIndo('invalid-date')).toBe('invalid-date');
    });

    it('preserves ISO timezone offset instants when formatting timestamps', () => {
      const { formatDateIndo } = useInvoices();
      const isoZ = '2026-11-20T02:00:00Z';
      const d = new Date(isoZ);
      const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
      const expected = `${String(d.getDate()).padStart(2, '0')} ${months[d.getMonth()]} ${d.getFullYear()}`;
      expect(formatDateIndo(isoZ)).toBe(expected);
    });
  });
});
