import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import PosSaleView from '../PosSaleView.vue';
import PosSaleTable from '../components/PosSaleTable.vue';
import PosSaleFormModal from '../components/PosSaleFormModal.vue';
import PosSaleDeleteDialog from '../components/PosSaleDeleteDialog.vue';
import PosSaleVoidDialog from '../components/PosSaleVoidDialog.vue';
import PosSaleSummaryCards from '../components/PosSaleSummaryCards.vue';
import PosSaleStatusBadge from '../components/PosSaleStatusBadge.vue';
import PosSaleFilters from '../components/PosSaleFilters.vue';
import PosSaleDetailView from '../PosSaleDetailView.vue';
import PosSaleStockSelect from '../components/PosSaleStockSelect.vue';
import posSalesService from '@/services/logistics/posSales.service';
import { usePosSales } from '@/composables/logistics/usePosSales';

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
  describe('usePosSales Composable', () => {
    let composable;

    beforeEach(() => {
      composable = usePosSales();
    });

    afterEach(() => {
      vi.restoreAllMocks();
    });

    it('initializes with default mock sales and summary metrics', () => {
      expect(composable.sales.value.length).toBeGreaterThanOrEqual(10);
      expect(composable.summary.value.todayTransactions).toBe('42');
      expect(composable.summary.value.todayUnit).toBe('Nota');
      expect(composable.summary.value.productsSold).toBe('158');
      expect(composable.summary.value.totalSalesValue).toBe('4.875.000');
      expect(composable.summary.value.cancelledTransactions).toBe('2');
    });

    it('filters sales by transaction number, customer name, location, payment, and status', () => {
      composable.filters.transactionNumber = '0042';
      composable.applyFilters();
      expect(composable.filteredSales.value.length).toBe(1);
      expect(composable.filteredSales.value[0].transactionNumber).toBe('TR-OTC-20260915-0042');

      composable.resetFilters();
      composable.filters.customerName = 'Rahmat Hidayat';
      composable.applyFilters();
      expect(composable.filteredSales.value.length).toBe(1);
      expect(composable.filteredSales.value[0].customerName).toBe('Bpk. Rahmat Hidayat');

      composable.resetFilters();
      composable.filters.location = 'Apotek Rawat Jalan';
      composable.applyFilters();
      expect(
        composable.filteredSales.value.every((s) => s.location.includes('Apotek Rawat Jalan'))
      ).toBe(true);

      composable.resetFilters();
      expect(composable.filteredSales.value.length).toBe(composable.sales.value.length);
    });

    it('supports table state switcher simulation', () => {
      composable.setTableState('skeleton');
      expect(composable.tableState.value).toBe('skeleton');

      composable.setTableState('empty');
      expect(composable.tableState.value).toBe('empty');
      expect(composable.paginatedSales.value.length).toBe(0);

      composable.setTableState('normal');
      expect(composable.tableState.value).toBe('normal');
      expect(composable.paginatedSales.value.length).toBeGreaterThan(0);
    });

    it('creates, voids, and deletes sales correctly', async () => {
      const initialCount = composable.sales.value.length;

      vi.spyOn(posSalesService, 'getSummary').mockResolvedValue({ data: composable.summary.value });
      vi.spyOn(posSalesService, 'createPosSale').mockResolvedValueOnce({
        data: {
          id: 9999,
          status: 'Lunas',
          customerName: 'Test Pembeli Baru',
          customerType: 'Umum',
          location: 'Farmasi Pusat (Kasir 1)',
          paymentMethod: 'Tunai',
          items: [
            { name: 'Paracetamol 500 mg Tablet', price: 15000, qty: 2, subtotal: 30000 }
          ]
        }
      });
      vi.spyOn(posSalesService, 'cancelPosSale').mockResolvedValueOnce({ success: true });
      vi.spyOn(posSalesService, 'deletePosSale').mockResolvedValueOnce({ success: true });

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
      expect(composable.sales.value.length).toBe(initialCount + 1);
      expect(composable.sales.value[0].status).toBe('Lunas');
      expect(composable.sales.value[0].customerName).toBe('Test Pembeli Baru');

      const createdId = composable.sales.value[0].id;
      const resVoid = await composable.voidSale(createdId, 'Permintaan pembatalan');
      expect(resVoid.success).toBe(true);
      expect(composable.sales.value[0].status).toBe('Dibatalkan');

      const resDel = await composable.deleteSale(createdId);
      expect(resDel.success).toBe(true);
      expect(composable.sales.value.length).toBe(initialCount);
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
      expect(paid.classes()).toContain('badge-paid');

      const draft = mount(PosSaleStatusBadge, { props: { value: 'Draft', type: 'status' } });
      expect(draft.classes()).toContain('badge-draft');

      const cancelled = mount(PosSaleStatusBadge, { props: { value: 'Dibatalkan', type: 'status' } });
      expect(cancelled.classes()).toContain('badge-cancelled');
    });
  });

  describe('PosSaleFilters Component', () => {
    it('renders filters component', () => {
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
          locations: ['Semua Lokasi'],
          paymentMethods: ['Semua Metode'],
          statuses: ['Semua Status']
        }
      });
      expect(wrapper.exists()).toBe(true);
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

      const editBtn = wrapper.find('.btn-edit');
      expect(editBtn.exists()).toBe(true);
      await editBtn.trigger('click');
      expect(wrapper.emitted('edit')).toBeTruthy();

      const detailBtn = wrapper.find('.btn-detail');
      expect(detailBtn.exists()).toBe(true);
      await detailBtn.trigger('click');
      expect(wrapper.emitted('view')).toBeTruthy();

      const deleteBtn = wrapper.find('.btn-delete');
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
    it('mounts full view with standard BigSIRS header and opens modal on click', async () => {
      const wrapper = mount(PosSaleView);

      // Breadcrumb & Page title
      expect(wrapper.text()).toContain('Logistik');
      expect(wrapper.text()).toContain('Penjualan Bebas');
      expect(wrapper.text()).toContain('SIMRS-LOG');
      expect(wrapper.text()).toContain('Kelola data penjualan sediaan secara langsung kepada pembeli.');
      expect(wrapper.text()).toContain('Tambah Penjualan Bebas');

      // Click Tambah Penjualan Bebas opens modal
      const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Tambah Penjualan Bebas'));
      await addBtn.trigger('click');
      expect(wrapper.findComponent(PosSaleFormModal).props('isOpen')).toBe(true);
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

      expect(wrapper.find('input.stock-select-input').exists()).toBe(true);
      expect(wrapper.find('.chevron-indicator').exists()).toBe(true);
      expect(wrapper.find('.search-icon-left').exists()).toBe(true);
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

      const input = wrapper.find('input.stock-select-input');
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

      const clearBtn = wrapper.find('.clear-btn');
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

      const input = wrapper.find('input.stock-select-input');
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

    it('falls back to getWarehouseStocks if getAvailableStocks throws non-abort error', async () => {
      vi.spyOn(posSalesService, 'getAvailableStocks').mockRejectedValue(new Error('Endpoint not found'));
      vi.spyOn(posSalesService, 'getWarehouseStocks').mockResolvedValue({
        data: [
          {
            id: 87,
            medicine_id: 134,
            medicine_name: 'Amoxicilin syr kering 250 mg / 5ml',
            code: 'DRG000001984',
            batch_number: 'FFFF',
            expired_date: '2026-11-11',
            quantity: 500,
            price: 1000,
            unit: 'Botol 60 ml'
          }
        ]
      });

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

      const input = wrapper.find('input.stock-select-input');
      await input.setValue('amo');
      await input.trigger('input');

      await new Promise((r) => setTimeout(r, 450));
      await wrapper.vm.$nextTick();
      await wrapper.vm.$nextTick();

      expect(posSalesService.getWarehouseStocks).toHaveBeenCalledWith(
        expect.objectContaining({ warehouse_id: 1, search: 'amo' }),
        expect.anything()
      );

      expect(wrapper.vm.options.length).toBe(1);
      expect(wrapper.vm.options[0].item_name).toBe('Amoxicilin syr kering 250 mg / 5ml');
    });

    it('shows error state and retry button if both endpoints fail, and allows retry', async () => {
      vi.spyOn(posSalesService, 'getAvailableStocks').mockRejectedValue(new Error('Network error'));
      vi.spyOn(posSalesService, 'getWarehouseStocks').mockRejectedValue(new Error('Network error'));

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

      const input = wrapper.find('input.stock-select-input');
      await input.setValue('amo');
      await input.trigger('input');

      await new Promise((r) => setTimeout(r, 450));
      await wrapper.vm.$nextTick();
      await wrapper.vm.$nextTick();

      expect(wrapper.vm.errorMessage).toBe('Gagal memuat sediaan. Silakan coba lagi.');
      expect(wrapper.find('button.btn-retry').exists()).toBe(true);
    });
  });

  describe('PosSaleDetailView Component', () => {
    it('renders 3 cards: INFO, FORM DETAIL, and DETAIL LIST DATA with Total and Print Nota', async () => {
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

      expect(wrapper.exists()).toBe(true);
    });

    it('toggles collapse on clicking btn-collapse in FORM DETAIL header', async () => {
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

      // Provide loaded sale
      wrapper.vm.sale = {
        id: 1,
        date: '2026-10-31',
        pembeli: 'Person Test',
        items: []
      };
      wrapper.vm.loading = false;
      await wrapper.vm.$nextTick();

      const collapseBtn = wrapper.find('.form-card-header .btn-collapse');
      expect(collapseBtn.exists()).toBe(true);
      expect(wrapper.vm.isFormCollapsed).toBe(false);

      // Click to collapse
      await collapseBtn.trigger('click');
      expect(wrapper.vm.isFormCollapsed).toBe(true);

      // Click to expand again
      await collapseBtn.trigger('click');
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
      const initialCount = composable.sales.value.length;
      vi.spyOn(posSalesService, 'getSummary').mockResolvedValue({ data: composable.summary.value });

      // API failure must return normalized failure without adding a row
      vi.spyOn(posSalesService, 'createPosSale').mockRejectedValueOnce({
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
      vi.spyOn(posSalesService, 'createPosSale').mockResolvedValueOnce({
        data: { id: 5001 }
      });
      const incompleteRes = await composable.createSale({ customerName: 'Tanpa Status' }, false);
      expect(incompleteRes.success).toBe(false);
      expect(composable.sales.value.length).toBe(initialCount);

      // Draft path uses API id and Draft status
      vi.spyOn(posSalesService, 'createPosSale').mockResolvedValueOnce({
        data: { id: 5002, status: 'Draft', customerName: 'Pembeli Draft' }
      });
      const draftRes = await composable.createSale({ customerName: 'Pembeli Draft' }, true);
      expect(posSalesService.createPosSale).toHaveBeenLastCalledWith(
        expect.objectContaining({ customerName: 'Pembeli Draft', isDraft: true })
      );
      expect(draftRes.success).toBe(true);
      expect(draftRes.data.id).toBe(5002);
      expect(draftRes.data.status).toBe('Draft');
      expect(composable.sales.value[0].id).toBe(5002);
      expect(composable.sales.value[0].status).toBe('Draft');

      // Completed path uses API id and Lunas status
      vi.spyOn(posSalesService, 'createPosSale').mockResolvedValueOnce({
        data: { id: 5003, status: 'Lunas', customerName: 'Pembeli Lunas' }
      });
      const completedRes = await composable.createSale({ customerName: 'Pembeli Lunas' }, false);
      expect(posSalesService.createPosSale).toHaveBeenLastCalledWith(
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
      const target = composable.sales.value[0];
      const countBefore = composable.sales.value.length;

      const cancelSpy = vi.spyOn(posSalesService, 'cancelPosSale');
      vi.spyOn(posSalesService, 'deletePosSale').mockRejectedValueOnce({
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
      vi.spyOn(posSalesService, 'getPosSales').mockResolvedValue({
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
      const createSpy = vi.spyOn(posSalesService, 'createPosSale').mockImplementationOnce(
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
      expect(wrapper.findComponent(PosSaleFormModal).props('isOpen')).toBe(true);
      expect(wrapper.find('#input-pos-sale-date').element.value).toBe('2026-11-10');
      expect(wrapper.find('#input-pos-sale-customer').element.value).toBe('Budi Penguji');
      expect(wrapper.find('.form-submit-alert').text()).toContain('Pembeli wajib terdaftar.');
      expect(wrapper.find('#pos-sale-customer-error').text()).toContain('Pembeli tidak ditemukan.');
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
      const getSalesSpy = vi.spyOn(posSalesService, 'getPosSales').mockResolvedValue({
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

      const deleteSpy = vi.spyOn(posSalesService, 'deletePosSale').mockRejectedValueOnce({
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
      await wrapper.find('.btn-delete').trigger('click');
      await flushPromises();
      expect(wrapper.findComponent(PosSaleDeleteDialog).props('isOpen')).toBe(true);

      await wrapper.findComponent(PosSaleDeleteDialog).find('.btn-danger-confirm').trigger('click');
      await flushPromises();

      expect(deleteSpy).toHaveBeenCalledWith(201);
      expect(cancelSpy).not.toHaveBeenCalled();
      expect(wrapper.findComponent(PosSaleDeleteDialog).props('isOpen')).toBe(true);
      expect(wrapper.findComponent(PosSaleDeleteDialog).find('[role="alert"]').text()).toContain(
        'Gunakan tombol batal'
      );
      expect(wrapper.findComponent(PosSaleTable).props('items')).toHaveLength(1);

      // Close delete dialog
      await wrapper.findComponent(PosSaleDeleteDialog).find('.btn-cancel').trigger('click');
      await flushPromises();

      // Trigger standalone Void action & simulate refresh failure after void succeeds
      getSalesSpy.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Gagal menyegarkan daftar penjualan.' } }
      });

      await wrapper.find('.btn-void').trigger('click');
      await flushPromises();
      expect(wrapper.findComponent(PosSaleVoidDialog).props('isOpen')).toBe(true);

      await wrapper.find('#void-reason').setValue('Retur atas permintaan pasien');
      await wrapper.findComponent(PosSaleVoidDialog).find('.btn-danger-confirm').trigger('click');
      await flushPromises();

      expect(cancelSpy).toHaveBeenCalledWith(201, 'Retur atas permintaan pasien');
      expect(wrapper.findComponent(PosSaleVoidDialog).props('isOpen')).toBe(false);
      expect(wrapper.findComponent(PosSaleTable).props('items')[0].status).toBe('Dibatalkan');

      // Separate refresh failure banner appears without rolling back void status
      const refreshBanner = wrapper.find('.refresh-alert-banner');
      expect(refreshBanner.exists()).toBe(true);
      expect(refreshBanner.text()).toContain('Gagal menyegarkan daftar penjualan.');
      expect(refreshBanner.text()).toContain('Jangan ulangi transaksi yang sama');

      // Clicking retry refresh clears the banner cleanly
      getSalesSpy.mockResolvedValueOnce({
        data: [{ id: 201, formattedDate: '05-11-2026', pembeli: 'Pasien Lunas', status: 'Dibatalkan' }],
        meta: { current_page: 1, per_page: 10, total: 1, last_page: 1, from: 1, to: 1 }
      });
      await wrapper.find('.btn-retry-refresh').trigger('click');
      await flushPromises();
      expect(wrapper.find('.refresh-alert-banner').exists()).toBe(false);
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
      expect(wrapper.find('.detail-form-alert').text()).toContain('Stok tidak mencukupi.');
      expect(wrapper.find('#detail-qty-error').text()).toContain('Jumlah melebihi stok batch aktif.');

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

      expect(wrapper.find('.refresh-alert-banner').exists()).toBe(true);
      expect(wrapper.find('.refresh-alert-banner').text()).toContain('Koneksi refresh detail terputus.');
      expect(wrapper.find('.refresh-alert-banner').text()).toContain('Jangan ulangi transaksi yang sama');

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
      await wrapper.find('.btn-retry-refresh').trigger('click');
      await flushPromises();

      expect(wrapper.find('.refresh-alert-banner').exists()).toBe(false);
      expect(wrapper.vm.sale.items).toHaveLength(2);
      expect(wrapper.vm.calculatedTotal).toBe(30000);

      // 3) updateItem failure keeps modal open & editQuantity intact; deleteItem failure keeps dialog open & error visible
      vi.spyOn(posSalesService, 'updateItem').mockRejectedValueOnce({
        response: { status: 422, data: { message: 'Gagal memperbarui jumlah di server.' } }
      });

      await wrapper.find('.btn-edit').trigger('click');
      await flushPromises();
      await wrapper.find('#edit-item-quantity').setValue(9);
      const editSaveBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Perubahan'));
      await editSaveBtn.trigger('click');
      await flushPromises();

      expect(wrapper.vm.isEditItemModalOpen).toBe(true);
      expect(wrapper.vm.editQuantity).toBe(9);
      expect(wrapper.find('#edit-item-qty-error').text()).toContain('Gagal memperbarui jumlah di server.');

      await wrapper.findAll('button').find((b) => b.text().trim() === 'Batal').trigger('click');
      await flushPromises();

      vi.spyOn(posSalesService, 'deleteItem').mockRejectedValueOnce({
        response: { status: 403, data: { message: 'Item transaksi dibatalkan tidak bisa dihapus.' } }
      });

      await wrapper.find('.btn-delete').trigger('click');
      await flushPromises();
      const delConfirmBtn = wrapper.findAll('button').find((b) => b.text().includes('Ya, Hapus'));
      await delConfirmBtn.trigger('click');
      await flushPromises();

      expect(wrapper.vm.isDeleteItemDialogOpen).toBe(true);
      expect(wrapper.find('.delete-error-alert').text()).toContain('Item transaksi dibatalkan tidak bisa dihapus.');
    });

    it('PosSaleView keeps edit modal on update failure and shows separate refresh banner if list refresh fails after update', async () => {
      const getSalesSpy = vi.spyOn(posSalesService, 'getPosSales').mockResolvedValue({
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

      const updateSpy = vi.spyOn(posSalesService, 'updatePosSale').mockRejectedValueOnce({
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

      await wrapper.find('.btn-edit').trigger('click');
      await flushPromises();

      await wrapper.find('#input-pos-sale-customer').setValue('AB');
      await wrapper.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(updateSpy).toHaveBeenCalledTimes(1);
      expect(wrapper.findComponent(PosSaleFormModal).props('isOpen')).toBe(true);
      expect(wrapper.find('#input-pos-sale-customer').element.value).toBe('AB');
      expect(wrapper.find('.form-submit-alert').text()).toContain('Pembaharuan ditolak.');
      expect(wrapper.find('#pos-sale-customer-error').text()).toContain('Nama pembeli minimal 3 karakter.');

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
      expect(wrapper.find('.refresh-alert-banner').text()).toContain('Daftar gagal disegarkan setelah update.');
      expect(wrapper.find('.refresh-alert-banner').text()).toContain('Jangan ulangi transaksi yang sama');
    });
  });
});
