import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import StockOpnameView from '../StockOpnameView.vue';
import StockOpnameFilters from '../components/StockOpnameFilters.vue';
import StockOpnameTable from '../components/StockOpnameTable.vue';
import StockOpnameEditModal from '../components/StockOpnameEditModal.vue';
import { useToast } from '@/composables/core/useToast';
import stockOpnamesService from '@/services/logistics/stockOpnames.service';

vi.mock('@/services/logistics/stockOpnames.service', () => ({
  default: {
    list: vi.fn(),
    get: vi.fn(),
    update: vi.fn(),
    getStockOpnames: vi.fn(),
    getStockOpname: vi.fn(),
    updateStockOpname: vi.fn(),
    getWarehousesLookup: vi.fn(),
    exportCsv: vi.fn()
  }
}));

describe('Stock Opname Direct Logistics Tests', () => {
  const mockStocksList = [
    {
      id: 1,
      warehouse_id: 1,
      warehouse: { id: 1, code: 'GDF', name: 'Gudang Utama' },
      medicine_id: 10,
      medicine: { id: 10, code: 'ALP-01', name: 'Alprazolam 0' },
      unit: { id: 1, name: 'Tablet' },
      batch_number: '0987654321',
      expiration_date: '2022-10-20',
      expiration_date_display: '20/10/2022',
      selling_price: 1000,
      formatted_selling_price: 'Rp1.000',
      stock: 500,
      is_expired: true,
      is_expiring_soon: false
    },
    {
      id: 2,
      warehouse_id: 1,
      warehouse: { id: 1, code: 'GDF', name: 'Gudang Utama' },
      medicine_id: 20,
      medicine: { id: 20, code: 'MLX-01', name: 'Meloxicam 7' },
      unit: { id: 1, name: 'Tablet' },
      batch_number: '00011122200',
      expiration_date: '2020-02-20',
      expiration_date_display: '20/02/2020',
      selling_price: 250,
      formatted_selling_price: 'Rp250',
      stock: 55,
      is_expired: true,
      is_expiring_soon: false
    }
  ];

  const mockWarehouses = [
    { id: 1, name: 'Gudang Utama' },
    { id: 2, name: 'Apotek Rajal' }
  ];

  const toast = useToast();
  const toastMessages = () => toast.toasts.value.map((item) => item.message);
  const mountedWrappers = [];
  const mountTracked = (comp, options = {}) => {
    const w = mount(comp, options);
    mountedWrappers.push(w);
    return w;
  };

  afterEach(() => {
    while (mountedWrappers.length > 0) {
      mountedWrappers.pop().unmount();
    }
  });

  beforeEach(() => {
    vi.resetAllMocks();
    toast.clear();
    stockOpnamesService.getWarehousesLookup.mockResolvedValue(mockWarehouses);
    stockOpnamesService.list.mockImplementation(async () => ({
      data: mockStocksList.map((item) => ({
        ...item,
        warehouse: { ...item.warehouse },
        medicine: { ...item.medicine },
        unit: { ...item.unit }
      })),
      meta: {
        current_page: 1,
        per_page: 10,
        last_page: 1,
        total: 2,
        from: 1,
        to: 2
      }
    }));
    stockOpnamesService.getStockOpnames.mockImplementation((params) =>
      stockOpnamesService.list(params)
    );
  });

  it('renders header correctly with breadcrumbs and title without any add or start button', async () => {
    const wrapper = mount(StockOpnameView);
    await flushPromises();

    expect(wrapper.find('h1').text()).toBe('Data Stok Opname');
    expect(wrapper.find('nav[aria-label="Breadcrumb"]').text()).toContain('Logistik');
    expect(wrapper.find('nav[aria-label="Breadcrumb"]').text()).toContain('Stok Opname');
    expect(wrapper.text()).toContain('Kelola dan sesuaikan stok sediaan pada setiap gudang logistik.');

    // Assert NO add or start session button exists
    expect(wrapper.find('.btn-add').exists()).toBe(false);
    expect(wrapper.find('.btn-start-session').exists()).toBe(false);
    expect(wrapper.text()).not.toContain('Mulai Stok Opname');
    expect(wrapper.text()).not.toContain('Tambah Sesi');
  });

  it('fetches real warehouse stocks and warehouses on mount', async () => {
    mount(StockOpnameView);
    await flushPromises();

    expect(stockOpnamesService.getWarehousesLookup).toHaveBeenCalledTimes(1);
    expect(stockOpnamesService.list).toHaveBeenCalledWith({
      page: 1,
      per_page: 10,
      hide_zero_stock: 1
    });
  });

  it('table has exactly the 9 required columns in the exact order', async () => {
    const wrapper = mount(StockOpnameTable, {
      props: {
        items: mockStocksList,
        paginationInfo: {
          current_page: 1,
          per_page: 10,
          last_page: 1,
          total: 2,
          from: 1,
          to: 2
        },
        loading: false,
        hasActiveFilters: false
      }
    });

    const headers = wrapper.findAll('thead th').map((th) => th.text().trim());
    expect(headers).toEqual([
      'No',
      'Gudang',
      'Nama Sediaan',
      'Satuan',
      'No. Batch',
      'Tgl. Kadaluarsa',
      'Harga Jual',
      'Stok',
      'Aksi'
    ]);
  });

  it('table renders data rows and formats correctly', async () => {
    const wrapper = mount(StockOpnameTable, {
      props: {
        items: mockStocksList,
        paginationInfo: {
          current_page: 1,
          per_page: 10,
          total: 2
        },
        loading: false
      }
    });

    const rows = wrapper.findAll('tbody tr');
    expect(rows.length).toBe(2);

    // Row 1
    const headers = wrapper.findAll('thead th');
    expect(headers[6].classes()).toContain('text-right'); // Harga Jual header
    expect(headers[7].classes()).toContain('text-right'); // Stok header

    const cols = rows[0].findAll('td');
    expect(cols[0].text()).toBe('1'); // No
    expect(cols[1].text()).toBe('Gudang Utama'); // Gudang
    expect(cols[2].text()).toContain('Alprazolam 0'); // Nama Sediaan
    expect(cols[3].text()).toBe('Tablet'); // Satuan
    expect(cols[4].text()).toBe('0987654321'); // No. Batch
    expect(cols[5].text()).toBe('20/10/2022'); // Tgl. Kadaluarsa
    expect(cols[6].text()).toBe('Rp1.000'); // Harga Jual
    expect(cols[6].classes()).toContain('text-right');
    expect(cols[7].text()).toBe('500'); // Stok
    expect(cols[7].classes()).toContain('text-right');
    const editBtn = cols[8].find('button');
    expect(editBtn.exists()).toBe(true); // Aksi
    expect(editBtn.attributes('aria-label')).toBe(
      'Edit Stok Opname Alprazolam 0 (Batch 0987654321 - Gudang Utama)'
    );
  });

  it('applies warehouse filter and calls backend endpoint', async () => {
    const wrapper = mount(StockOpnameView);
    await flushPromises();

    const filtersComp = wrapper.findComponent(StockOpnameFilters);
    await filtersComp.find('#filter-warehouse').setValue('1');
    await flushPromises();

    expect(stockOpnamesService.list).toHaveBeenCalledWith(
      expect.objectContaining({
        warehouse_id: 1,
        page: 1
      })
    );
  });

  it('toggles hide zero stock filter', async () => {
    const wrapper = mount(StockOpnameView);
    await flushPromises();

    const filtersComp = wrapper.findComponent(StockOpnameFilters);
    await filtersComp.find('#filter-hide-zero').setValue(false);
    await flushPromises();

    expect(stockOpnamesService.list).toHaveBeenCalledWith(
      expect.objectContaining({
        hide_zero_stock: 0,
        page: 1
      })
    );
  });

  it('filters by search keyword', async () => {
    const wrapper = mount(StockOpnameView);
    await flushPromises();

    const filtersComp = wrapper.findComponent(StockOpnameFilters);
    await filtersComp.find('#filter-search').setValue('Alprazolam');
    await filtersComp.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(stockOpnamesService.list).toHaveBeenCalledWith(
      expect.objectContaining({
        search: 'Alprazolam',
        page: 1
      })
    );
  });

  it('edit modal opens with only the 4 specified fields and readonly warehouse', async () => {
    const wrapper = mount(StockOpnameEditModal, {
      props: {
        isOpen: true,
        item: mockStocksList[0],
        isSubmitting: false,
        apiErrors: {}
      },
      global: {
        stubs: {
          Teleport: true
        }
      }
    });

    expect(wrapper.find('[role="dialog"] h2').text()).toBe('Edit Stok Opname');

    // 1. Gudang
    const whInput = wrapper.find('#edit-warehouse');
    expect(whInput.exists()).toBe(true);
    expect(whInput.attributes('disabled')).toBeDefined();
    expect(whInput.attributes('readonly')).toBeDefined();
    expect(whInput.element.value).toBe('Gudang Utama');

    // 2. Tanggal Kadaluarsa
    const expInput = wrapper.find('#edit-exp-date');
    expect(expInput.exists()).toBe(true);
    expect(expInput.element.value).toBe('2022-10-20');

    // 3. Harga Jual
    const priceInput = wrapper.find('#edit-selling-price');
    expect(priceInput.exists()).toBe(true);
    expect(priceInput.element.value).toBe('1000');

    // 4. Stok Sediaan
    const stockInput = wrapper.find('#edit-stock');
    expect(stockInput.exists()).toBe(true);
    expect(stockInput.element.value).toBe('500');

    // Previous stock helper text
    expect(wrapper.find('.stock-helper').text()).toContain('Stok sebelumnya: 500 Tablet');

    // Exactly 4 form inputs
    const formInputs = wrapper.findAll('form input');
    expect(formInputs.length).toBe(4);
  });

  it('edit modal rejects negative and empty stock or price and wires aria-describedby', async () => {
    const wrapper = mount(StockOpnameEditModal, {
      props: {
        isOpen: true,
        item: mockStocksList[0],
        isSubmitting: false
      },
      global: {
        stubs: {
          Teleport: true
        }
      }
    });

    await wrapper.find('#edit-stock').setValue(-10);
    await wrapper.find('#edit-selling-price').setValue(-500);
    await wrapper.find('form').trigger('submit.prevent');

    const stockInput = wrapper.find('#edit-stock');
    const priceInput = wrapper.find('#edit-selling-price');
    expect(stockInput.attributes('aria-invalid')).toBe('true');
    expect(priceInput.attributes('aria-invalid')).toBe('true');
    expect(wrapper.find('#' + stockInput.attributes('aria-describedby')).text()).toBe(
      'Stok sediaan tidak boleh bernilai negatif.'
    );
    expect(wrapper.find('#' + priceInput.attributes('aria-describedby')).text()).toBe(
      'Harga jual tidak boleh bernilai negatif.'
    );
    expect(wrapper.emitted('submit')).toBeFalsy();

    // Empty values must also be rejected cleanly (not coerced to 0)
    await wrapper.find('#edit-stock').setValue('');
    await wrapper.find('#edit-selling-price').setValue('');
    await wrapper.find('form').trigger('submit.prevent');

    expect(wrapper.find('#' + stockInput.attributes('aria-describedby')).text()).toBe(
      'Stok sediaan wajib diisi berupa angka.'
    );
    expect(wrapper.find('#' + priceInput.attributes('aria-describedby')).text()).toBe(
      'Harga jual wajib diisi berupa angka.'
    );
    expect(wrapper.emitted('submit')).toBeFalsy();
  });

  it('edit modal accepts zero and decimal stock and emits row ID alongside payload', async () => {
    const wrapper = mount(StockOpnameEditModal, {
      props: {
        isOpen: true,
        item: mockStocksList[0],
        isSubmitting: false
      },
      global: {
        stubs: {
          Teleport: true
        }
      }
    });

    await wrapper.find('#edit-stock').setValue(0);
    await wrapper.find('form').trigger('submit.prevent');

    expect(wrapper.emitted('submit')).toBeTruthy();
    expect(wrapper.emitted('submit')[0]).toEqual([
      {
        expiration_date: '2022-10-20',
        selling_price: 1000,
        stock: 0
      },
      1
    ]);

    await wrapper.find('#edit-stock').setValue('12.75');
    await wrapper.find('#edit-exp-date').setValue('');
    await wrapper.find('form').trigger('submit.prevent');

    expect(wrapper.emitted('submit')[1]).toEqual([
      {
        expiration_date: null,
        selling_price: 1000,
        stock: 12.75
      },
      1
    ]);
  });

  it('modal disables submit button while submitting to prevent double submit', async () => {
    const wrapper = mount(StockOpnameEditModal, {
      props: {
        isOpen: true,
        item: mockStocksList[0],
        isSubmitting: true
      },
      global: {
        stubs: {
          Teleport: true
        }
      }
    });

    const submitBtn = wrapper.find('button[type="submit"]');
    expect(submitBtn.attributes('disabled')).toBeDefined();
    expect(submitBtn.text()).toContain('Menyimpan...');
  });

  it('updates stock and shows success toast when saving edit in StockOpnameView', async () => {
    stockOpnamesService.update.mockResolvedValueOnce({
      data: { ...mockStocksList[0], stock: 450 },
      message: 'Stok opname berhasil diperbarui.'
    });

    const wrapper = mount(StockOpnameView);
    await flushPromises();

    // Trigger edit on row 1
    const tableComp = wrapper.findComponent(StockOpnameTable);
    tableComp.vm.$emit('edit', mockStocksList[0]);
    await flushPromises();

    expect(wrapper.findComponent(StockOpnameEditModal).props('isOpen')).toBe(true);

    // Submit edit
    const editModal = wrapper.findComponent(StockOpnameEditModal);
    editModal.vm.$emit('submit', {
      expiration_date: '2027-10-20',
      selling_price: 1000,
      stock: 450
    });
    await flushPromises();

    expect(stockOpnamesService.update).toHaveBeenCalledWith(1, {
      expiration_date: '2027-10-20',
      selling_price: 1000,
      stock: 450
    });

    // Modal closed and success toast shown via useToast()
    expect(wrapper.findComponent(StockOpnameEditModal).props('isOpen')).toBe(false);
    expect(toastMessages()).toContain('Stok opname berhasil diperbarui.');
  });

  it('supports 10, 25, 50, 100 per-page options, pagination navigation, and resets to page 1 on filter or page size changes', async () => {
    stockOpnamesService.list.mockImplementation(async (params = {}) => ({
      data: mockStocksList,
      meta: {
        current_page: params.page || 1,
        per_page: params.per_page || 10,
        last_page: 3,
        total: 25,
        from: ((params.page || 1) - 1) * (params.per_page || 10) + 1,
        to: Math.min((params.page || 1) * (params.per_page || 10), 25)
      }
    }));

    const wrapper = mount(StockOpnameView);
    await flushPromises();

    // Per-page options check
    const perPageOptions = wrapper
      .findAll('#records-per-page option')
      .map((opt) => Number(opt.element.value));
    expect(perPageOptions).toEqual([10, 25, 50, 100]);

    // Move to page 2 via BasePagination
    await wrapper.find('nav[aria-label="Paginasi"] button[aria-label="Halaman berikutnya"]').trigger('click');
    await flushPromises();
    expect(stockOpnamesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ page: 2, per_page: 10 })
    );

    // Changing page size returns to page 1
    await wrapper.find('#records-per-page').setValue('25');
    await flushPromises();
    expect(stockOpnamesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ page: 1, per_page: 25 })
    );

    // Move to page 2 again then change warehouse filter -> resets to page 1
    await wrapper.find('nav[aria-label="Paginasi"] button[aria-label="Halaman berikutnya"]').trigger('click');
    await flushPromises();
    expect(stockOpnamesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ page: 2, per_page: 25 })
    );

    await wrapper.find('#filter-warehouse').setValue('2');
    await flushPromises();
    expect(stockOpnamesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ page: 1, warehouse_id: 2, per_page: 25 })
    );

    // Move to page 2 then change hide_zero_stock filter -> resets to page 1
    await wrapper.find('nav[aria-label="Paginasi"] button[aria-label="Halaman berikutnya"]').trigger('click');
    await flushPromises();
    expect(stockOpnamesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ page: 2, warehouse_id: 2, per_page: 25 })
    );

    await wrapper.find('#filter-hide-zero').setValue(false);
    await flushPromises();
    expect(stockOpnamesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ page: 1, hide_zero_stock: 0, warehouse_id: 2, per_page: 25 })
    );
  });

  it('refresh button only shows success toast after list succeeds and shows BaseListState error when list load fails', async () => {
    stockOpnamesService.list
      .mockResolvedValueOnce({
        data: mockStocksList,
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 2, from: 1, to: 2 }
      })
      .mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Koneksi ke server stok terputus.' } }
      })
      .mockResolvedValueOnce({
        data: mockStocksList,
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 2, from: 1, to: 2 }
      });

    const wrapper = mount(StockOpnameView);
    await flushPromises();

    // Refresh fails -> NO success toast, error state visible via BaseListState
    await wrapper.find('button[aria-label="Segarkan data stok"]').trigger('click');
    await flushPromises();

    expect(toastMessages()).not.toContain('Saldo stok sediaan berhasil disegarkan dari server.');
    expect(toastMessages()).toContain('Koneksi ke server stok terputus.');
    expect(wrapper.text()).toContain('Gagal Memuat Daftar Stok');
    expect(wrapper.text()).toContain('Koneksi ke server stok terputus.');
    expect(wrapper.text()).not.toContain('Belum Ada Data Stok');

    // Retry from error state succeeds -> shows success toast and table rows return
    const retryBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Coba Lagi');
    await retryBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).not.toContain('Gagal Memuat Daftar Stok');
    expect(wrapper.findAll('tbody tr')).toHaveLength(2);
    expect(toastMessages()).toContain('Saldo stok sediaan berhasil disegarkan dari server.');
  });

  it('distinguishes empty list, list load failure, and warehouse lookup failure', async () => {
    // 1. Empty list with working warehouses
    stockOpnamesService.list.mockResolvedValueOnce({
      data: [],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: 0, to: 0 }
    });

    const emptyWrapper = mount(StockOpnameView);
    await flushPromises();
    expect(emptyWrapper.text()).toContain('Belum Ada Data Stok');
    expect(emptyWrapper.text()).not.toContain('Gagal Memuat Daftar Stok');
    expect(emptyWrapper.find('#warehouse-lookup-error').exists()).toBe(false);

    // 2. Warehouse lookup failure while list succeeds
    stockOpnamesService.getWarehousesLookup.mockRejectedValueOnce({
      response: { status: 503, data: { message: 'Lookup gudang sedang gangguan.' } }
    });
    stockOpnamesService.list.mockResolvedValueOnce({
      data: mockStocksList,
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 2, from: 1, to: 2 }
    });

    const whErrWrapper = mount(StockOpnameView);
    await flushPromises();

    expect(whErrWrapper.find('#warehouse-lookup-error').exists()).toBe(true);
    expect(whErrWrapper.find('#warehouse-lookup-error').text()).toContain('Lookup gudang sedang gangguan.');
    expect(whErrWrapper.findAll('tbody tr')).toHaveLength(2);

    // Retrying warehouse lookup clears warehouse error and populates options
    stockOpnamesService.getWarehousesLookup.mockResolvedValueOnce(mockWarehouses);
    const retryWhBtn = whErrWrapper.findAll('button').find((b) => b.text().trim() === 'Muat Ulang Gudang');
    await retryWhBtn.trigger('click');
    await flushPromises();

    expect(whErrWrapper.find('#warehouse-lookup-error').exists()).toBe(false);
    expect(whErrWrapper.findAll('#filter-warehouse option').map((o) => o.text())).toContain('Apotek Rajal');
  });

  it('preserves modal, inputs, and table on PATCH 422, maps field errors via normalizeApiError, and prevents double submit', async () => {
    let rejectPatch;
    stockOpnamesService.update.mockImplementationOnce(
      () => new Promise((_, reject) => {
        rejectPatch = reject;
      })
    );

    const wrapper = mount(StockOpnameView, {
      global: {
        stubs: { Teleport: true }
      }
    });
    await flushPromises();

    await wrapper.find('button[aria-label*="Edit Stok Opname Alprazolam 0"]').trigger('click');
    await flushPromises();

    expect(wrapper.findComponent(StockOpnameEditModal).props('isOpen')).toBe(true);
    expect(wrapper.find('#edit-warehouse').attributes('disabled')).toBeDefined();

    await wrapper.find('#edit-exp-date').setValue('2029-03-15');
    await wrapper.find('#edit-selling-price').setValue(1750);
    await wrapper.find('#edit-stock').setValue(410);

    // Rapid double click / submit while PATCH is in flight -> only 1 PATCH sent
    await wrapper.findComponent(StockOpnameEditModal).find('form').trigger('submit.prevent');
    await wrapper.findComponent(StockOpnameEditModal).find('form').trigger('submit.prevent');
    expect(stockOpnamesService.update).toHaveBeenCalledTimes(1);
    expect(stockOpnamesService.update).toHaveBeenCalledWith(1, {
      expiration_date: '2029-03-15',
      selling_price: 1750,
      stock: 410
    });
    expect(wrapper.findComponent(StockOpnameEditModal).find('button[type="submit"]').attributes('disabled')).toBeDefined();

    // Reject with 422 field errors
    rejectPatch({
      response: {
        status: 422,
        data: {
          message: 'Koreksi stok tidak valid.',
          errors: {
            expiration_date: ['Tanggal kadaluarsa di luar rentang wajar.'],
            selling_price: ['Harga jual terlalu rendah.'],
            stock: ['Stok fisik tidak valid.']
          }
        }
      }
    });
    await flushPromises();

    // Modal, user inputs, and table rows stay intact, and errors bind via aria-describedby
    expect(wrapper.findComponent(StockOpnameEditModal).props('isOpen')).toBe(true);
    const expInput = wrapper.find('#edit-exp-date');
    const priceInput = wrapper.find('#edit-selling-price');
    const stockInput = wrapper.find('#edit-stock');
    expect(expInput.element.value).toBe('2029-03-15');
    expect(priceInput.element.value).toBe('1750');
    expect(stockInput.element.value).toBe('410');
    expect(expInput.attributes('aria-invalid')).toBe('true');
    expect(priceInput.attributes('aria-invalid')).toBe('true');
    expect(stockInput.attributes('aria-invalid')).toBe('true');
    expect(wrapper.find('#' + expInput.attributes('aria-describedby')).text()).toBe(
      'Tanggal kadaluarsa di luar rentang wajar.'
    );
    expect(wrapper.find('#' + priceInput.attributes('aria-describedby')).text()).toBe(
      'Harga jual terlalu rendah.'
    );
    expect(wrapper.find('#' + stockInput.attributes('aria-describedby')).text()).toBe(
      'Stok fisik tidak valid.'
    );
    expect(wrapper.find('[role="dialog"] [role="alert"]').text()).toContain('Koreksi stok tidak valid.');
    expect(wrapper.findAll('tbody tr')).toHaveLength(2);
  });

  it('targets exact stock row ID when same medicine appears in different warehouses or batches and preserves server response for empty expiration date', async () => {
    const duplicateMedicineRows = [
      {
        ...mockStocksList[0],
        id: 101,
        warehouse_id: 1,
        warehouse: { id: 1, code: 'GDF', name: 'Gudang Utama' },
        medicine_id: 10,
        batch_number: 'BATCH-A',
        expiration_date: '2027-01-10',
        expiration_date_display: '10/01/2027',
        stock: 25
      },
      {
        ...mockStocksList[0],
        id: 202,
        warehouse_id: 2,
        warehouse: { id: 2, code: 'AP-RJ', name: 'Apotek Rajal' },
        medicine_id: 10,
        batch_number: 'BATCH-B',
        expiration_date: '2028-05-20',
        expiration_date_display: '20/05/2028',
        stock: 40
      }
    ];

    stockOpnamesService.list.mockResolvedValueOnce({
      data: duplicateMedicineRows,
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 2, from: 1, to: 2 }
    });

    const wrapper = mount(StockOpnameView, {
      global: {
        stubs: { Teleport: true }
      }
    });
    await flushPromises();

    // Server keeps existing date (legacy path simulation) even though client submitted expiration_date: null
    stockOpnamesService.update.mockResolvedValueOnce({
      data: {
        ...duplicateMedicineRows[1],
        stock: 88.5,
        selling_price: 1250,
        expiration_date: '2028-05-20',
        expiration_date_display: '20/05/2028'
      },
      message: 'Stok opname berhasil diperbarui.'
    });
    stockOpnamesService.list.mockRejectedValueOnce({
      response: { status: 500, data: { message: 'Refresh tertunda.' } }
    });

    await wrapper
      .find('button[aria-label="Edit Stok Opname Alprazolam 0 (Batch BATCH-B - Apotek Rajal)"]')
      .trigger('click');
    await flushPromises();

    expect(wrapper.find('#edit-warehouse').element.value).toBe('Apotek Rajal');
    await wrapper.find('#edit-stock').setValue('88.5');
    await wrapper.find('#edit-selling-price').setValue('1250');
    await wrapper.find('#edit-exp-date').setValue('');
    await wrapper.findComponent(StockOpnameEditModal).find('form').trigger('submit.prevent');
    await flushPromises();

    // Must target stock row 202 specifically, NOT 101 or medicine_id 10
    expect(stockOpnamesService.update).toHaveBeenCalledWith(202, {
      expiration_date: null,
      selling_price: 1250,
      stock: 88.5
    });

    const rows = wrapper.findAll('tbody tr');
    expect(rows[0].text()).toContain('25');
    expect(rows[0].text()).toContain('10/01/2027');
    expect(rows[1].text()).toContain('88,5');
    expect(rows[1].text()).toContain('20/05/2028');
  });

  it('separates PATCH success from post-save refresh failure and ignores stale filter responses', async () => {
    stockOpnamesService.update.mockResolvedValueOnce({
      data: { ...mockStocksList[0], stock: 465, selling_price: 1200 },
      message: 'Koreksi berhasil disimpan.'
    });

    const wrapper = mountTracked(StockOpnameView, {
      global: {
        stubs: { Teleport: true }
      }
    });
    await flushPromises();

    // Make the next refresh fail after PATCH succeeds
    stockOpnamesService.list.mockRejectedValueOnce({
      response: { status: 500, data: { message: 'Timeout saat menyegarkan daftar stok.' } }
    });

    await wrapper.find('button[aria-label*="Edit Stok Opname Alprazolam 0"]').trigger('click');
    await flushPromises();
    await wrapper.find('#edit-stock').setValue(465);
    await wrapper.find('#edit-selling-price').setValue(1200);
    await wrapper.findComponent(StockOpnameEditModal).find('form').trigger('submit.prevent');
    await flushPromises();

    // Modal closed, updated optimistic row kept, refresh alert shown separately without repeating PATCH
    expect(wrapper.findComponent(StockOpnameEditModal).props('isOpen')).toBe(false);
    expect(stockOpnamesService.update).toHaveBeenCalledTimes(1);
    expect(wrapper.find('.refresh-alert-banner').exists()).toBe(true);
    expect(wrapper.find('.refresh-alert-banner').text()).toContain('Koreksi Stok Sudah Tersimpan');
    expect(wrapper.find('.refresh-alert-banner').text()).toContain('Timeout saat menyegarkan daftar stok.');
    expect(wrapper.find('.refresh-alert-banner').text()).toContain('Jangan ulangi koreksi yang sama');

    // Retry refresh recovers and clears banner
    stockOpnamesService.list.mockResolvedValueOnce({
      data: [{ ...mockStocksList[0], stock: 465, selling_price: 1200 }, mockStocksList[1]],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 2, from: 1, to: 2 }
    });
    await wrapper.find('.btn-retry-refresh').trigger('click');
    await flushPromises();
    expect(wrapper.find('.refresh-alert-banner').exists()).toBe(false);

    // Verify stale search/filter response is ignored
    let resolveSlow;
    stockOpnamesService.list
      .mockImplementationOnce(
        () => new Promise((resolve) => {
          resolveSlow = resolve;
        })
      )
      .mockResolvedValueOnce({
        data: [mockStocksList[1]],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 }
      });

    const filtersComp = wrapper.findComponent(StockOpnameFilters);
    await filtersComp.find('#filter-search').setValue('Lama');
    await filtersComp.find('form').trigger('submit.prevent');
    await filtersComp.find('#filter-search').setValue('Meloxicam');
    await filtersComp.find('form').trigger('submit.prevent');
    await flushPromises();

    // Now resolve the older slow request -> must be ignored
    resolveSlow({
      data: [mockStocksList[0]],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 }
    });
    await flushPromises();

    const visibleRows = wrapper.findAll('tbody tr');
    expect(visibleRows).toHaveLength(1);
    expect(visibleRows[0].text()).toContain('Meloxicam 7');
  });

  it('debounces rapid typing in search input without issuing intermediate queries', async () => {
    vi.useFakeTimers();
    try {
      const wrapper = mount(StockOpnameView);
      await flushPromises();
      stockOpnamesService.list.mockClear();

      const searchInput = wrapper.find('#filter-search');
      await searchInput.setValue('A');
      vi.advanceTimersByTime(100);
      await searchInput.setValue('Alp');
      vi.advanceTimersByTime(100);
      await searchInput.setValue('Melox');
      expect(stockOpnamesService.list).not.toHaveBeenCalled();

      vi.advanceTimersByTime(360);
      await flushPromises();

      expect(stockOpnamesService.list).toHaveBeenCalledTimes(1);
      expect(stockOpnamesService.list).toHaveBeenCalledWith(
        expect.objectContaining({ search: 'Melox', page: 1 })
      );
    } finally {
      vi.useRealTimers();
    }
  });

  it('removes row corrected to zero after refresh when hide_zero_stock filter is active', async () => {
    stockOpnamesService.update.mockResolvedValueOnce({
      data: { ...mockStocksList[0], stock: 0, quantity: 0 },
      message: 'Stok opname berhasil diperbarui.'
    });

    const wrapper = mount(StockOpnameView, {
      global: {
        stubs: { Teleport: true }
      }
    });
    await flushPromises();
    expect(wrapper.findAll('tbody tr')).toHaveLength(2);

    // Server omits 0-stock row because hide_zero_stock=1 is active
    stockOpnamesService.list.mockResolvedValueOnce({
      data: [mockStocksList[1]],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 }
    });

    await wrapper.find('button[aria-label*="Edit Stok Opname Alprazolam 0"]').trigger('click');
    await flushPromises();
    await wrapper.find('#edit-stock').setValue(0);
    await wrapper.findComponent(StockOpnameEditModal).find('form').trigger('submit.prevent');
    await flushPromises();

    expect(stockOpnamesService.update).toHaveBeenCalledWith(1, {
      expiration_date: '2022-10-20',
      selling_price: 1000,
      stock: 0
    });
    expect(stockOpnamesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ hide_zero_stock: 1, page: 1 })
    );

    const remainingRows = wrapper.findAll('tbody tr');
    expect(remainingRows).toHaveLength(1);
    expect(remainingRows[0].text()).not.toContain('Alprazolam 0');
    expect(remainingRows[0].text()).toContain('Meloxicam 7');
  });

  it('preserves modal, inputs, and table and displays alert + toast on PATCH 500 error', async () => {
    stockOpnamesService.update.mockRejectedValueOnce({
      response: {
        status: 500,
        data: { message: 'Terjadi kesalahan server internal saat koreksi stok.' }
      }
    });

    const wrapper = mount(StockOpnameView, {
      global: {
        stubs: { Teleport: true }
      }
    });
    await flushPromises();

    await wrapper.find('button[aria-label*="Edit Stok Opname Alprazolam 0"]').trigger('click');
    await flushPromises();
    await wrapper.find('#edit-stock').setValue(333);
    await wrapper.find('#edit-selling-price').setValue(1400);
    await wrapper.findComponent(StockOpnameEditModal).find('form').trigger('submit.prevent');
    await flushPromises();

    expect(wrapper.findComponent(StockOpnameEditModal).props('isOpen')).toBe(true);
    expect(wrapper.find('#edit-stock').element.value).toBe('333');
    expect(wrapper.find('#edit-selling-price').element.value).toBe('1400');
    expect(wrapper.find('[role="dialog"] [role="alert"]').text()).toContain(
      'Terjadi kesalahan server internal saat koreksi stok.'
    );
    expect(wrapper.findAll('tbody tr')).toHaveLength(2);
    expect(toastMessages()).toContain('Terjadi kesalahan server internal saat koreksi stok.');
  });

  it('rejects partial meta: { total: 20 } with Coba Lagi and accepts Laravel empty page with null from/to', async () => {
    stockOpnamesService.list.mockResolvedValueOnce({
      data: mockStocksList,
      meta: { total: 20 }
    });

    const wrapper = mount(StockOpnameView, {
      global: {
        stubs: { Teleport: true }
      }
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Gagal Memuat Daftar Stok');
    expect(wrapper.text()).toContain('{ data, meta }');
    expect(wrapper.findComponent(StockOpnameTable).exists()).toBe(false);

    const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
    expect(retryBtn).toBeTruthy();

    stockOpnamesService.list.mockResolvedValueOnce({
      data: [],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: null, to: null }
    });

    await retryBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).not.toContain('Gagal Memuat Daftar Stok');
    expect(wrapper.findComponent(StockOpnameTable).exists()).toBe(true);
    expect(wrapper.text()).toContain('Belum Ada Data Stok');
  });
});
