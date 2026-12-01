import { h } from 'vue';
import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import BaseField from '@/components/ui/BaseField.vue';
import PosSaleView from '../PosSaleView.vue';
import PosSaleTable from '../components/PosSaleTable.vue';
import PosSaleFormModal from '../components/PosSaleFormModal.vue';
import PosSaleDeleteDialog from '../components/PosSaleDeleteDialog.vue';
import PosSaleVoidDialog from '../components/PosSaleVoidDialog.vue';
import PosSaleSummaryCards from '../components/PosSaleSummaryCards.vue';
import PosSaleStatusBadge from '../components/PosSaleStatusBadge.vue';
import PosSaleFilters from '../components/PosSaleFilters.vue';
import PosSaleDetailModal from '../components/PosSaleDetailModal.vue';
import PosSaleDetailView from '../PosSaleDetailView.vue';
import PosSaleStockSelect from '../components/PosSaleStockSelect.vue';
import posSalesService from '@/services/logistics/posSales.service';
import { usePosSales } from '@/composables/logistics/usePosSales';
import { useToast } from '@/composables/core/useToast';
import {
  initialPosSales,
  mockPosCustomers,
  mockPosLocations,
  mockPaymentMethods,
  mockTransactionStatuses,
  mockOtcMedicines,
  mockPosWarehouses,
  mockPosSummary
} from './fixtures/posSales.fixture';

const cloneFixture = (val) => JSON.parse(JSON.stringify(val));

// Mock vue-router preserving original exports
const mockPush = vi.fn();
vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal();
  return {
    ...actual,
    useRouter: () => ({
      push: mockPush
    }),
    useRoute: () => ({
      params: { id: '1' }
    }),
    RouterLink: {
      template: '<a><slot /></a>'
    }
  };
});

describe('Penjualan Bebas (OTC) Module Tests', () => {
  beforeEach(() => {
    useToast().clear();
  });

  describe('usePosSales Composable', () => {
    let composable;

    beforeEach(() => {
      composable = usePosSales();
    });

    afterEach(() => {
      vi.restoreAllMocks();
    });

    it('starts from empty state for sales, summary, and reference lists before loading from API', () => {
      expect(composable.sales.value).toEqual([]);
      expect(composable.locations.value).toEqual([]);
      expect(composable.warehouses.value).toEqual([]);
      expect(composable.customers.value).toEqual([]);
      expect(composable.paymentMethods.value).toEqual([]);
      expect(composable.transactionStatuses.value).toEqual([]);
      expect(composable.otcMedicines.value).toEqual([]);
      expect(composable.tableState.value).toBe('empty');
      expect(composable.pagination.total).toBe(0);
      expect(composable.summary.value.todayTransactions).toBe('0');
      expect(composable.summary.value.productsSold).toBe('0');
      expect(composable.summary.value.totalSalesValue).toBe('0');
      expect(composable.summary.value.cancelledTransactions).toBe('0');
    });

    it('distinguishes loading, error (HTTP 500), empty (data: []), and recovers search/filter/pagination after retry', async () => {
      let rejectFirst;
      const getSalesSpy = vi.spyOn(posSalesService, 'list').mockImplementationOnce(
        () => new Promise((_, reject) => {
          rejectFirst = reject;
        })
      );

      // 1) Loading state while request is in flight
      const firstPromise = composable.fetchSales();
      expect(composable.loading.value).toBe(true);
      expect(composable.tableState.value).toBe('skeleton');
      expect(composable.errorMessage.value).toBe('');

      // 2) HTTP 500 -> error state (must clear rows and NOT show empty state)
      rejectFirst({
        response: { status: 500, data: { message: 'Server Penjualan Bebas bermasalah.' } }
      });
      const firstRes = await firstPromise;

      expect(firstRes.success).toBe(false);
      expect(composable.loading.value).toBe(false);
      expect(composable.tableState.value).toBe('error');
      expect(composable.errorMessage.value).toBe('Server Penjualan Bebas bermasalah.');
      expect(composable.sales.value).toEqual([]);

      // 3) Retry returning HTTP 200 { data: [] } -> empty state with cleared error
      getSalesSpy.mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, per_page: 10, total: 0, last_page: 1, from: 0, to: 0 }
      });
      const emptyRes = await composable.fetchSales();

      expect(emptyRes.success).toBe(true);
      expect(composable.tableState.value).toBe('empty');
      expect(composable.errorMessage.value).toBe('');
      expect(composable.sales.value).toEqual([]);
      expect(composable.paginatedSales.value).toEqual([]);

      // 4) Retry returning paginated data -> search, filters, per_page, and page navigation work
      const page1Items = cloneFixture(initialPosSales).slice(0, 10);
      const page2Items = cloneFixture(initialPosSales).slice(10, 12);
      getSalesSpy.mockResolvedValueOnce({
        data: page1Items,
        meta: { current_page: 1, per_page: 10, total: 12, last_page: 2, from: 1, to: 10 }
      });
      await composable.fetchSales();

      expect(composable.tableState.value).toBe('normal');
      expect(composable.sales.value).toHaveLength(10);
      expect(composable.paginationInfo.value.last_page).toBe(2);

      // Pagination to page 2
      getSalesSpy.mockResolvedValueOnce({
        data: page2Items,
        meta: { current_page: 2, per_page: 10, total: 12, last_page: 2, from: 11, to: 12 }
      });
      await composable.setPage(2);
      expect(getSalesSpy).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2, per_page: 10 }));
      expect(composable.sales.value).toHaveLength(2);

      // Filter + search reset to page 1
      getSalesSpy.mockResolvedValueOnce({
        data: [cloneFixture(initialPosSales[0])],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      await composable.applyFilters({
        transactionNumber: '0042',
        location: 'Farmasi Pusat (Kasir 1)'
      });
      expect(getSalesSpy).toHaveBeenLastCalledWith(
        expect.objectContaining({
          page: 1,
          search: '0042',
          location: 'Farmasi Pusat (Kasir 1)'
        })
      );
      expect(composable.sales.value[0].transactionNumber).toBe('TR-OTC-20260915-0042');

      // Change per-page
      getSalesSpy.mockResolvedValueOnce({
        data: cloneFixture(initialPosSales),
        meta: { current_page: 1, per_page: 25, total: 12, last_page: 1, from: 1, to: 12 }
      });
      await composable.setPerPage(25);
      expect(getSalesSpy).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1, per_page: 25 }));
      expect(composable.sales.value).toHaveLength(12);

      // Reset filters triggers fresh fetch at page 1
      getSalesSpy.mockResolvedValueOnce({
        data: cloneFixture(initialPosSales),
        meta: { current_page: 1, per_page: 25, total: 12, last_page: 1, from: 1, to: 12 }
      });
      await composable.resetFilters();
      expect(composable.appliedFilters.location).toBe('Semua Lokasi');

      // Stale search response is ignored
      let resolveOld;
      let resolveNew;
      getSalesSpy
        .mockImplementationOnce(() => new Promise((r) => { resolveOld = r; }))
        .mockImplementationOnce(() => new Promise((r) => { resolveNew = r; }));

      const oldSearch = composable.setSearch('Lama');
      const newSearch = composable.setSearch('Baru');
      resolveNew({
        data: [{ id: 888, customerName: 'Pembeli Baru', status: 'Lunas' }],
        meta: { current_page: 1, per_page: 25, total: 1, last_page: 1, from: 1, to: 1 }
      });
      await newSearch;
      resolveOld({
        data: [{ id: 777, customerName: 'Pembeli Lama', status: 'Lunas' }],
        meta: { current_page: 1, per_page: 25, total: 1, last_page: 1, from: 1, to: 1 }
      });
      const oldResult = await oldSearch;

      expect(oldResult.stale).toBe(true);
      expect(composable.sales.value[0].customerName).toBe('Pembeli Baru');
    });

    it('strictly rejects plain array or missing meta responses without local pagination math', async () => {
      const listSpy = vi.spyOn(posSalesService, 'list');

      listSpy.mockResolvedValueOnce(cloneFixture(initialPosSales));
      const arrayRes = await composable.fetchSales();
      expect(arrayRes.success).toBe(false);
      expect(composable.tableState.value).toBe('error');
      expect(composable.sales.value).toEqual([]);
      expect(composable.errorMessage.value).toContain('{ data, meta }');
      expect(composable.paginationInfo.value).toMatchObject({ total: 0, last_page: 1, from: 0, to: 0 });

      listSpy.mockResolvedValueOnce({ data: cloneFixture(initialPosSales) });
      const noMetaRes = await composable.fetchSales();
      expect(noMetaRes.success).toBe(false);
      expect(composable.tableState.value).toBe('error');
      expect(composable.sales.value).toEqual([]);
      expect(composable.paginationInfo.value.total).toBe(0);
      expect(composable.paginationInfo.value.last_page).toBe(1);

      // Partial meta with only { total: 20 } must also fail instead of assuming 1 page
      listSpy.mockResolvedValueOnce({
        data: cloneFixture(initialPosSales).slice(0, 10),
        meta: { total: 20 }
      });
      const partialMetaRes = await composable.fetchSales();
      expect(partialMetaRes.success).toBe(false);
      expect(composable.tableState.value).toBe('error');
      expect(composable.sales.value).toEqual([]);
      expect(composable.errorMessage.value).toContain('current_page');
      expect(composable.paginationInfo.value).toMatchObject({ total: 0, last_page: 1, from: 0, to: 0 });
    });

    it('clears loading after save refresh supersedes an in-flight slow search', async () => {
      let resolveSlowSearch;
      const listSpy = vi.spyOn(posSalesService, 'list')
        .mockImplementationOnce(() => new Promise((resolve) => { resolveSlowSearch = resolve; }))
        .mockResolvedValueOnce({
          data: [{ id: 808, status: 'Draft', customerName: 'Pembeli Tersimpan' }],
          meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
        });
      vi.spyOn(posSalesService, 'getSummary').mockResolvedValue({ data: cloneFixture(mockPosSummary) });
      vi.spyOn(posSalesService, 'create').mockResolvedValueOnce({
        data: { id: 808, status: 'Draft', customerName: 'Pembeli Tersimpan' }
      });

      const slowSearch = composable.setSearch('cari-lama');
      expect(composable.loading.value).toBe(true);
      expect(composable.tableState.value).toBe('skeleton');

      const createRes = await composable.createSale({ customerName: 'Pembeli Tersimpan' }, true);
      expect(createRes.success).toBe(true);
      expect(composable.loading.value).toBe(false);
      expect(composable.tableState.value).toBe('normal');

      resolveSlowSearch({
        data: [{ id: 1, status: 'Lunas', customerName: 'Pencarian Lama' }],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      const slowRes = await slowSearch;
      expect(slowRes.stale).toBe(true);
      expect(listSpy).toHaveBeenCalledTimes(2);
      expect(composable.sales.value[0].customerName).toBe('Pembeli Tersimpan');
      expect(composable.loading.value).toBe(false);
      expect(composable.tableState.value).toBe('normal');
    });

    it('loads form options and customers strictly from API and surfaces lookup failure cleanly', async () => {
      const optionsSpy = vi.spyOn(posSalesService, 'getFormOptions').mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Referensi gudang tidak tersedia.' } }
      });
      const custSpy = vi.spyOn(posSalesService, 'getCustomers').mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Referensi pembeli gagal dimuat.' } }
      });

      const optFail = await composable.fetchFormOptions();
      expect(optFail.success).toBe(false);
      expect(composable.optionsError.value).toBe('Referensi gudang tidak tersedia.');
      expect(composable.warehouses.value).toEqual([]);
      expect(composable.locations.value).toEqual([]);

      await composable.fetchCustomers();
      expect(composable.customersError.value).toBe('Referensi pembeli gagal dimuat.');
      expect(composable.customers.value).toEqual([]);

      optionsSpy.mockResolvedValueOnce({
        data: {
          locations: cloneFixture(mockPosLocations),
          warehouses: cloneFixture(mockPosWarehouses),
          paymentMethods: cloneFixture(mockPaymentMethods),
          statuses: cloneFixture(mockTransactionStatuses),
          otcMedicines: cloneFixture(mockOtcMedicines)
        }
      });
      custSpy.mockResolvedValueOnce({ data: cloneFixture(mockPosCustomers) });

      const optOk = await composable.fetchFormOptions();
      await composable.fetchCustomers();

      expect(optOk.success).toBe(true);
      expect(composable.optionsError.value).toBe('');
      expect(composable.warehouses.value).toEqual(mockPosWarehouses);
      expect(composable.locations.value).toEqual(mockPosLocations);
      expect(composable.customersError.value).toBe('');
      expect(composable.customers.value).toEqual(mockPosCustomers);
    });

    it('supports table state switcher simulation', async () => {
      vi.spyOn(posSalesService, 'list').mockResolvedValueOnce({
        data: cloneFixture(initialPosSales),
        meta: { current_page: 1, per_page: 10, total: initialPosSales.length, last_page: 2, from: 1, to: 10 }
      });
      await composable.fetchSales();

      composable.setTableState('skeleton');
      expect(composable.tableState.value).toBe('skeleton');

      composable.setTableState('error');
      expect(composable.tableState.value).toBe('error');
      expect(composable.paginatedSales.value.length).toBe(0);

      composable.setTableState('empty');
      expect(composable.tableState.value).toBe('empty');
      expect(composable.paginatedSales.value.length).toBe(0);

      composable.setTableState('normal');
      expect(composable.tableState.value).toBe('normal');
      expect(composable.paginatedSales.value.length).toBeGreaterThan(0);
    });

    it('creates, voids, and deletes sales correctly', async () => {
      const statefulList = [];
      const makeMeta = () => ({
        current_page: 1,
        per_page: 10,
        total: statefulList.length,
        last_page: 1,
        from: statefulList.length > 0 ? 1 : 0,
        to: statefulList.length
      });

      vi.spyOn(posSalesService, 'getSummary').mockResolvedValue({ data: cloneFixture(mockPosSummary) });
      vi.spyOn(posSalesService, 'list').mockImplementation(async () => ({
        data: cloneFixture(statefulList),
        meta: makeMeta()
      }));
      vi.spyOn(posSalesService, 'create').mockImplementationOnce(async (payload) => {
        const created = {
          id: 9999,
          status: 'Lunas',
          customerName: payload.customerName,
          customerType: payload.customerType,
          location: payload.location,
          paymentMethod: payload.paymentMethod,
          items: payload.items
        };
        statefulList.unshift(created);
        return { data: created };
      });
      vi.spyOn(posSalesService, 'cancelPosSale').mockResolvedValueOnce({ success: true });
      vi.spyOn(posSalesService, 'remove').mockImplementationOnce(async (id) => {
        const idx = statefulList.findIndex((s) => s.id === id);
        if (idx !== -1) statefulList.splice(idx, 1);
        return { success: true };
      });

      const resCreate = await composable.createSale({
        customerName: 'Test Pembeli Baru',
        customerType: 'Umum',
        location: 'Farmasi Pusat (Kasir 1)',
        paymentMethod: 'Tunai',
        items: [
          { name: 'Paracetamol 500 mg Tablet', price: 15000, qty: 2, subtotal: 30000 }
        ]
      }, false);

      expect(resCreate.success).toBe(true);
      expect(composable.sales.value.length).toBe(1);
      expect(composable.sales.value[0].status).toBe('Lunas');
      expect(composable.sales.value[0].customerName).toBe('Test Pembeli Baru');

      const createdId = composable.sales.value[0].id;
      const resVoid = await composable.voidSale(createdId, 'Permintaan pembatalan');
      expect(resVoid.success).toBe(true);
      expect(composable.sales.value[0].status).toBe('Dibatalkan');

      const resDel = await composable.deleteSale(createdId);
      expect(resDel.success).toBe(true);
      expect(composable.sales.value.length).toBe(0);
    });
  });

  describe('PosSaleSummaryCards Component', () => {
    it('renders all four statistical summary cards properly', () => {
      const summary = {
        todayTransactions: '42',
        todayUnit: 'Nota',
        todayChange: '+12% vs kemarin',
        todayCashier: 'Shift 1 & 2 Aktif',
        productsSold: '158',
        productsUnit: 'Unit Sediaan',
        productsSubtitle: 'Obat OTC, Vitamin, BMHP',
        totalSalesCurrency: 'Rp',
        totalSalesValue: '4.875.000',
        totalSalesNet: '100% Kas Masuk Bersih',
        totalSalesAverage: 'Rp 116.071/nota',
        cancelledTransactions: '2',
        cancelledUnit: 'Void Kasir',
        cancelledTotal: 'Rp 142.000',
        cancelledNote: 'Stok dikembalikan'
      };

      const wrapper = mount(PosSaleSummaryCards, {
        props: { summary }
      });

      expect(wrapper.text()).toContain('TRANSAKSI HARI INI');
      expect(wrapper.text()).toContain('42');
      expect(wrapper.text()).toContain('PRODUK TERJUAL');
      expect(wrapper.text()).toContain('158');
      expect(wrapper.text()).toContain('TOTAL PENJUALAN');
      expect(wrapper.text()).toContain('4.875.000');
    });
  });

  describe('PosSaleStatusBadge Component', () => {
    it('renders proper status badges', () => {
      const paid = mount(PosSaleStatusBadge, { props: { value: 'Lunas', type: 'status' } });
      expect(paid.text()).toContain('Lunas');
      expect(paid.html()).toContain('bg-success-subtle');

      const draft = mount(PosSaleStatusBadge, { props: { value: 'Draft', type: 'status' } });
      expect(draft.text()).toContain('Draft');
      expect(draft.html()).toContain('bg-warning-subtle');

      const cancelled = mount(PosSaleStatusBadge, { props: { value: 'Dibatalkan', type: 'status' } });
      expect(cancelled.text()).toContain('Dibatalkan');
      expect(cancelled.html()).toContain('bg-danger-subtle');
    });
  });

  describe('PosSaleFilters Component', () => {
    it('renders filters component and emits apply/reset and toggles collapse', async () => {
      const wrapper = mount(PosSaleFilters, {
        props: {
          filters: {
            transactionNumber: '',
            customerName: '',
            startDate: '',
            endDate: '',
            location: 'Semua Lokasi',
            paymentMethod: 'Semua Metode',
            status: 'Semua Status'
          },
          locations: ['Semua Lokasi', 'Apotek Depan'],
          paymentMethods: ['Semua Metode', 'Tunai'],
          statuses: ['Semua Status', 'Lunas']
        }
      });
      expect(wrapper.find('h2').text()).toBe('Filter Transaksi Penjualan Bebas');

      const toggleBtn = wrapper.findAll('button').find((b) => b.text().includes('Sembunyikan Filter'));
      await toggleBtn.trigger('click');
      expect(wrapper.text()).toContain('Tampilkan Filter');

      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('apply')).toBeTruthy();

      const resetBtn = wrapper.findAll('button').find((b) => b.text().includes('Reset Filter'));
      await resetBtn.trigger('click');
      expect(wrapper.emitted('reset')).toBeTruthy();
    });
  });

  describe('PosSaleDetailModal Component', () => {
    it('displays void banner, metadata, items table, and emits print & close', async () => {
      const saleMock = {
        id: 50,
        transactionNumber: 'TR-OTC-050',
        status: 'Dibatalkan',
        voidReason: 'Salah input item',
        dateDisplay: '30 Nov 2026',
        timeDisplay: '10:00',
        location: 'Apotek Utama',
        cashier: 'Kasir A',
        customerName: 'Budi',
        customerType: 'Umum',
        paymentMethod: 'Tunai',
        items: [{ name: 'Paracetamol', category: 'Analgesik', price: 5000, qty: 2, unit: 'Strip', subtotal: 10000 }],
        totalAmount: 10000,
        paidAmount: 20000,
        changeAmount: 10000
      };

      const wrapper = mount(PosSaleDetailModal, {
        props: { isOpen: true, sale: saleMock },
        global: { stubs: { teleport: true } }
      });

      expect(wrapper.text()).toContain('TR-OTC-050');
      expect(wrapper.text()).toContain('Salah input item');
      expect(wrapper.text()).toContain('Paracetamol');
      expect(wrapper.text()).toContain('Rp 10.000');

      const printBtn = wrapper.findAll('button').find((b) => b.text().includes('Cetak Struk Kasir'));
      await printBtn.trigger('click');
      expect(wrapper.emitted('print')).toBeTruthy();
    });
  });

  describe('PosSaleTable Component (Simplified 4 Columns)', () => {
    it('renders table headers: No., Tanggal, Pembeli, Aksi', () => {
      const items = [
        {
          id: 1,
          date: '2026-09-02',
          formattedDate: '02-09-2026',
          pembeli: 'Person 45655962'
        },
        {
          id: 2,
          date: '2026-09-15',
          formattedDate: '15-09-2026',
          pembeli: 'Bpk. Rahmat Hidayat'
        }
      ];

      const wrapper = mount(PosSaleTable, {
        props: {
          items,
          paginationInfo: {
            current_page: 1,
            per_page: 10,
            last_page: 1,
            total: 2,
            from: 1,
            to: 2
          },
          loading: false
        }
      });

      expect(wrapper.text()).toContain('No.');
      expect(wrapper.text()).toContain('Tanggal');
      expect(wrapper.text()).toContain('Pembeli');
      expect(wrapper.text()).toContain('Aksi');
      expect(wrapper.text()).toContain('02-09-2026');
      expect(wrapper.text()).toContain('Person 45655962');
      expect(wrapper.text()).toContain('15-09-2026');
      expect(wrapper.text()).toContain('Bpk. Rahmat Hidayat');
    });

    it('emits view, edit, and delete events when action buttons are clicked', async () => {
      const items = [
        {
          id: 1,
          formattedDate: '02-09-2026',
          pembeli: 'Person 45655962'
        }
      ];

      const wrapper = mount(PosSaleTable, {
        props: {
          items,
          paginationInfo: { current_page: 1, per_page: 10, total: 1, last_page: 1 },
          loading: false
        }
      });

      const editBtn = wrapper.find('button[aria-label^="Edit Penjualan Bebas"]');
      expect(editBtn.exists()).toBe(true);
      await editBtn.trigger('click');
      expect(wrapper.emitted('edit')).toBeTruthy();

      const detailBtn = wrapper.find('button[aria-label^="Lihat Detail Penjualan"]');
      expect(detailBtn.exists()).toBe(true);
      await detailBtn.trigger('click');
      expect(wrapper.emitted('view')).toBeTruthy();

      const deleteBtn = wrapper.find('button[aria-label^="Hapus Penjualan Bebas"]');
      expect(deleteBtn.exists()).toBe(true);
      await deleteBtn.trigger('click');
      expect(wrapper.emitted('delete')).toBeTruthy();
    });
  });

  describe('PosSaleFormModal Component (Simplified 2 Fields)', () => {
    it('renders Tanggal and Pembeli fields and emits submit with payload', async () => {
      const customers = [
        { id: 70, name: 'Person 45655962', code: 'EMP070' },
        { id: 12, name: 'Bpk. Rahmat Hidayat', code: 'EMP012' }
      ];

      const wrapper = mount(PosSaleFormModal, {
        props: {
          isOpen: true,
          customers,
          saleToEdit: null,
          isSubmitting: false
        },
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      expect(wrapper.text()).toContain('Tambah Penjualan Bebas');
      expect(wrapper.text()).toContain('Tanggal');
      expect(wrapper.text()).toContain('Pembeli');

      const dateInput = wrapper.find('#input-pos-sale-date');
      expect(dateInput.exists()).toBe(true);

      const customerInput = wrapper.find('#input-pos-sale-customer');
      expect(customerInput.exists()).toBe(true);

      await customerInput.setValue('Person 45655962');
      const form = wrapper.find('form');
      await form.trigger('submit.prevent');

      expect(wrapper.emitted('submit')).toBeTruthy();
      const emittedPayload = wrapper.emitted('submit')[0][0];
      expect(emittedPayload.pembeli).toBe('Person 45655962');
    });
  });

  describe('PosSaleView Full Integration', () => {
    afterEach(() => {
      vi.restoreAllMocks();
      mockPush.mockReset();
    });

    it('mounts full view with standard BigSIRS header and opens modal on click', async () => {
      vi.spyOn(posSalesService, 'list').mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, per_page: 10, total: 0, last_page: 1, from: 0, to: 0 }
      });
      vi.spyOn(posSalesService, 'getCustomers').mockResolvedValueOnce({ data: [] });

      const wrapper = mount(PosSaleView);
      await flushPromises();

      // Breadcrumb & Page title
      expect(wrapper.find('h1').text()).toBe('Penjualan Bebas');
      expect(wrapper.text()).toContain('Logistik');
      expect(wrapper.text()).toContain('Penjualan Bebas');
      expect(wrapper.text()).toContain('Kelola data penjualan sediaan secara langsung kepada pembeli.');
      expect(wrapper.text()).toContain('Tambah Penjualan Bebas');

      // Click Tambah Penjualan Bebas opens modal
      const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Tambah Penjualan Bebas'));
      await addBtn.trigger('click');
      expect(wrapper.findComponent(PosSaleFormModal).props('isOpen')).toBe(true);
    });

    it('shows loading, error + retry on HTTP 500, empty state on data: [], and works with search/per-page/pagination after retry', async () => {
      let rejectInitial;
      const getSalesSpy = vi.spyOn(posSalesService, 'list').mockImplementationOnce(
        () => new Promise((_, reject) => {
          rejectInitial = reject;
        })
      );
      const getCustomersSpy = vi.spyOn(posSalesService, 'getCustomers').mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Gagal memuat daftar pembeli.' } }
      });

      const wrapper = mount(PosSaleView, {
        global: {
          stubs: { Teleport: true }
        }
      });

      // 1) Loading state: skeleton shown, NOT error state and NOT empty state
      await wrapper.vm.$nextTick();
      expect(wrapper.findAll('tbody .animate-pulse').length).toBeGreaterThan(0);
      expect(wrapper.text()).not.toContain('Server Penjualan Bebas gagal merespons (500).');
      expect(wrapper.text()).not.toContain('Data Penjualan Bebas Tidak Ditemukan');

      // 2) HTTP 500 on list & customer lookup: error state + retry buttons shown, NO mock data or empty state
      rejectInitial({
        response: { status: 500, data: { message: 'Server Penjualan Bebas gagal merespons (500).' } }
      });
      await flushPromises();

      expect(wrapper.findAll('tbody .animate-pulse').length).toBe(0);
      expect(wrapper.find('tbody').text()).toContain('Server Penjualan Bebas gagal merespons (500).');
      const tableRetryBtn = wrapper.find('tbody').findAll('button').find((b) => b.text().includes('Coba Lagi'));
      expect(tableRetryBtn).toBeDefined();
      expect(wrapper.text()).not.toContain('Data Penjualan Bebas Tidak Ditemukan');

      // Lookup error banner + retry button works for customers
      const custAlertBanner = wrapper.findAll('[role="alert"]').find((el) => el.text().includes('Referensi Pembeli Gagal Dimuat.'));
      expect(custAlertBanner).toBeDefined();
      expect(custAlertBanner.text()).toContain('Gagal memuat daftar pembeli.');

      // Open modal -> lookup retry button is also available inside modal and stays empty
      await wrapper.findAll('button').find((b) => b.text().includes('Tambah Penjualan Bebas')).trigger('click');
      await flushPromises();
      const modalForm = wrapper.findComponent(PosSaleFormModal);
      const modalLookupAlert = modalForm.findAll('[role="alert"]').find((el) => el.text().includes('Gagal memuat daftar pembeli.'));
      expect(modalLookupAlert).toBeDefined();

      getCustomersSpy.mockResolvedValueOnce({ data: cloneFixture(mockPosCustomers) });
      await modalLookupAlert.findAll('button').find((b) => b.text().includes('Coba Lagi')).trigger('click');
      await flushPromises();
      expect(wrapper.text()).not.toContain('Referensi Pembeli Gagal Dimuat.');
      expect(modalForm.props('customers')).toEqual(mockPosCustomers);

      // Close modal
      await modalForm.findAll('button').find((b) => b.text().trim() === 'Batal').trigger('click');
      await flushPromises();

      // 3) Retry list -> server returns HTTP 200 { data: [] } -> displays empty state cleanly
      getSalesSpy.mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, per_page: 10, total: 0, last_page: 1, from: 0, to: 0 }
      });
      await wrapper.find('tbody').findAll('button').find((b) => b.text().includes('Coba Lagi')).trigger('click');
      await flushPromises();

      expect(wrapper.text()).not.toContain('Server Penjualan Bebas gagal merespons (500).');
      expect(wrapper.text()).toContain('Data Penjualan Bebas Tidak Ditemukan');

      // 4) Reload / Reset filter returning multi-page fixture -> search, per-page, and pagination work
      const page1Rows = cloneFixture(initialPosSales).slice(0, 10);
      const page2Rows = cloneFixture(initialPosSales).slice(10, 12);
      getSalesSpy.mockResolvedValueOnce({
        data: page1Rows,
        meta: { current_page: 1, per_page: 10, total: 12, last_page: 2, from: 1, to: 10 }
      });
      await wrapper.find('tbody').findAll('button').find((b) => b.text().includes('Reset Filter')).trigger('click');
      await flushPromises();

      expect(wrapper.findAll('tbody tr').length).toBe(10);
      expect(wrapper.text()).toContain('Bpk. Rahmat Hidayat');

      // Search triggers API call with search param
      getSalesSpy.mockResolvedValueOnce({
        data: [cloneFixture(initialPosSales[0])],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      await wrapper.find('input[aria-label="Cari transaksi penjualan"]').setValue('Rahmat');
      await new Promise((r) => setTimeout(r, 350));
      await flushPromises();

      expect(getSalesSpy).toHaveBeenLastCalledWith(
        expect.objectContaining({ page: 1, per_page: 10, search: 'Rahmat' })
      );
      expect(wrapper.findAll('tbody tr').length).toBe(1);

      // Per-page selector triggers API call with new per_page
      getSalesSpy.mockResolvedValueOnce({
        data: cloneFixture(initialPosSales),
        meta: { current_page: 1, per_page: 25, total: 12, last_page: 2, from: 1, to: 12 }
      });
      await wrapper.find('#records-select').setValue('25');
      await flushPromises();
      expect(getSalesSpy).toHaveBeenLastCalledWith(
        expect.objectContaining({ page: 1, per_page: 25 })
      );

      // Pagination page 2 triggers API call with page: 2
      getSalesSpy.mockResolvedValueOnce({
        data: page2Rows,
        meta: { current_page: 2, per_page: 25, total: 12, last_page: 2, from: 11, to: 12 }
      });
      await wrapper.findComponent(PosSaleTable).vm.$emit('page-change', 2);
      await flushPromises();
      expect(getSalesSpy).toHaveBeenLastCalledWith(
        expect.objectContaining({ page: 2, per_page: 25 })
      );
      expect(wrapper.findAll('tbody tr').length).toBe(2);
    });
  });

  describe('PosSaleStockSelect Component', () => {
    it('renders input box with placeholder and chevron indicator', () => {
      const wrapper = mount(PosSaleStockSelect, {
        props: {
          warehouseId: 1,
          warehouseName: 'Gudang Utama',
          modelValue: ''
        },
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      expect(wrapper.find('input#detail-input-medicine').exists()).toBe(true);
      expect(wrapper.findAll('svg').length).toBeGreaterThanOrEqual(2);
    });

    it('requires at least 2 characters before searching and opens dropdown', async () => {
      const wrapper = mount(PosSaleStockSelect, {
        props: {
          warehouseId: 1,
          warehouseName: 'Gudang Utama',
          modelValue: ''
        },
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      const input = wrapper.find('input#detail-input-medicine');
      await input.setValue('a');
      await input.trigger('input');
      expect(wrapper.vm.isOpen).toBe(true);
      expect(wrapper.vm.options.length).toBe(0);
    });

    it('emits clear and update:modelValue when clear button is clicked', async () => {
      const wrapper = mount(PosSaleStockSelect, {
        props: {
          warehouseId: 1,
          warehouseName: 'Gudang Utama',
          modelValue: '123'
        },
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      wrapper.vm.selectedStockItem = {
        stock_id: 123,
        item_name: 'Amoxan Drop'
      };
      await wrapper.vm.$nextTick();

      const clearBtn = wrapper.find('button[aria-label="Hapus pilihan"]');
      expect(clearBtn.exists()).toBe(true);
      await clearBtn.trigger('click');

      expect(wrapper.emitted('clear')).toBeTruthy();
      expect(wrapper.emitted('update:modelValue')).toBeTruthy();
      expect(wrapper.emitted('update:modelValue')[0][0]).toBe('');
    });

    it('searches available stocks when at least 2 characters are typed and populates options', async () => {
      vi.spyOn(posSalesService, 'getAvailableStocks').mockResolvedValue({
        data: [
          {
            id: 87,
            stock_id: 87,
            item_id: 134,
            item_name: 'Amoxicilin syr kering 250 mg / 5ml',
            item_code: 'DRG000001984',
            batch_number: 'FFFF',
            expiry_date: '2026-11-11',
            available_stock: 500,
            selling_price: 1000,
            unit_name: 'Botol 60 ml'
          }
        ]
      });

      const wrapper = mount(PosSaleStockSelect, {
        props: {
          warehouseId: 1,
          warehouseName: 'Gudang Utama',
          saleDate: '2026-09-02',
          modelValue: ''
        },
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      const input = wrapper.find('input#detail-input-medicine');
      await input.setValue('amo');
      await input.trigger('input');

      // Wait for debounce 300ms and promise resolution
      await new Promise((r) => setTimeout(r, 450));
      await wrapper.vm.$nextTick();
      await wrapper.vm.$nextTick();

      expect(posSalesService.getAvailableStocks).toHaveBeenCalledWith(
        1,
        expect.objectContaining({ search: 'amo', issue_date: '2026-09-02' }),
        expect.anything()
      );

      expect(wrapper.vm.options.length).toBe(1);
      expect(wrapper.vm.options[0].item_name).toBe('Amoxicilin syr kering 250 mg / 5ml');
      expect(wrapper.vm.errorMessage).toBe('');
    });

    it('never falls back to warehouse-stocks if getAvailableStocks throws non-abort error and preserves saleDate on retry', async () => {
      const stockSpy = vi.spyOn(posSalesService, 'getAvailableStocks')
        .mockRejectedValueOnce(new Error('Endpoint error'))
        .mockResolvedValueOnce({
          data: [
            {
              id: 87,
              stock_id: 87,
              item_id: 134,
              item_name: 'Amoxicilin syr kering 250 mg / 5ml',
              item_code: 'DRG000001984',
              batch_number: 'FFFF',
              expiry_date: '2027-11-11',
              available_stock: 500,
              selling_price: 1000,
              unit_name: 'Botol 60 ml'
            }
          ]
        });

      expect('getWarehouseStocks' in posSalesService).toBe(false);

      const wrapper = mount(PosSaleStockSelect, {
        props: {
          warehouseId: 1,
          warehouseName: 'Gudang Utama',
          saleDate: '2026-11-30',
          modelValue: ''
        },
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      const input = wrapper.find('input#detail-input-medicine');
      await input.setValue('amo');
      await input.trigger('input');

      await new Promise((r) => setTimeout(r, 450));
      await wrapper.vm.$nextTick();
      await wrapper.vm.$nextTick();

      expect(stockSpy).toHaveBeenCalledTimes(1);
      expect(stockSpy).toHaveBeenCalledWith(
        1,
        expect.objectContaining({ search: 'amo', issue_date: '2026-11-30' }),
        expect.anything()
      );
      expect(wrapper.vm.errorMessage).toBe('Gagal memuat sediaan. Silakan coba lagi.');
      expect(wrapper.vm.options).toEqual([]);

      const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
      expect(retryBtn).toBeDefined();
      await retryBtn.trigger('click');
      await flushPromises();

      expect(stockSpy).toHaveBeenCalledTimes(2);
      expect(stockSpy).toHaveBeenLastCalledWith(
        1,
        expect.objectContaining({ search: 'amo', issue_date: '2026-11-30' }),
        expect.anything()
      );
      expect(wrapper.vm.errorMessage).toBe('');
      expect(wrapper.vm.options).toHaveLength(1);
    });

    it('mengekspos role combobox, status buka, hubungan listbox, opsi aktif, dan label BaseField “Nama Sediaan”', async () => {
      vi.useFakeTimers();
      try {
        vi.spyOn(posSalesService, 'getAvailableStocks').mockResolvedValue({
          data: [
            {
              id: 87,
              stock_id: 87,
              item_id: 134,
              item_name: 'Amoxicilin syr kering 250 mg / 5ml',
              item_code: 'DRG000001984',
              batch_number: 'BATCH-01',
              expiry_date: '2027-11-11',
              available_stock: 50,
              selling_price: 12000,
              unit_name: 'Botol'
            },
            {
              id: 88,
              stock_id: 88,
              item_id: 135,
              item_name: 'Amoxicillin 500 mg Kapsul',
              item_code: 'DRG000001985',
              batch_number: 'BATCH-02',
              expiry_date: '2028-01-15',
              available_stock: 100,
              selling_price: 8000,
              unit_name: 'Box'
            }
          ]
        });

        const wrapper = mount(BaseField, {
          props: {
            id: 'detail-input-medicine',
            label: 'Nama Sediaan',
            required: true,
            error: 'Sediaan wajib dipilih.'
          },
          slots: {
            default: () =>
              h(PosSaleStockSelect, {
                id: 'detail-input-medicine',
                warehouseId: 1,
                warehouseName: 'Gudang Utama',
                saleDate: '2026-11-30',
                modelValue: '',
                error: 'Sediaan wajib dipilih.'
              })
          }
        });

        const label = wrapper
          .findAll('label')
          .find((node) => node.text().replace('*', '').trim() === 'Nama Sediaan');
        expect(label).toBeDefined();

        const combobox = wrapper.get(`[role="combobox"][aria-labelledby="${label.attributes('id')}"]`);
        expect(label.attributes('for')).toBe(combobox.attributes('id'));
        expect(combobox.attributes('aria-autocomplete')).toBe('list');
        expect(combobox.attributes('aria-haspopup')).toBe('listbox');
        expect(combobox.attributes('aria-expanded')).toBe('false');
        expect(combobox.attributes('aria-invalid')).toBe('true');
        expect(combobox.attributes('aria-activedescendant')).toBeUndefined();
        const describedById = combobox.attributes('aria-describedby');
        expect(describedById).toBeTruthy();
        expect(wrapper.get(`#${describedById}`).text()).toBe('Sediaan wajib dipilih.');

        const controlsId = combobox.attributes('aria-controls');
        expect(controlsId).toBeTruthy();

        await combobox.setValue('amo');
        await combobox.trigger('input');
        vi.advanceTimersByTime(350);
        await flushPromises();

        expect(combobox.attributes('aria-expanded')).toBe('true');
        const listbox = wrapper.get(`#${controlsId}`);
        expect(listbox.attributes('role')).toBe('listbox');

        const options = listbox.findAll('[role="option"]');
        expect(options).toHaveLength(2);
        expect(combobox.attributes('aria-activedescendant')).toBe(options[0].attributes('id'));

        await combobox.trigger('keydown', { key: 'ArrowDown' });
        expect(combobox.attributes('aria-activedescendant')).toBe(options[1].attributes('id'));

        await combobox.trigger('keydown', { key: 'ArrowUp' });
        expect(combobox.attributes('aria-activedescendant')).toBe(options[0].attributes('id'));

        await combobox.trigger('keydown', { key: 'Escape' });
        expect(combobox.attributes('aria-expanded')).toBe('false');
        expect(combobox.attributes('aria-activedescendant')).toBeUndefined();

        await combobox.trigger('keydown', { key: 'ArrowDown' });
        expect(combobox.attributes('aria-expanded')).toBe('true');
        expect(combobox.attributes('aria-activedescendant')).toBe(options[0].attributes('id'));

        await combobox.trigger('keydown', { key: 'ArrowDown' });
        await combobox.trigger('keydown', { key: 'Enter' });
        await flushPromises();

        expect(combobox.attributes('aria-expanded')).toBe('false');
        expect(combobox.attributes('aria-activedescendant')).toBeUndefined();
        const stockSelect = wrapper.findComponent(PosSaleStockSelect);
        expect(stockSelect.emitted('update:modelValue')?.[0]).toEqual([88]);
        expect(stockSelect.emitted('select')?.[0]?.[0]?.item_name).toBe('Amoxicillin 500 mg Kapsul');
      } finally {
        vi.useRealTimers();
      }
    });

    it('menampilkan pesan hasil kosong saat endpoint { data: [] } tanpa menampilkan error', async () => {
      vi.useFakeTimers();
      try {
        vi.spyOn(posSalesService, 'getAvailableStocks').mockResolvedValueOnce({ data: [] });

        const wrapper = mount(PosSaleStockSelect, {
          props: {
            warehouseId: 1,
            warehouseName: 'Gudang Utama',
            saleDate: '2026-11-30',
            modelValue: ''
          }
        });

        const combobox = wrapper.get('[role="combobox"]');
        await combobox.setValue('xyz');
        await combobox.trigger('input');
        vi.advanceTimersByTime(350);
        await flushPromises();

        expect(wrapper.vm.errorMessage).toBe('');
        expect(wrapper.text()).toContain('Sediaan tidak ditemukan');
        expect(wrapper.text()).not.toContain('Gagal memuat sediaan. Silakan coba lagi.');
      } finally {
        vi.useRealTimers();
      }
    });

    it('menolak respons non-kontrak (array polos / data.data) sebagai kegagalan muat dan mendukung retry', async () => {
      vi.useFakeTimers();
      try {
        const stockSpy = vi
          .spyOn(posSalesService, 'getAvailableStocks')
          .mockResolvedValueOnce([{ stock_id: 1, item_name: 'Array Polos' }])
          .mockResolvedValueOnce({ data: { data: [{ stock_id: 2, item_name: 'Nested Data' }] } })
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 201,
                item_id: 1,
                item_name: 'Paracetamol 500 mg Tablet',
                item_code: 'MED-001',
                batch_number: 'P-01',
                expiry_date: '2028-01-01',
                available_stock: 40,
                selling_price: 5000,
                unit_name: 'Strip'
              }
            ]
          });

        const wrapper = mount(PosSaleStockSelect, {
          props: {
            warehouseId: 1,
            warehouseName: 'Gudang Utama',
            saleDate: '2026-11-30',
            modelValue: ''
          }
        });

        const combobox = wrapper.get('[role="combobox"]');
        await combobox.setValue('par');
        await combobox.trigger('input');
        vi.advanceTimersByTime(350);
        await flushPromises();

        expect(wrapper.vm.errorMessage).toBe('Gagal memuat sediaan. Silakan coba lagi.');
        expect(wrapper.text()).toContain('Gagal memuat sediaan. Silakan coba lagi.');
        expect(wrapper.text()).not.toContain('Sediaan tidak ditemukan');

        const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
        expect(retryBtn).toBeDefined();
        await retryBtn.trigger('click');
        await flushPromises();
        expect(wrapper.vm.errorMessage).toBe('Gagal memuat sediaan. Silakan coba lagi.');

        await retryBtn.trigger('click');
        await flushPromises();
        expect(stockSpy).toHaveBeenCalledTimes(3);
        expect(wrapper.vm.errorMessage).toBe('');
        expect(wrapper.text()).toContain('Paracetamol 500 mg Tablet');
      } finally {
        vi.useRealTimers();
      }
    });

    it('mengabaikan respons pencarian terlambat dan AbortError tanpa merusak hasil terbaru', async () => {
      vi.useFakeTimers();
      try {
        let resolveFirst;
        const firstPromise = new Promise((resolve) => {
          resolveFirst = resolve;
        });

        vi.spyOn(posSalesService, 'getAvailableStocks')
          .mockReturnValueOnce(firstPromise)
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 202,
                item_id: 2,
                item_name: 'Paracetamol Sirup 120 mg',
                item_code: 'MED-002',
                batch_number: 'P-02',
                expiry_date: '2028-05-01',
                available_stock: 25,
                selling_price: 15000,
                unit_name: 'Botol'
              }
            ]
          });

        const wrapper = mount(PosSaleStockSelect, {
          props: {
            warehouseId: 1,
            warehouseName: 'Gudang Utama',
            saleDate: '2026-11-30',
            modelValue: ''
          }
        });

        const combobox = wrapper.get('[role="combobox"]');
        await combobox.setValue('amo');
        await combobox.trigger('input');
        vi.advanceTimersByTime(350);
        await flushPromises();

        await combobox.setValue('par');
        await combobox.trigger('input');
        vi.advanceTimersByTime(350);
        await flushPromises();

        expect(wrapper.text()).toContain('Paracetamol Sirup 120 mg');

        resolveFirst({
          data: [
            {
              stock_id: 201,
              item_id: 1,
              item_name: 'Amoxicillin Terlambat',
              item_code: 'MED-001',
              batch_number: 'A-01',
              expiry_date: '2028-01-01',
              available_stock: 10,
              selling_price: 5000,
              unit_name: 'Box'
            }
          ]
        });
        await flushPromises();

        expect(wrapper.text()).toContain('Paracetamol Sirup 120 mg');
        expect(wrapper.text()).not.toContain('Amoxicillin Terlambat');
        expect(wrapper.vm.errorMessage).toBe('');

        vi.spyOn(posSalesService, 'getAvailableStocks').mockRejectedValueOnce(
          Object.assign(new Error('Aborted'), { name: 'AbortError' })
        );
        await combobox.setValue('ibu');
        await combobox.trigger('input');
        vi.advanceTimersByTime(350);
        await flushPromises();
        expect(wrapper.vm.errorMessage).toBe('');
        expect(wrapper.findAll('button').some((b) => b.text().includes('Coba Lagi'))).toBe(false);

        const { fetchAvailableStocks } = usePosSales({ autoFetch: false });
        vi.spyOn(posSalesService, 'getAvailableStocks')
          .mockResolvedValueOnce({ data: [{ stock_id: 203, item_name: 'Ibuprofen' }] })
          .mockResolvedValueOnce([{ stock_id: 204, item_name: 'Array Polos' }])
          .mockResolvedValueOnce({ data: { data: [{ stock_id: 205, item_name: 'Nested Data' }] } });

        await expect(fetchAvailableStocks(1, 'ibu', '2026-11-30')).resolves.toEqual([
          { stock_id: 203, item_name: 'Ibuprofen' }
        ]);
        await expect(fetchAvailableStocks(1, 'arr', '2026-11-30')).resolves.toEqual([]);
        await expect(fetchAvailableStocks(1, 'nes', '2026-11-30')).resolves.toEqual([]);
      } finally {
        vi.useRealTimers();
      }
    });

    it('mengosongkan opsi lama saat mengetik kata baru dan melindungi Enter sebelum pencarian baru selesai', async () => {
      vi.useFakeTimers();
      try {
        vi.spyOn(posSalesService, 'getAvailableStocks')
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 201,
                item_id: 1,
                item_name: 'Amoxicillin 500 mg Kapsul',
                item_code: 'MED-001',
                batch_number: 'A-01',
                expiry_date: '2028-01-01',
                available_stock: 40,
                selling_price: 5000,
                unit_name: 'Strip'
              }
            ]
          })
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 202,
                item_id: 2,
                item_name: 'Paracetamol 500 mg Tablet',
                item_code: 'MED-002',
                batch_number: 'P-01',
                expiry_date: '2028-05-01',
                available_stock: 25,
                selling_price: 4000,
                unit_name: 'Strip'
              },
              {
                stock_id: 203,
                item_id: 3,
                item_name: 'Paracetamol Sirup 120 mg',
                item_code: 'MED-003',
                batch_number: 'P-02',
                expiry_date: '2028-06-01',
                available_stock: 15,
                selling_price: 15000,
                unit_name: 'Botol'
              }
            ]
          });

        const formSubmitSpy = vi.fn();
        const wrapper = mount({
          components: { PosSaleStockSelect },
          setup() {
            return { formSubmitSpy };
          },
          template: `
            <form @submit.prevent="formSubmitSpy">
              <PosSaleStockSelect
                :warehouse-id="1"
                warehouse-name="Gudang Utama"
                sale-date="2026-11-30"
                model-value=""
              />
            </form>
          `
        });

        let enterDefaultPrevented = false;
        wrapper.element.addEventListener('keydown', (ev) => {
          if (ev.key === 'Enter') {
            enterDefaultPrevented = ev.defaultPrevented;
          }
        });

        const stockSelect = wrapper.findComponent(PosSaleStockSelect);
        const combobox = wrapper.get('[role="combobox"]');

        await combobox.setValue('amo');
        vi.advanceTimersByTime(350);
        await flushPromises();
        expect(wrapper.text()).toContain('Amoxicillin 500 mg Kapsul');
        expect(combobox.attributes('aria-activedescendant')).toBeTruthy();

        // Ubah kata -> opsi lama & opsi aktif wajib kosong seketika
        await combobox.setValue('par');
        expect(stockSelect.vm.options).toEqual([]);
        expect(combobox.attributes('aria-activedescendant')).toBeUndefined();

        // Enter selama pencarian masih dijadwalkan -> tidak boleh memilih stok lama atau submit form
        await combobox.trigger('keydown', { key: 'Enter' });
        expect(enterDefaultPrevented).toBe(true);
        expect(stockSelect.emitted('select')).toBeUndefined();
        expect(formSubmitSpy).not.toHaveBeenCalled();

        // Selesaikan pencarian baru -> Escape, buka kembali, navigasi panah, lalu pilih dengan Enter
        vi.advanceTimersByTime(350);
        await flushPromises();
        const latestOptions = wrapper.findAll('[role="option"]');
        expect(latestOptions).toHaveLength(2);

        await combobox.trigger('keydown', { key: 'Escape' });
        expect(combobox.attributes('aria-expanded')).toBe('false');
        await combobox.trigger('keydown', { key: 'ArrowDown' });
        expect(combobox.attributes('aria-expanded')).toBe('true');
        await combobox.trigger('keydown', { key: 'ArrowDown' });
        await combobox.trigger('keydown', { key: 'Enter' });

        expect(stockSelect.emitted('select')).toHaveLength(1);
        expect(stockSelect.emitted('select')[0][0].stock_id).toBe(203);
      } finally {
        vi.useRealTimers();
      }
    });

    it('membatalkan respons awal yang tertahan saat kata diubah agar opsi lama tidak muncul kembali sebelum request baru berjalan', async () => {
      vi.useFakeTimers();
      try {
        vi.restoreAllMocks();
        let resolveFirst;
        let firstSignal;
        const firstPromise = new Promise((resolve) => {
          resolveFirst = resolve;
        });

        const stockSpy = vi
          .spyOn(posSalesService, 'getAvailableStocks')
          .mockImplementationOnce((_whId, _params, config) => {
            firstSignal = config.signal;
            return firstPromise;
          })
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 204,
                item_id: 4,
                item_name: 'Paracetamol Infus 100 ml',
                item_code: 'MED-004',
                batch_number: 'P-04',
                expiry_date: '2028-08-01',
                available_stock: 12,
                selling_price: 25000,
                unit_name: 'Botol'
              }
            ]
          });

        const wrapper = mount(PosSaleStockSelect, {
          props: {
            warehouseId: 1,
            warehouseName: 'Gudang Utama',
            saleDate: '2026-11-30',
            modelValue: ''
          }
        });

        const combobox = wrapper.get('[role="combobox"]');
        await combobox.setValue('amo');
        vi.advanceTimersByTime(350);
        expect(stockSpy).toHaveBeenCalledTimes(1);
        expect(firstSignal.aborted).toBe(false);

        await combobox.setValue('par');
        expect(firstSignal.aborted).toBe(true);
        expect(stockSpy).toHaveBeenCalledTimes(1);

        resolveFirst({
          data: [
            {
              stock_id: 201,
              item_id: 1,
              item_name: 'Amoxicillin Lama Tertahan',
              item_code: 'MED-001',
              batch_number: 'A-01',
              expiry_date: '2028-01-01',
              available_stock: 40,
              selling_price: 5000,
              unit_name: 'Strip'
            }
          ]
        });
        await flushPromises();

        expect(wrapper.vm.options).toEqual([]);
        expect(wrapper.text()).not.toContain('Amoxicillin Lama Tertahan');

        vi.advanceTimersByTime(350);
        await flushPromises();
        expect(stockSpy).toHaveBeenCalledTimes(2);
        expect(wrapper.text()).toContain('Paracetamol Infus 100 ml');
        await combobox.trigger('keydown', { key: 'Enter' });
        expect(wrapper.emitted('select')?.[0]?.[0]?.stock_id).toBe(204);
      } finally {
        vi.useRealTimers();
      }
    });
  });

  describe('PosSaleDetailView Component', () => {
    afterEach(() => {
      vi.restoreAllMocks();
    });

    it('renders 3 cards: INFO, FORM DETAIL, and DETAIL LIST DATA with Total and Print Nota', async () => {
      vi.spyOn(posSalesService, 'getFormOptions').mockResolvedValueOnce({
        data: { warehouses: cloneFixture(mockPosWarehouses) }
      });
      vi.spyOn(posSalesService, 'getPosSale').mockResolvedValueOnce({
        data: { id: 1, date: '2026-10-31', pembeli: 'Person Test', status: 'Draft', items: [] }
      });
      vi.spyOn(posSalesService, 'getAvailableStocks').mockResolvedValue({ data: [] });

      const wrapper = mount(PosSaleDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: {
              template: '<a><slot /></a>'
            }
          }
        }
      });
      await flushPromises();

      expect(wrapper.exists()).toBe(true);
      expect(wrapper.text()).toContain('INFO');
      expect(wrapper.text()).toContain('FORM DETAIL');
      expect(wrapper.text()).toContain('DETAIL LIST DATA');

      const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {});
      const printBtn = wrapper.findAll('button').find((b) => b.text().includes('Print Nota'));
      expect(printBtn).toBeDefined();
      await printBtn.trigger('click');
      expect(printSpy).toHaveBeenCalledTimes(1);
    });

    it('shows warehouse lookup error with retry and never fabricates fallback warehouses when API fails', async () => {
      const optSpy = vi.spyOn(posSalesService, 'getFormOptions').mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Gagal memuat gudang dari server.' } }
      });
      vi.spyOn(posSalesService, 'getPosSale').mockResolvedValueOnce({
        data: { id: 1, date: '2026-10-31', pembeli: 'Person Test', status: 'Draft', items: [] }
      });
      const stockSpy = vi.spyOn(posSalesService, 'getAvailableStocks').mockResolvedValue({ data: [] });

      const wrapper = mount(PosSaleDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: { template: '<a><slot /></a>' }
          }
        }
      });
      await flushPromises();

      expect(wrapper.vm.normalizedWarehouses).toEqual([]);
      expect(wrapper.find('#detail-input-warehouse').attributes('disabled')).toBeDefined();
      const whLookupAlert = wrapper.findAll('[role="alert"]').find((el) => el.text().includes('Gagal memuat gudang dari server.'));
      expect(whLookupAlert).toBeDefined();
      expect(stockSpy).not.toHaveBeenCalled();

      // Retry succeeds -> populates API warehouses and loads available stocks
      optSpy.mockResolvedValueOnce({
        data: { warehouses: [{ id: 5, name: 'Apotek Depo IGD' }] }
      });
      await whLookupAlert.findAll('button').find((b) => b.text().includes('Coba Lagi')).trigger('click');
      await flushPromises();

      expect(wrapper.text()).not.toContain('Gagal memuat gudang dari server.');
      expect(wrapper.vm.normalizedWarehouses).toEqual([{ id: 5, name: 'Apotek Depo IGD' }]);
      expect(wrapper.vm.formDetail.warehouseId).toBe(5);
      expect(stockSpy).toHaveBeenCalledWith(5, expect.anything());
    });

    it('toggles collapse on clicking btn-collapse in FORM DETAIL header', async () => {
      vi.spyOn(posSalesService, 'getFormOptions').mockResolvedValueOnce({
        data: { warehouses: [{ id: 1, name: 'Gudang Utama' }] }
      });
      vi.spyOn(posSalesService, 'getPosSale').mockResolvedValueOnce({
        data: { id: 1, date: '2026-10-31', pembeli: 'Person Test', status: 'Draft', items: [] }
      });
      vi.spyOn(posSalesService, 'getAvailableStocks').mockResolvedValue({ data: [] });

      const wrapper = mount(PosSaleDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: {
              template: '<a><slot /></a>'
            }
          }
        }
      });
      await flushPromises();

      const collapseBtn = wrapper.find('button[aria-label="Tutup Form Detail"]');
      expect(collapseBtn.exists()).toBe(true);
      expect(wrapper.vm.isFormCollapsed).toBe(false);

      // Click to collapse
      await collapseBtn.trigger('click');
      expect(wrapper.vm.isFormCollapsed).toBe(true);

      // Click to expand again
      await wrapper.find('button[aria-label="Buka Form Detail"]').trigger('click');
      expect(wrapper.vm.isFormCollapsed).toBe(false);
    });
  });

  describe('PosSale Date Formatting via dateFormatters (FE-REF-03B.1)', () => {
    it('formats YYYY-MM-DD, SQL datetime, DD-MM-YYYY passthrough, ISO instant, and null/invalid cleanly', () => {
      const { formatDateIndo } = usePosSales();

      expect(formatDateIndo('2026-09-12')).toBe('12-09-2026');
      expect(formatDateIndo('2025-12-31')).toBe('31-12-2025');
      expect(formatDateIndo('2026-01-01')).toBe('01-01-2026');
      expect(formatDateIndo('2026-11-20 14:30:00')).toBe('20-11-2026');
      expect(formatDateIndo('12-09-2026')).toBe('12-09-2026');
      expect(formatDateIndo(null)).toBe('-');
      expect(formatDateIndo(undefined)).toBe('-');
      expect(formatDateIndo('')).toBe('-');
      expect(formatDateIndo('2026-02-30')).toBe('2026-02-30');
      expect(formatDateIndo('invalid')).toBe('invalid');

      const isoZ = '2026-11-20T02:00:00Z';
      const d = new Date(isoZ);
      const expected = `${String(d.getDate()).padStart(2, '0')}-${String(d.getMonth() + 1).padStart(2, '0')}-${d.getFullYear()}`;
      expect(formatDateIndo(isoZ)).toBe(expected);
    });

    it('renders DD-MM-YYYY consistently in PosSaleTable without shifting date-only strings', () => {
      const wrapper = mount(PosSaleTable, {
        props: {
          items: [
            { id: 1, transaction_date: '2026-01-01', customer_name: 'Pembeli Umum' },
            { id: 2, date: '12-09-2026', pembeli: 'Pembeli Pasien' }
          ],
          paginationInfo: { current_page: 1, last_page: 1, per_page: 10, total: 2, from: 1, to: 2 },
          loading: false,
          search: ''
        }
      });

      expect(wrapper.text()).toContain('01-01-2026');
      expect(wrapper.text()).toContain('12-09-2026');
    });
  });

  describe('PosSale Error Handling, Delete vs Void Separation, and Server Refresh', () => {
    afterEach(() => {
      vi.restoreAllMocks();
      mockPush.mockReset();
    });

    it('createSale supports Draft and Lunas strictly from API response and rejects missing id/status or API errors', async () => {
      const composable = usePosSales();
      const statefulList = [];
      const initialCount = composable.sales.value.length;
      vi.spyOn(posSalesService, 'getSummary').mockResolvedValue({ data: cloneFixture(mockPosSummary) });
      vi.spyOn(posSalesService, 'list').mockImplementation(async () => ({
        data: cloneFixture(statefulList),
        meta: {
          current_page: 1,
          per_page: 10,
          total: statefulList.length,
          last_page: 1,
          from: statefulList.length > 0 ? 1 : 0,
          to: statefulList.length
        }
      }));

      // API failure must return normalized failure without adding a row
      const createSpy = vi.spyOn(posSalesService, 'create').mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Data pembeli tidak valid.',
            errors: { customer_name: ['Nama pembeli tidak boleh kosong.'] }
          }
        }
      });

      const failedRes = await composable.createSale({ customerName: '' }, true);
      expect(failedRes.success).toBe(false);
      expect(failedRes.status).toBe(422);
      expect(failedRes.message).toBe('Data pembeli tidak valid.');
      expect(failedRes.fieldErrors.customer_name).toBe('Nama pembeli tidak boleh kosong.');
      expect(composable.sales.value.length).toBe(initialCount);

      // Incomplete server response (missing status) must fail
      createSpy.mockResolvedValueOnce({
        data: { id: 5001 }
      });
      const incompleteRes = await composable.createSale({ customerName: 'Tanpa Status' }, false);
      expect(incompleteRes.success).toBe(false);
      expect(composable.sales.value.length).toBe(initialCount);

      // Draft path uses API id and Draft status
      createSpy.mockImplementationOnce(async () => {
        const draftRow = { id: 5002, status: 'Draft', customerName: 'Pembeli Draft' };
        statefulList.unshift(draftRow);
        return { data: draftRow };
      });
      const draftRes = await composable.createSale({ customerName: 'Pembeli Draft' }, true);
      expect(createSpy).toHaveBeenLastCalledWith(
        expect.objectContaining({ customerName: 'Pembeli Draft', isDraft: true })
      );
      expect(draftRes.success).toBe(true);
      expect(draftRes.data.id).toBe(5002);
      expect(draftRes.data.status).toBe('Draft');
      expect(composable.sales.value[0].id).toBe(5002);
      expect(composable.sales.value[0].status).toBe('Draft');

      // Completed path uses API id and Lunas status
      createSpy.mockImplementationOnce(async () => {
        const doneRow = { id: 5003, status: 'Lunas', customerName: 'Pembeli Lunas' };
        statefulList.unshift(doneRow);
        return { data: doneRow };
      });
      const completedRes = await composable.createSale({ customerName: 'Pembeli Lunas' }, false);
      expect(createSpy).toHaveBeenLastCalledWith(
        expect.objectContaining({ customerName: 'Pembeli Lunas', isDraft: false })
      );
      expect(completedRes.success).toBe(true);
      expect(completedRes.data.id).toBe(5003);
      expect(completedRes.data.status).toBe('Lunas');
      expect(composable.sales.value[0].id).toBe(5003);
      expect(composable.sales.value[0].status).toBe('Lunas');
    });

    it('deleteSale returns API 403 rejection without calling cancelPosSale and keeps row intact', async () => {
      const composable = usePosSales();
      vi.spyOn(posSalesService, 'list').mockResolvedValueOnce({
        data: [cloneFixture(initialPosSales[0])],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      await composable.fetchSales();

      const target = composable.sales.value[0];
      const countBefore = composable.sales.value.length;

      const cancelSpy = vi.spyOn(posSalesService, 'cancelPosSale');
      vi.spyOn(posSalesService, 'remove').mockRejectedValueOnce({
        response: {
          status: 403,
          data: {
            message: 'Transaksi yang sudah selesai atau dibatalkan tidak dapat dihapus. Gunakan aksi pembatalan transaksi.'
          }
        }
      });

      const res = await composable.deleteSale(target.id);
      expect(res.success).toBe(false);
      expect(res.status).toBe(403);
      expect(res.message).toContain('Gunakan aksi pembatalan transaksi');
      expect(cancelSpy).not.toHaveBeenCalled();
      expect(composable.sales.value.length).toBe(countBefore);
      expect(composable.sales.value[0].id).toBe(target.id);
    });

    it('PosSaleView keeps modal & inputs on create failure, guards double-submit, and navigates only after valid create response', async () => {
      vi.spyOn(posSalesService, 'list').mockResolvedValue({
        data: [
          {
            id: 101,
            date: '2026-10-01',
            formattedDate: '01-10-2026',
            pembeli: 'Pasien Awal',
            status: 'Draft'
          }
        ],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      vi.spyOn(posSalesService, 'getCustomers').mockResolvedValue({
        data: [{ id: 1, name: 'Pasien Umum', code: 'UMUM' }]
      });
      vi.spyOn(posSalesService, 'getSummary').mockResolvedValue({ data: {} });

      let rejectCreate;
      const createSpy = vi.spyOn(posSalesService, 'create').mockImplementationOnce(
        () => new Promise((_, reject) => {
          rejectCreate = reject;
        })
      );

      const wrapper = mount(PosSaleView, {
        global: {
          stubs: {
            Teleport: true
          }
        }
      });
      await flushPromises();

      await wrapper.findAll('button').find((b) => b.text().includes('Tambah Penjualan Bebas')).trigger('click');
      await flushPromises();

      const modal = wrapper.findComponent(PosSaleFormModal);
      expect(modal.props('isOpen')).toBe(true);

      await wrapper.find('#input-pos-sale-date').setValue('2026-11-10');
      await wrapper.find('#input-pos-sale-customer').setValue('Budi Penguji');

      // Rapid double submit -> only 1 API call while in flight
      await wrapper.find('form').trigger('submit.prevent');
      await wrapper.find('form').trigger('submit.prevent');
      expect(createSpy).toHaveBeenCalledTimes(1);

      // Reject with 422
      rejectCreate({
        response: {
          status: 422,
          data: {
            message: 'Pembeli wajib terdaftar.',
            errors: { customer_name: ['Pembeli tidak ditemukan.'] }
          }
        }
      });
      await flushPromises();

      // Modal remains open with preserved inputs and error displayed
      const formModal = wrapper.findComponent(PosSaleFormModal);
      expect(formModal.props('isOpen')).toBe(true);
      expect(wrapper.find('#input-pos-sale-date').element.value).toBe('2026-11-10');
      expect(wrapper.find('#input-pos-sale-customer').element.value).toBe('Budi Penguji');
      expect(formModal.findAll('[role="alert"]').some((el) => el.text().includes('Pembeli wajib terdaftar.'))).toBe(true);
      expect(wrapper.find('#input-pos-sale-customer-message').text()).toContain('Pembeli tidak ditemukan.');
      expect(wrapper.find('#input-pos-sale-customer').attributes('aria-describedby')).toContain('input-pos-sale-customer-message');
      expect(mockPush).not.toHaveBeenCalled();

      // Retry and succeed with server id + status
      createSpy.mockResolvedValueOnce({
        data: {
          id: 707,
          date: '2026-11-10',
          formattedDate: '10-11-2026',
          pembeli: 'Budi Penguji',
          status: 'Lunas'
        }
      });

      await wrapper.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(wrapper.findComponent(PosSaleFormModal).props('isOpen')).toBe(false);
      expect(mockPush).toHaveBeenCalledWith({ name: 'logistics.pos.detail', params: { id: 707 } });
    });

    it('PosSaleView separates delete 403 rejection from standalone void action and surfaces refresh failure separately', async () => {
      const getSalesSpy = vi.spyOn(posSalesService, 'list').mockResolvedValue({
        data: [
          {
            id: 201,
            transactionNumber: 'TR-OTC-201',
            date: '2026-11-05',
            formattedDate: '05-11-2026',
            pembeli: 'Pasien Lunas',
            customerName: 'Pasien Lunas',
            totalAmount: 50000,
            status: 'Lunas'
          }
        ],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      vi.spyOn(posSalesService, 'getCustomers').mockResolvedValue({ data: [] });
      vi.spyOn(posSalesService, 'getSummary').mockResolvedValue({ data: {} });

      const deleteSpy = vi.spyOn(posSalesService, 'remove').mockRejectedValueOnce({
        response: {
          status: 403,
          data: { message: 'Transaksi selesai tidak dapat dihapus. Gunakan tombol batal.' }
        }
      });
      const cancelSpy = vi.spyOn(posSalesService, 'cancelPosSale').mockResolvedValueOnce({
        data: { id: 201, status: 'Dibatalkan', pembeli: 'Pasien Lunas' }
      });

      const wrapper = mount(PosSaleView, {
        global: {
          stubs: {
            Teleport: true
          }
        }
      });
      await flushPromises();

      // Try Delete -> 403 -> cancelPosSale NOT called, dialog stays open with API message, row preserved
      await wrapper.find('button[aria-label^="Hapus Penjualan Bebas"]').trigger('click');
      await flushPromises();
      const deleteDialog = wrapper.findComponent(PosSaleDeleteDialog);
      expect(deleteDialog.props('isOpen')).toBe(true);

      await deleteDialog.findAll('button').find((b) => b.text().includes('Ya, Hapus Data')).trigger('click');
      await flushPromises();

      expect(deleteSpy).toHaveBeenCalledWith(201);
      expect(cancelSpy).not.toHaveBeenCalled();
      expect(deleteDialog.props('isOpen')).toBe(true);
      expect(deleteDialog.find('[role="alert"]').text()).toContain('Gunakan tombol batal');
      expect(wrapper.findComponent(PosSaleTable).props('items')).toHaveLength(1);

      // Close delete dialog
      await deleteDialog.findAll('button').find((b) => b.text().trim() === 'Batal').trigger('click');
      await flushPromises();

      // Trigger standalone Void action & simulate refresh failure after void succeeds
      getSalesSpy.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Gagal menyegarkan daftar penjualan.' } }
      });

      await wrapper.find('button[aria-label^="Batalkan Transaksi"]').trigger('click');
      await flushPromises();
      const voidDialog = wrapper.findComponent(PosSaleVoidDialog);
      expect(voidDialog.props('isOpen')).toBe(true);

      await wrapper.find('#void-reason').setValue('Retur atas permintaan pasien');
      await voidDialog.findAll('button').find((b) => b.text().includes('Ya, Batalkan Transaksi')).trigger('click');
      await flushPromises();

      expect(cancelSpy).toHaveBeenCalledWith(201, 'Retur atas permintaan pasien');
      expect(voidDialog.props('isOpen')).toBe(false);
      expect(wrapper.findComponent(PosSaleTable).props('items')[0].status).toBe('Dibatalkan');

      // Separate refresh failure banner appears without rolling back void status
      const refreshBanner = wrapper.findAll('[role="alert"]').find((el) => el.text().includes('Jangan ulangi transaksi yang sama'));
      expect(refreshBanner).toBeDefined();
      expect(refreshBanner.text()).toContain('Gagal menyegarkan daftar penjualan.');
      expect(refreshBanner.text()).toContain('Jangan ulangi transaksi yang sama');

      // Clicking retry refresh clears the banner cleanly
      getSalesSpy.mockResolvedValueOnce({
        data: [{ id: 201, formattedDate: '05-11-2026', pembeli: 'Pasien Lunas', status: 'Dibatalkan' }],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      await refreshBanner.findAll('button').find((b) => b.text().includes('Muat Ulang Daftar')).trigger('click');
      await flushPromises();
      expect(wrapper.text()).not.toContain('Jangan ulangi transaksi yang sama');
    });

    it('PosSaleDetailView preserves inputs on item mutation fail, guards double-submit, refreshes from server, and separates refresh failures', async () => {
      const serverSaleInitial = {
        id: 1,
        date: '2026-10-31',
        formattedDate: '31-10-2026',
        pembeli: 'Person Detail Test',
        status: 'Draft',
        totalAmount: 15000,
        items: [
          {
            id: 11,
            medicineName: 'Paracetamol 500 mg',
            warehouseName: 'Gudang Utama',
            quantity: 1,
            unit: 'Strip',
            unitPrice: 15000,
            subtotal: 15000
          }
        ]
      };

      const getSaleSpy = vi.spyOn(posSalesService, 'getPosSale').mockResolvedValueOnce({
        data: serverSaleInitial
      });
      vi.spyOn(posSalesService, 'getFormOptions').mockResolvedValue({
        data: { warehouses: [{ id: 1, name: 'Gudang Utama' }] }
      });
      vi.spyOn(posSalesService, 'getAvailableStocks').mockResolvedValue({ data: [] });

      const wrapper = mount(PosSaleDetailView, {
        global: {
          stubs: {
            Teleport: true,
            RouterLink: { template: '<a><slot /></a>' }
          }
        }
      });
      await flushPromises();

      expect(wrapper.text()).toContain('Person Detail Test');
      expect(wrapper.text()).toContain('Draft');

      // Select medicine cleanly and fill quantity + notes
      wrapper.vm.handleStockSelected({
        stock_id: 90,
        item_id: 300,
        item_name: 'Amoxicillin 500 mg',
        unit_name: 'Kaplet',
        available_stock: 20,
        selling_price: 5000
      });
      wrapper.vm.formDetail.quantity = 3;
      wrapper.vm.formDetail.notes = 'Catatan tetap';
      await wrapper.vm.$nextTick();

      // 1) addItem fails -> keep inputs, selectedMedicine, and status intact
      vi.spyOn(posSalesService, 'addItem').mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Stok tidak mencukupi.',
            errors: { quantity: ['Jumlah melebihi stok batch aktif.'] }
          }
        }
      });

      await wrapper.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(wrapper.vm.formDetail.quantity).toBe(3);
      expect(wrapper.vm.formDetail.notes).toBe('Catatan tetap');
      expect(wrapper.vm.selectedMedicine.item_id).toBe(300);
      expect(wrapper.vm.sale.status).toBe('Draft');
      expect(wrapper.findAll('[role="alert"]').some((el) => el.text().includes('Stok tidak mencukupi.'))).toBe(true);
      expect(wrapper.find('#detail-input-qty-message').text()).toContain('Jumlah melebihi stok batch aktif.');
      expect(wrapper.find('#detail-input-qty').attributes('aria-describedby')).toContain('detail-input-qty-message');

      // 2) addItem succeeds with double-submit guard, then post-mutation getPosSale fails -> show separate refresh banner
      let resolveAdd;
      const addSpy = vi.spyOn(posSalesService, 'addItem');
      addSpy.mockClear();
      addSpy.mockImplementationOnce(
        () => new Promise((resolve) => {
          resolveAdd = resolve;
        })
      );
      getSaleSpy.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Koneksi refresh detail terputus.' } }
      });

      await wrapper.find('form').trigger('submit.prevent');
      await wrapper.find('form').trigger('submit.prevent');
      expect(addSpy).toHaveBeenCalledTimes(1);

      resolveAdd({ data: { id: 12 } });
      await flushPromises();

      const detailRefreshBanner = wrapper.findAll('[role="alert"]').find((el) => el.text().includes('Jangan ulangi transaksi yang sama'));
      expect(detailRefreshBanner).toBeDefined();
      expect(detailRefreshBanner.text()).toContain('Koneksi refresh detail terputus.');
      expect(detailRefreshBanner.text()).toContain('Jangan ulangi transaksi yang sama');

      // Clicking retry refresh pulls latest server items and totalAmount
      getSaleSpy.mockResolvedValueOnce({
        data: {
          id: 1,
          date: '2026-10-31',
          formattedDate: '31-10-2026',
          pembeli: 'Person Detail Test',
          status: 'Draft',
          totalAmount: 30000,
          items: [
            ...serverSaleInitial.items,
            {
              id: 12,
              medicineName: 'Amoxicillin 500 mg',
              warehouseName: 'Gudang Utama',
              quantity: 3,
              unit: 'Kaplet',
              unitPrice: 5000,
              subtotal: 15000
            }
          ]
        }
      });
      await detailRefreshBanner.findAll('button').find((b) => b.text().includes('Muat Ulang Detail')).trigger('click');
      await flushPromises();

      expect(wrapper.text()).not.toContain('Jangan ulangi transaksi yang sama');
      expect(wrapper.vm.sale.items).toHaveLength(2);
      expect(wrapper.vm.calculatedTotal).toBe(30000);

      // 3) updateItem failure keeps modal open & editQuantity intact; deleteItem failure keeps dialog open & error visible
      vi.spyOn(posSalesService, 'updateItem').mockRejectedValueOnce({
        response: { status: 422, data: { message: 'Gagal memperbarui jumlah di server.' } }
      });

      await wrapper.find('button[aria-label^="Edit Jumlah"]').trigger('click');
      await flushPromises();
      await wrapper.find('#edit-item-quantity').setValue(9);
      const editSaveBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Perubahan'));
      await editSaveBtn.trigger('click');
      await flushPromises();

      expect(wrapper.vm.isEditItemModalOpen).toBe(true);
      expect(wrapper.vm.editQuantity).toBe(9);
      expect(wrapper.find('#edit-item-quantity-message').text()).toContain('Gagal memperbarui jumlah di server.');
      expect(wrapper.find('#edit-item-quantity').attributes('aria-describedby')).toContain('edit-item-quantity-message');

      await wrapper.findAll('button').find((b) => b.text().trim() === 'Batal').trigger('click');
      await flushPromises();

      vi.spyOn(posSalesService, 'deleteItem').mockRejectedValueOnce({
        response: { status: 403, data: { message: 'Item transaksi dibatalkan tidak bisa dihapus.' } }
      });

      await wrapper.find('button[aria-label^="Hapus Sediaan"]').trigger('click');
      await flushPromises();
      const delConfirmBtn = wrapper.findAll('button').find((b) => b.text().includes('Ya, Hapus'));
      await delConfirmBtn.trigger('click');
      await flushPromises();

      expect(wrapper.vm.isDeleteItemDialogOpen).toBe(true);
      expect(wrapper.findAll('[role="alert"]').some((el) => el.text().includes('Item transaksi dibatalkan tidak bisa dihapus.'))).toBe(true);
    });

    it('PosSaleView keeps edit modal on update failure and shows separate refresh banner if list refresh fails after update', async () => {
      const getSalesSpy = vi.spyOn(posSalesService, 'list').mockResolvedValue({
        data: [
          {
            id: 301,
            date: '2026-11-08',
            formattedDate: '08-11-2026',
            pembeli: 'Pasien Lama',
            status: 'Draft'
          }
        ],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      vi.spyOn(posSalesService, 'getCustomers').mockResolvedValue({ data: [] });
      vi.spyOn(posSalesService, 'getSummary').mockResolvedValue({ data: {} });

      const updateSpy = vi.spyOn(posSalesService, 'update').mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Pembaharuan ditolak.',
            errors: { pembeli: ['Nama pembeli minimal 3 karakter.'] }
          }
        }
      });

      const wrapper = mount(PosSaleView, {
        global: {
          stubs: { Teleport: true }
        }
      });
      await flushPromises();

      await wrapper.find('button[aria-label^="Edit Penjualan Bebas"]').trigger('click');
      await flushPromises();

      await wrapper.find('#input-pos-sale-customer').setValue('AB');
      await wrapper.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(updateSpy).toHaveBeenCalledTimes(1);
      const editModal = wrapper.findComponent(PosSaleFormModal);
      expect(editModal.props('isOpen')).toBe(true);
      expect(wrapper.find('#input-pos-sale-customer').element.value).toBe('AB');
      expect(editModal.findAll('[role="alert"]').some((el) => el.text().includes('Pembaharuan ditolak.'))).toBe(true);
      expect(wrapper.find('#input-pos-sale-customer-message').text()).toContain('Nama pembeli minimal 3 karakter.');

      // Now update succeeds, but fetchSales fails
      updateSpy.mockResolvedValueOnce({
        data: { id: 301, date: '2026-11-08', formattedDate: '08-11-2026', pembeli: 'Pasien Baru', status: 'Draft' }
      });
      getSalesSpy.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Daftar gagal disegarkan setelah update.' } }
      });

      await wrapper.find('#input-pos-sale-customer').setValue('Pasien Baru');
      await wrapper.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(wrapper.findComponent(PosSaleFormModal).props('isOpen')).toBe(false);
      expect(wrapper.findComponent(PosSaleTable).props('items')[0].pembeli).toBe('Pasien Baru');
      const postUpdateBanner = wrapper.findAll('[role="alert"]').find((el) => el.text().includes('Jangan ulangi transaksi yang sama'));
      expect(postUpdateBanner).toBeDefined();
      expect(postUpdateBanner.text()).toContain('Daftar gagal disegarkan setelah update.');
      expect(postUpdateBanner.text()).toContain('Jangan ulangi transaksi yang sama');
    });

    it('menemukan combobox “Nama Sediaan” pada PosSaleDetailView melalui label & role lalu memilih opsi aktif via Enter', async () => {
      vi.useFakeTimers();
      try {
        vi.spyOn(posSalesService, 'getFormOptions').mockResolvedValueOnce({
          data: { warehouses: cloneFixture(mockPosWarehouses) }
        });
        vi.spyOn(posSalesService, 'getPosSale').mockResolvedValueOnce({
          data: { id: 1, date: '2026-11-30', pembeli: 'Person Test', status: 'Draft', items: [] }
        });
        vi.spyOn(posSalesService, 'getAvailableStocks').mockResolvedValue({
          data: [
            {
              stock_id: 201,
              item_id: 1,
              item_name: 'Paracetamol 500 mg Tablet',
              item_code: 'MED-001',
              batch_number: 'P-01',
              expiry_date: '2028-01-01',
              available_stock: 40,
              selling_price: 5000,
              unit_name: 'Strip'
            },
            {
              stock_id: 202,
              item_id: 2,
              item_name: 'Paracetamol Sirup 120 mg',
              item_code: 'MED-002',
              batch_number: 'P-02',
              expiry_date: '2028-05-01',
              available_stock: 25,
              selling_price: 15000,
              unit_name: 'Botol'
            }
          ]
        });

        const wrapper = mount(PosSaleDetailView, {
          global: {
            stubs: {
              teleport: true,
              RouterLink: { template: '<a><slot /></a>' }
            }
          }
        });
        await flushPromises();

        const medicineLabel = wrapper
          .findAll('label')
          .find((node) => node.text().replace('*', '').trim() === 'Nama Sediaan');
        expect(medicineLabel).toBeDefined();

        const combobox = wrapper.get(`[role="combobox"][aria-labelledby="${medicineLabel.attributes('id')}"]`);
        expect(combobox.attributes('aria-expanded')).toBe('false');
        const controlsId = combobox.attributes('aria-controls');
        expect(controlsId).toBeTruthy();

        await combobox.setValue('par');
        await combobox.trigger('input');
        vi.advanceTimersByTime(350);
        await flushPromises();

        expect(combobox.attributes('aria-expanded')).toBe('true');
        const listbox = wrapper.get(`#${controlsId}[role="listbox"]`);
        const options = listbox.findAll('[role="option"]');
        expect(options).toHaveLength(2);
        expect(combobox.attributes('aria-activedescendant')).toBe(options[0].attributes('id'));

        await combobox.trigger('keydown', { key: 'ArrowDown' });
        expect(combobox.attributes('aria-activedescendant')).toBe(options[1].attributes('id'));

        await combobox.trigger('keydown', { key: 'Enter' });
        await flushPromises();

        expect(combobox.attributes('aria-expanded')).toBe('false');
        expect(combobox.element.value).toBe('Paracetamol Sirup 120 mg');
      } finally {
        vi.useRealTimers();
      }
    });
  });
});
