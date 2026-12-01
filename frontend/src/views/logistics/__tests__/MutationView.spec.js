import { describe, it, expect, beforeEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import MutationView from '../MutationView.vue';
import MutationSummaryCards from '../components/MutationSummaryCards.vue';
import MutationFilters from '../components/MutationFilters.vue';
import MutationAuditBanner from '../components/MutationAuditBanner.vue';
import MutationTable from '../components/MutationTable.vue';
import MutationFormModal from '../components/MutationFormModal.vue';
import MutationDetailModal from '../components/MutationDetailModal.vue';
import { useToast } from '@/composables/core/useToast';
import { useMutations } from '@/composables/logistics/useMutations';
import mutationsService from '@/services/logistics/mutations.service';

vi.mock('@/services/logistics/mutations.service', () => ({
  default: {
    list: vi.fn(),
    get: vi.fn(),
    create: vi.fn(),
    getMutations: vi.fn(),
    getSummary: vi.fn(),
    getMutation: vi.fn(),
    createMutation: vi.fn(),
    getWarehouseStocks: vi.fn(),
    getWarehousesLookup: vi.fn(),
    exportCsv: vi.fn()
  }
}));

describe('Mutation Module Integration & Component Tests', () => {
  const mockWarehouseList = [
    { id: 1, code: 'GDF', name: 'Gudang Utama' },
    { id: 2, code: 'AP-RJ', name: 'Apotek Rawat Jalan' },
    { id: 3, code: 'AP-IGD', name: 'Apotek IGD' }
  ];

  const mockSummaryData = {
    totalTransactions: '12 Transaksi',
    totalCount: 12,
    estimatedValue: 'Rp15.500.000',
    topSource: 'Gudang Utama',
    topSourceCount: 8,
    topSourceSubtitle: '8 mutasi keluar (66.7% volume)',
    topTarget: 'Apotek Rawat Jalan',
    topTargetCount: 5,
    topTargetSubtitle: '5 mutasi masuk diproses',
    integrity: '100%',
    integrityBadge: 'Tersinkronisasi',
    integritySubtitle: 'Audit log sinkron tanpa selisih ledger'
  };

  const mockMutationList = [
    {
      id: 1,
      mutationNumber: 'MUT-202610-0001',
      mutationDate: '2026-10-29T09:30:00+07:00',
      dateDisplay: '29 Okt 2026, 09:30 WIB',
      sourceWarehouseId: 1,
      sourceWarehouse: 'Gudang Utama',
      targetWarehouseId: 2,
      targetWarehouse: 'Apotek Rawat Jalan',
      itemCount: 2,
      totalQuantity: 80,
      unit: 'Tablet',
      notes: 'Restock rutin pagi',
      status: 'validated',
      createdBy: 'Apt. Novita Anggraini',
      createdInitials: 'NA',
      items: [
        { id: 1, medicineId: 10, medicineName: 'Paracetamol 500 mg', quantity: 50, unit: 'Tablet' },
        { id: 2, medicineId: 11, medicineName: 'Amoxicillin 500 mg', quantity: 30, unit: 'Kapsul' }
      ]
    }
  ];

  const createMockMutations = (count) => {
    return Array.from({ length: count }, (_, i) => ({
      id: i + 1,
      mutationNumber: `MUT-202610-${String(i + 1).padStart(4, '0')}`,
      mutationDate: '2026-10-29T09:30:00+07:00',
      dateDisplay: '29 Okt 2026, 09:30 WIB',
      sourceWarehouseId: 1,
      sourceWarehouse: 'Gudang Utama',
      targetWarehouseId: 2,
      targetWarehouse: 'Apotek Rawat Jalan',
      itemCount: 1,
      totalQuantity: 10 * (i + 1),
      unit: 'Tablet',
      notes: `Mutasi ke-${i + 1}`,
      status: 'validated',
      createdBy: 'Apt. Novita Anggraini',
      createdInitials: 'NA',
      items: [
        { id: i + 1, medicineId: 10, medicineName: 'Paracetamol 500 mg', quantity: 10, unit: 'Tablet' }
      ]
    }));
  };

  const toast = useToast();

  beforeEach(() => {
    vi.clearAllMocks();
    toast.clear();
    mutationsService.getWarehousesLookup.mockResolvedValue({ data: mockWarehouseList });
    mutationsService.getSummary.mockResolvedValue(mockSummaryData);
    mutationsService.list.mockResolvedValue({
      data: mockMutationList,
      meta: {
        current_page: 1,
        per_page: 10,
        last_page: 1,
        total: 1,
        from: 1,
        to: 1
      }
    });
    mutationsService.getMutations.mockImplementation((params) => mutationsService.list(params));
    mutationsService.createMutation.mockImplementation((payload) =>
      mutationsService.create(payload)
    );
    mutationsService.getMutation.mockImplementation((id) => mutationsService.get(id));
  });

  describe('useMutations Composable', () => {
    it('initializes and loads data via API without mock fallback', async () => {
      const composable = useMutations();
      expect(composable.mutations.value).toEqual([]);

      await composable.fetchInitialData();

      expect(mutationsService.getWarehousesLookup).toHaveBeenCalledTimes(1);
      expect(mutationsService.getSummary).toHaveBeenCalledTimes(1);
      expect(mutationsService.list).toHaveBeenCalledTimes(1);

      expect(composable.mutations.value.length).toBe(1);
      expect(composable.warehouses.value.length).toBe(3);
      expect(composable.summary.value.totalTransactions).toBe('12 Transaksi');
    });

    it('filters mutations and sends query to backend', async () => {
      const composable = useMutations();

      composable.filters.keyword = 'Paracetamol';
      composable.filters.sourceWarehouseId = 1;
      composable.applyFilters();

      await flushPromises();

      expect(mutationsService.list).toHaveBeenCalledWith(
        expect.objectContaining({
          search: 'Paracetamol',
          source_warehouse_id: 1,
          page: 1
        })
      );
    });

    it('handles pagination setPage and setPerPage', async () => {
      const composable = useMutations();
      composable.pagination.last_page = 3;

      composable.setPage(2);
      expect(mutationsService.list).toHaveBeenCalledWith(
        expect.objectContaining({ page: 2 })
      );

      composable.setPerPage(25);
      expect(mutationsService.list).toHaveBeenCalledWith(
        expect.objectContaining({ page: 1, per_page: 25 })
      );
    });

    it('submits new mutation to backend and refreshes list', async () => {
      const composable = useMutations();
      mutationsService.create.mockResolvedValueOnce({
        data: { id: 2, mutationNumber: 'MUT-202610-0002' }
      });

      const payload = {
        date: '2026-10-29 10:00',
        sourceWarehouseId: 1,
        targetWarehouseId: 2,
        notes: 'Buffer darurat',
        items: [{ medicineId: 10, quantity: 20 }]
      };

      const res = await composable.addMutation(payload);

      expect(res.success).toBe(true);
      expect(mutationsService.create).toHaveBeenCalledWith({
        mutationDate: '2026-10-29 10:00',
        sourceWarehouseId: 1,
        targetWarehouseId: 2,
        notes: 'Buffer darurat',
        items: [{ medicineId: 10, quantity: 20 }]
      });
      // Verification that mutations and summary are refreshed
      expect(mutationsService.list).toHaveBeenCalled();
      expect(mutationsService.getSummary).toHaveBeenCalled();
    });

    it('forwards warehouseStockId and batch_number on addMutation when items represent specific batches', async () => {
      const composable = useMutations();
      mutationsService.create.mockResolvedValueOnce({
        data: { id: 3, mutationNumber: 'MUT-202610-0003' }
      });

      const payload = {
        date: '2026-10-29 10:30',
        sourceWarehouseId: 1,
        targetWarehouseId: 2,
        notes: 'Mutasi dua batch',
        items: [
          { warehouseStockId: 201, medicineId: 10, batchNumber: 'BATCH-A1', quantity: 5 },
          { warehouseStockId: 202, medicineId: 10, batch_number: 'BATCH-A2', quantity: 8 }
        ]
      };

      const res = await composable.addMutation(payload);

      expect(res.success).toBe(true);
      expect(mutationsService.create).toHaveBeenCalledWith({
        mutationDate: '2026-10-29 10:30',
        sourceWarehouseId: 1,
        targetWarehouseId: 2,
        notes: 'Mutasi dua batch',
        items: [
          { warehouseStockId: 201, medicineId: 10, batchNumber: 'BATCH-A1', batch_number: 'BATCH-A1', quantity: 5 },
          { warehouseStockId: 202, medicineId: 10, batchNumber: 'BATCH-A2', batch_number: 'BATCH-A2', quantity: 8 }
        ]
      });
    });

    it('exports CSV by invoking service blob download', async () => {
      const composable = useMutations();
      const mockBlob = new Blob(['csv content'], { type: 'text/csv' });
      mutationsService.exportCsv.mockResolvedValueOnce(mockBlob);

      // Mock DOM URL and createElement
      window.URL.createObjectURL = vi.fn().mockReturnValue('blob:test');
      window.URL.revokeObjectURL = vi.fn();

      const success = await composable.exportMutationsCsv();
      expect(success).toBe(true);
      expect(mutationsService.exportCsv).toHaveBeenCalled();
    });

    it('fetches mutations and binds 3 or 9 records directly from API response meta without mock data', async () => {
      const composable = useMutations();

      // Case 1: API returns 3 records
      mutationsService.list.mockResolvedValueOnce({
        data: createMockMutations(3),
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 3, from: 1, to: 3 }
      });
      await composable.fetchMutations();
      expect(composable.mutations.value.length).toBe(3);
      expect(composable.paginationInfo.value.total).toBe(3);
      expect(composable.paginationInfo.value.from).toBe(1);
      expect(composable.paginationInfo.value.to).toBe(3);

      // Case 2: API returns 9 records
      mutationsService.list.mockResolvedValueOnce({
        data: createMockMutations(9),
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 9, from: 1, to: 9 }
      });
      await composable.fetchMutations();
      expect(composable.mutations.value.length).toBe(9);
      expect(composable.paginationInfo.value.total).toBe(9);
      expect(composable.paginationInfo.value.from).toBe(1);
      expect(composable.paginationInfo.value.to).toBe(9);
    });

    it('sets error and clears mutations when API fails without fallback to mock', async () => {
      const composable = useMutations();
      mutationsService.list.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Server Error 500' } }
      });

      await composable.fetchMutations();

      expect(composable.error.value).toBe('Server Error 500');
      expect(composable.mutations.value).toEqual([]);
    });

    it('rejects list payload that lacks complete { data, meta } and accepts Laravel empty page', async () => {
      const composable = useMutations();

      // Missing meta
      mutationsService.list.mockResolvedValueOnce({ data: mockMutationList });
      const resNoMeta = await composable.fetchMutations();
      expect(resNoMeta.success).toBe(false);
      expect(composable.error.value).toContain('{ data, meta }');
      expect(composable.mutations.value).toEqual([]);

      // Partial meta: { total: 20 } must be rejected cleanly
      mutationsService.list.mockResolvedValueOnce({
        data: mockMutationList,
        meta: { total: 20 }
      });
      const resPartialMeta = await composable.fetchMutations();
      expect(resPartialMeta.success).toBe(false);
      expect(composable.error.value).toContain('current_page');
      expect(composable.mutations.value).toEqual([]);
      expect(composable.paginationInfo.value).toMatchObject({ total: 0, last_page: 1, from: 0, to: 0 });

      // Missing from/to on non-empty rows
      mutationsService.list.mockResolvedValueOnce({
        data: mockMutationList,
        meta: { current_page: 1, per_page: 10, last_page: 2, total: 20 }
      });
      const resMissingRange = await composable.fetchMutations();
      expect(resMissingRange.success).toBe(false);
      expect(composable.error.value).toContain('from, to');

      // Empty Laravel page with from: null, to: null -> succeeds cleanly
      mutationsService.list.mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: null, to: null }
      });
      const resEmpty = await composable.fetchMutations();
      expect(resEmpty.success).toBe(true);
      expect(composable.error.value).toBeNull();
      expect(composable.mutations.value).toEqual([]);
      expect(composable.paginationInfo.value).toMatchObject({
        current_page: 1,
        per_page: 10,
        last_page: 1,
        total: 0,
        from: 0,
        to: 0
      });
    });

    it('ignores superseded responses from slower earlier searches', async () => {
      const composable = useMutations();
      let resolveFirst;
      let resolveSecond;

      mutationsService.list
        .mockImplementationOnce(
          () =>
            new Promise((resolve) => {
              resolveFirst = resolve;
            })
        )
        .mockImplementationOnce(
          () =>
            new Promise((resolve) => {
              resolveSecond = resolve;
            })
        );

      const firstPromise = composable.applyFilters({ keyword: 'Lama' });
      const secondPromise = composable.applyFilters({ keyword: 'Baru' });

      resolveSecond({
        data: createMockMutations(2),
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 2, from: 1, to: 2 }
      });
      await secondPromise;

      expect(composable.mutations.value).toHaveLength(2);

      // Older slower search finishes last -> must be ignored
      resolveFirst({
        data: createMockMutations(5),
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 5, from: 1, to: 5 }
      });
      const firstResult = await firstPromise;

      expect(firstResult.stale).toBe(true);
      expect(composable.mutations.value).toHaveLength(2);
      expect(composable.paginationInfo.value.total).toBe(2);
    });

    it('supports direct array warehouse lookup and records lookup error', async () => {
      const composable = useMutations();
      mutationsService.getWarehousesLookup.mockResolvedValueOnce(mockWarehouseList);

      const okRes = await composable.fetchWarehouses();
      expect(okRes.success).toBe(true);
      expect(composable.warehouses.value).toHaveLength(3);
      expect(composable.warehouseError.value).toBe('');

      mutationsService.getWarehousesLookup.mockRejectedValueOnce(new Error('Lookup Down'));
      const failRes = await composable.fetchWarehouses();
      expect(failRes.success).toBe(false);
      expect(composable.warehouseError.value).toBe('Lookup Down');
    });
  });

  describe('MutationSummaryCards Component', () => {
    it('renders 4 summary cards correctly with database metrics', () => {
      const wrapper = mount(MutationSummaryCards, {
        props: { summary: mockSummaryData }
      });

      expect(wrapper.text()).toContain('TOTAL MUTASI BULAN INI');
      expect(wrapper.text()).toContain('12 Transaksi');
      expect(wrapper.text()).toContain('Rp15.500.000');
      expect(wrapper.text()).toContain('Gudang Utama');
      expect(wrapper.text()).toContain('Apotek Rawat Jalan');
      expect(wrapper.text()).toContain('100%');
      expect(wrapper.text()).toContain('Tersinkronisasi');
    });

    it('renders neutral unavailable state when legacy integrity metric is not available', () => {
      const wrapper = mount(MutationSummaryCards, {
        props: {
          summary: {
            totalTransactions: '3 Transaksi',
            estimatedValue: 'Rp25.000',
            topSource: 'Gudang IGD',
            topSourceCount: '2 Transaksi',
            topSourceSubtitle: 'Gudang pengirim paling aktif',
            topTarget: 'Depo VIP',
            topTargetCount: '2 Transaksi',
            topTargetSubtitle: 'Gudang penerima paling aktif',
            integrity: 'Belum Tersedia',
            integrityBadge: 'Tidak Tersedia',
            integritySubtitle: 'Audit sinkronisasi ledger belum tersedia pada database legacy',
            integrityAvailable: false
          }
        }
      });

      expect(wrapper.text()).toContain('Gudang IGD');
      expect(wrapper.text()).toContain('Depo VIP');
      expect(wrapper.text()).toContain('Belum Tersedia');
      expect(wrapper.text()).toContain('Tidak Tersedia');
      expect(wrapper.text()).not.toContain('100%');
    });
  });

  describe('MutationFilters Component', () => {
    it('renders warehouse options, per-page 10/25/50/100, and emits filter & toolbar events', async () => {
      const filters = {
        startDate: '',
        endDate: '',
        sourceWarehouseId: '',
        targetWarehouseId: '',
        keyword: ''
      };

      const wrapper = mount(MutationFilters, {
        props: {
          filters,
          warehouses: mockWarehouseList,
          perPage: 10,
          loading: false
        }
      });

      const options = wrapper.findAll('#filter-source option');
      expect(options.length).toBe(4); // 1 placeholder + 3 warehouses
      expect(options[1].text()).toBe('Gudang Utama');
      expect(options[1].attributes('value')).toBe('1');

      const perPageOptions = wrapper.findAll('#mutation-per-page option').map((o) => Number(o.attributes('value')));
      expect(perPageOptions).toEqual([10, 25, 50, 100]);

      await wrapper.find('#mutation-per-page').setValue('50');
      expect(wrapper.emitted('update:perPage')).toEqual([[50]]);

      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('apply')).toBeTruthy();

      const resetBtn = wrapper.findAll('button').find((b) => b.text().includes('Reset Filter'));
      await resetBtn.trigger('click');
      expect(wrapper.emitted('reset')).toBeTruthy();

      const refreshBtn = wrapper.findAll('button').find((b) => b.text().includes('Segarkan'));
      await refreshBtn.trigger('click');
      expect(wrapper.emitted('refresh')).toBeTruthy();

      const exportBtn = wrapper.findAll('button').find((b) => b.text().includes('Ekspor CSV'));
      await exportBtn.trigger('click');
      expect(wrapper.emitted('export')).toBeTruthy();
    });

    it('renders warehouse error alert with retry button when warehouse lookup fails', async () => {
      const wrapper = mount(MutationFilters, {
        props: {
          filters: { startDate: '', endDate: '', sourceWarehouseId: '', targetWarehouseId: '', keyword: '' },
          warehouses: [],
          warehouseError: 'Koneksi timeout'
        }
      });

      expect(wrapper.text()).toContain('Koneksi timeout');
      const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Muat Ulang Gudang'));
      await retryBtn.trigger('click');
      expect(wrapper.emitted('retry-warehouses')).toBeTruthy();
    });
  });

  describe('MutationTable Component', () => {
    it('renders via BaseDataTable with exactly 6 columns and without removed columns', () => {
      const paginationInfo = {
        current_page: 1,
        per_page: 10,
        last_page: 1,
        total: 1,
        from: 1,
        to: 1
      };

      const wrapper = mount(MutationTable, {
        props: {
          items: mockMutationList,
          paginationInfo,
          loading: false
        }
      });

      // 1. Exactly 6 columns
      const ths = wrapper.findAll('thead th');
      expect(ths.length).toBe(6);

      // 2-7. Headers No, Tanggal, Gudang Asal, Gudang Tujuan, Catatan, Aksi
      const headerTexts = ths.map((th) => th.text().trim());
      expect(headerTexts).toEqual(['No', 'Tanggal', 'Gudang Asal', 'Gudang Tujuan', 'Catatan', 'Aksi']);

      // 8-11. Removed columns must NOT appear in header
      const theadText = wrapper.find('thead').text();
      expect(theadText).not.toContain('Nomor Mutasi');
      expect(theadText).not.toContain('Jenis Item');
      expect(theadText).not.toContain('Jumlah Sediaan');
      expect(theadText).not.toContain('Total Kuantitas');
      expect(theadText).not.toContain('Dibuat Oleh');
      expect(theadText).not.toContain('Status');

      // Row cells: exactly 6 cells and removed column data not shown
      const firstRow = wrapper.find('tbody tr');
      const rowTds = firstRow.findAll('td');
      expect(rowTds.length).toBe(6);
      expect(firstRow.text()).toContain('Gudang Utama');
      expect(firstRow.text()).toContain('Apotek Rawat Jalan');
      expect(firstRow.text()).toContain('Restock rutin pagi');

      expect(firstRow.text()).not.toContain('MUT-202610-0001');
      expect(firstRow.text()).not.toContain('80 Tablet');
      expect(firstRow.text()).not.toContain('2 Sediaan');
      expect(firstRow.text()).not.toContain('Apt. Novita');
    });

    it('calculates row numbers correctly based on pagination', () => {
      const items = createMockMutations(2);
      // Page 2, per_page 10 -> items should be 11, 12
      const wrapper = mount(MutationTable, {
        props: {
          items,
          paginationInfo: {
            current_page: 2,
            per_page: 10,
            last_page: 2,
            total: 12,
            from: 11,
            to: 12
          },
          loading: false
        }
      });

      const rows = wrapper.findAll('tbody tr');
      expect(rows[0].findAll('td')[0].text()).toBe('11');
      expect(rows[1].findAll('td')[0].text()).toBe('12');
    });

    it('emits view event with accessible row-identifying label when detail button is clicked', async () => {
      const wrapper = mount(MutationTable, {
        props: {
          items: mockMutationList,
          paginationInfo: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 },
          loading: false
        }
      });

      const viewBtn = wrapper.find('button[aria-label*="Lihat Detail"]');
      expect(viewBtn.exists()).toBe(true);
      expect(viewBtn.attributes('aria-label')).toBe(
        'Lihat Detail Gudang Utama ke Apotek Rawat Jalan (29 Okt 2026, 09:30 WIB)'
      );

      await viewBtn.trigger('click');
      expect(wrapper.emitted('view')).toBeTruthy();
      expect(wrapper.emitted('view')[0][0]).toEqual(mockMutationList[0]);
    });

    it('renders loading skeleton rows when loading is true', () => {
      const wrapper = mount(MutationTable, {
        props: {
          items: [],
          paginationInfo: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: 0, to: 0 },
          loading: true
        }
      });

      expect(wrapper.findAll('tbody tr').length).toBeGreaterThan(0);
      expect(wrapper.find('[aria-busy="true"]').exists()).toBe(true);
    });

    it('renders empty slot with colspan 6 when items list is empty and not loading', () => {
      const wrapper = mount(MutationTable, {
        props: {
          items: [],
          paginationInfo: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: 0, to: 0 },
          loading: false
        },
        slots: {
          empty: '<p>Data mutasi kosong</p>'
        }
      });

      expect(wrapper.find('td[colspan="6"]').exists()).toBe(true);
      expect(wrapper.text()).toContain('Data mutasi kosong');
    });
  });

  describe('MutationFormModal Component', () => {
    const mockStocks = [
      { id: 101, medicineId: 10, medicineCode: 'MED-001', medicineName: 'Paracetamol 500 mg', availableStock: 100, unit: 'Tablet', unitPrice: 800 },
      { id: 102, medicineId: 11, medicineCode: 'MED-002', medicineName: 'Amoxicillin 500 mg', availableStock: 0, unit: 'Kapsul', unitPrice: 1500 }
    ];

    it('has two distinct sections: Data Mutasi and List Sediaan, and info banner Perhatian', () => {
      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      expect(wrapper.text()).toContain('Perhatian');
      expect(wrapper.text()).toContain('Data Mutasi');
      expect(wrapper.text()).toContain('List Sediaan');

      // Nomor Mutasi must NOT appear as input
      expect(wrapper.find('#form-mutation-num').exists()).toBe(false);

      // Data Mutasi has exactly 4 fields
      expect(wrapper.find('#form-mutation-date').exists()).toBe(true);
      expect(wrapper.find('#form-notes').exists()).toBe(true);
      expect(wrapper.find('#form-source-wh').exists()).toBe(true);
      expect(wrapper.find('#form-target-wh').exists()).toBe(true);
    });

    it('disables sediaan search before source warehouse is selected', () => {
      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      const searchInput = wrapper.find('#search-sediaan');
      expect(searchInput.attributes('disabled')).toBeDefined();
    });

    it('disables target warehouse option if it matches source warehouse', async () => {
      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');

      const targetOptions = wrapper.findAll('#form-target-wh option');
      const sameOption = targetOptions.find((opt) => opt.attributes('value') === '1');
      expect(sameOption.attributes('disabled')).toBeDefined();
    });

    it('searches and adds sediaan with stock > 0 and displays 5 columns', async () => {
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: mockStocks });

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await flushPromises();

      expect(mutationsService.getWarehouseStocks).toHaveBeenCalledWith({ warehouse_id: 1, all: 1 });

      const searchInput = wrapper.find('#search-sediaan');
      expect(searchInput.attributes('disabled')).toBeUndefined();

      // Search medicine
      await searchInput.setValue('Paracetamol');
      await searchInput.trigger('focus');

      // Result appears (only stock > 0)
      const results = wrapper.findAll('.dropdown-result-item');
      expect(results.length).toBe(1);
      expect(results[0].text()).toContain('Paracetamol 500 mg');

      // Click to add item
      await results[0].trigger('click');

      // Table now has columns: Nama, Satuan, Jumlah, Harga, Aksi
      const ths = wrapper.findAll('table thead th');
      expect(ths.map((th) => th.text().trim())).toEqual(['Nama', 'Satuan', 'Jumlah', 'Harga', 'Aksi']);

      // No separate "Stok Tersedia" column
      expect(wrapper.find('table thead').text()).not.toContain('Stok Tersedia');

      const row = wrapper.find('table tbody tr');
      const cells = row.findAll('td');
      expect(cells[0].text()).toContain('Paracetamol 500 mg');
      expect(cells[1].text()).toBe('Tablet');
      expect(cells[2].find('input').element.value).toBe('1');
      expect(cells[3].text()).toBe('Rp800');
    });

    it('prevents adding duplicate item and warns user without window.alert', async () => {
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: mockStocks });
      const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await flushPromises();

      const searchInput = wrapper.find('#search-sediaan');
      await searchInput.setValue('Paracetamol');
      await wrapper.find('.dropdown-result-item').trigger('click');

      // Try adding again
      await searchInput.setValue('Paracetamol');
      await wrapper.find('.dropdown-result-item').trigger('click');

      expect(alertSpy).not.toHaveBeenCalled();
      expect(wrapper.text()).toContain('Sediaan tersebut sudah ditambahkan.');
      expect(wrapper.findAll('table tbody tr').length).toBe(1);

      alertSpy.mockRestore();
    });

    it('validates quantity cannot exceed available stock and recalculates total', async () => {
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: mockStocks });

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await flushPromises();

      await wrapper.find('#search-sediaan').setValue('Paracetamol');
      await wrapper.find('.dropdown-result-item').trigger('click');

      const qtyInput = wrapper.find('.qty-input');
      await qtyInput.setValue(10);

      // Price: 10 * 800 = 8.000
      const cells = wrapper.findAll('table tbody tr td');
      expect(cells[3].text()).toBe('Rp8.000');
      expect(wrapper.text()).toContain('TOTAL NILAI SEDIAAN');
      expect(wrapper.text()).toContain('Rp8.000');

      // Exceed available stock (100) with aria-describedby connected to error text
      await qtyInput.setValue(150);
      expect(qtyInput.attributes('aria-invalid')).toBe('true');
      const errId = qtyInput.attributes('aria-describedby');
      expect(errId).toBeTruthy();
      expect(wrapper.find(`#${errId}`).text()).toBe(
        'Jumlah melebihi stok yang tersedia. Stok saat ini: 100 Tablet.'
      );
    });

    it('deletes item when delete trash button is clicked', async () => {
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: mockStocks });

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await flushPromises();

      await wrapper.find('#search-sediaan').setValue('Paracetamol');
      await wrapper.find('.dropdown-result-item').trigger('click');
      expect(wrapper.findAll('table tbody tr').length).toBe(1);

      const deleteBtn = wrapper.find('button[aria-label^="Hapus Paracetamol"]');
      await deleteBtn.trigger('click');
      expect(wrapper.text()).toContain('Belum ada sediaan yang ditambahkan.');
    });

    it('prompts BaseConfirmDialog when changing source warehouse with existing items', async () => {
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: mockStocks });

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await flushPromises();

      await wrapper.find('#search-sediaan').setValue('Paracetamol');
      await wrapper.find('.dropdown-result-item').trigger('click');

      // Change source warehouse to 2
      await wrapper.find('#form-source-wh').setValue(2);
      await wrapper.find('#form-source-wh').trigger('change');

      // BaseConfirmDialog appears
      expect(wrapper.text()).toContain('Ganti Gudang Asal?');

      // Cancel keeps item
      const confirmDialog = wrapper
        .findAll('[role="dialog"]')
        .find((d) => d.text().includes('Ganti Gudang Asal?'));
      const cancelConfirmBtn = confirmDialog
        .findAll('button')
        .find((b) => b.text().trim() === 'Batal');
      await cancelConfirmBtn.trigger('click');
      expect(wrapper.text()).not.toContain('Ganti Gudang Asal?');
      expect(wrapper.findAll('table tbody tr').length).toBe(1);

      // Trigger change again and confirm
      await wrapper.find('#form-source-wh').setValue(2);
      await wrapper.find('#form-source-wh').trigger('change');
      const confirmBtn = wrapper
        .findAll('button')
        .find((b) => b.text().includes('Ya, Ganti & Kosongkan'));
      await confirmBtn.trigger('click');
      await flushPromises();

      // List is emptied
      expect(wrapper.text()).toContain('Belum ada sediaan yang ditambahkan.');
    });

    it('submits valid mutation payload with warehouse and medicine IDs', async () => {
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: mockStocks });

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await wrapper.find('#form-target-wh').setValue(2);
      await wrapper.find('#form-notes').setValue('Catatan tes');
      await flushPromises();

      await wrapper.find('#search-sediaan').setValue('Paracetamol');
      await wrapper.find('.dropdown-result-item').trigger('click');

      const qtyInput = wrapper.find('.qty-input');
      await qtyInput.setValue(10);

      await wrapper.find('form').trigger('submit.prevent');

      expect(wrapper.emitted('submit')).toBeTruthy();
      expect(wrapper.emitted('submit')[0][0]).toEqual({
        date: expect.any(String),
        mutationDate: expect.any(String),
        sourceWarehouseId: 1,
        targetWarehouseId: 2,
        notes: 'Catatan tes',
        items: [
          {
            warehouseStockId: 101,
            medicineId: 10,
            quantity: 10
          }
        ]
      });
    });

    it('allows selecting two batches of the same medicine and submits batch_number with warehouseStockId', async () => {
      const multiBatchStocks = [
        {
          id: 201,
          warehouseStockId: 201,
          medicineId: 10,
          medicineCode: 'MED-001',
          medicineName: 'Paracetamol 500 mg',
          batchNumber: 'BATCH-A1',
          availableStock: 50,
          unit: 'Tablet',
          unitPrice: 800
        },
        {
          id: 202,
          warehouseStockId: 202,
          medicineId: 10,
          medicineCode: 'MED-001',
          medicineName: 'Paracetamol 500 mg',
          batchNumber: 'BATCH-A2',
          availableStock: 30,
          unit: 'Tablet',
          unitPrice: 800
        }
      ];
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: multiBatchStocks });

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await wrapper.find('#form-target-wh').setValue(2);
      await flushPromises();

      const searchInput = wrapper.find('#search-sediaan');
      await searchInput.setValue('Paracetamol');
      await searchInput.trigger('focus');

      const results = wrapper.findAll('.dropdown-result-item');
      expect(results).toHaveLength(2);
      expect(results[0].text()).toContain('BATCH-A1');
      expect(results[1].text()).toContain('BATCH-A2');

      // Pick BATCH-A2 specifically
      await results[1].trigger('click');
      expect(wrapper.findAll('table tbody tr')).toHaveLength(1);
      expect(wrapper.find('table tbody').text()).toContain('BATCH-A2');

      // Re-adding BATCH-A2 triggers duplicate warning
      await searchInput.setValue('BATCH-A2');
      await wrapper.find('.dropdown-result-item').trigger('click');
      expect(wrapper.text()).toContain('Sediaan tersebut sudah ditambahkan.');
      expect(wrapper.findAll('table tbody tr')).toHaveLength(1);

      // Adding BATCH-A1 for the same medicine is allowed
      await searchInput.setValue('BATCH-A1');
      await wrapper.find('.dropdown-result-item').trigger('click');
      expect(wrapper.findAll('table tbody tr')).toHaveLength(2);

      const qtyInputs = wrapper.findAll('.qty-input');
      await qtyInputs[0].setValue(7);
      await qtyInputs[1].setValue(12);

      await wrapper.find('form').trigger('submit.prevent');

      expect(wrapper.emitted('submit')).toBeTruthy();
      expect(wrapper.emitted('submit')[0][0].items).toEqual([
        {
          warehouseStockId: 202,
          medicineId: 10,
          batchNumber: 'BATCH-A2',
          batch_number: 'BATCH-A2',
          quantity: 7
        },
        {
          warehouseStockId: 201,
          medicineId: 10,
          batchNumber: 'BATCH-A1',
          batch_number: 'BATCH-A1',
          quantity: 12
        }
      ]);
    });

    it('ignores superseded warehouse stock lookup responses when switching source warehouse', async () => {
      let resolveWh1;
      let resolveWh2;

      mutationsService.getWarehouseStocks
        .mockImplementationOnce(
          () =>
            new Promise((resolve) => {
              resolveWh1 = resolve;
            })
        )
        .mockImplementationOnce(
          () =>
            new Promise((resolve) => {
              resolveWh2 = resolve;
            })
        );

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false
        },
        global: { stubs: { teleport: true } }
      });

      // Select Warehouse 1 (slow lookup), then immediately switch to Warehouse 2 (fast lookup)
      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await wrapper.find('#form-source-wh').setValue(2);
      await wrapper.find('#form-source-wh').trigger('change');

      resolveWh2({
        data: [
          {
            id: 302,
            medicineId: 20,
            medicineCode: 'OBT-W2',
            medicineName: 'Obat Gudang Dua',
            availableStock: 25,
            unit: 'Botol',
            unitPrice: 5000
          }
        ]
      });
      await flushPromises();

      // Late response from Warehouse 1 resolves last -> must be ignored
      resolveWh1({
        data: [
          {
            id: 301,
            medicineId: 10,
            medicineCode: 'OBT-W1',
            medicineName: 'Obat Gudang Satu',
            availableStock: 99,
            unit: 'Tablet',
            unitPrice: 1000
          }
        ]
      });
      await flushPromises();

      const searchInput = wrapper.find('#search-sediaan');
      await searchInput.setValue('Obat');
      await searchInput.trigger('focus');

      const results = wrapper.findAll('.dropdown-result-item');
      expect(results).toHaveLength(1);
      expect(results[0].text()).toContain('Obat Gudang Dua');
      expect(results[0].text()).not.toContain('Obat Gudang Satu');
    });

    it('maps 422 row errors via aria-describedby and keeps error bound to the right item after row deletion', async () => {
      const twoMedicines = [
        {
          id: 401,
          medicineId: 10,
          medicineCode: 'PCT-01',
          medicineName: 'Paracetamol 500 mg',
          availableStock: 100,
          unit: 'Tablet',
          unitPrice: 800
        },
        {
          id: 402,
          medicineId: 11,
          medicineCode: 'AMX-01',
          medicineName: 'Amoxicillin 500 mg',
          availableStock: 50,
          unit: 'Kapsul',
          unitPrice: 1500
        }
      ];
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: twoMedicines });

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false,
          apiErrors: {}
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await wrapper.find('#form-target-wh').setValue(2);
      await flushPromises();

      await wrapper.find('#search-sediaan').setValue('Paracetamol');
      await wrapper.find('.dropdown-result-item').trigger('click');
      await wrapper.find('#search-sediaan').setValue('Amoxicillin');
      await wrapper.find('.dropdown-result-item').trigger('click');

      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('submit')).toHaveLength(1);

      // Backend rejects index 1 (Amoxicillin) with 422
      await wrapper.setProps({
        apiErrors: {
          target_warehouse_id: ['Gudang tujuan sedang penuh.'],
          'items.1.quantity': ['Stok Amoxicillin di server tidak mencukupi.']
        }
      });

      const targetSelect = wrapper.find('#form-target-wh');
      expect(targetSelect.attributes('aria-invalid')).toBe('true');
      const targetErrId = targetSelect.attributes('aria-describedby');
      expect(wrapper.find(`#${targetErrId}`).text()).toBe('Gudang tujuan sedang penuh.');

      const qtyInputsBefore = wrapper.findAll('.qty-input');
      expect(qtyInputsBefore[0].attributes('aria-describedby')).toBeUndefined();
      expect(qtyInputsBefore[1].attributes('aria-invalid')).toBe('true');
      const amxErrIdBefore = qtyInputsBefore[1].attributes('aria-describedby');
      expect(wrapper.find(`#${amxErrIdBefore}`).text()).toBe(
        'Stok Amoxicillin di server tidak mencukupi.'
      );

      // Delete row 0 (Paracetamol) -> Amoxicillin moves to index 0 and MUST keep its 422 error
      await wrapper.find('button[aria-label="Hapus Paracetamol 500 mg"]').trigger('click');

      const qtyInputsAfter = wrapper.findAll('.qty-input');
      expect(qtyInputsAfter).toHaveLength(1);
      expect(qtyInputsAfter[0].attributes('aria-invalid')).toBe('true');
      const amxErrIdAfter = qtyInputsAfter[0].attributes('aria-describedby');
      expect(wrapper.find(`#${amxErrIdAfter}`).text()).toBe(
        'Stok Amoxicillin di server tidak mencukupi.'
      );
    });

    it('clears deleted row error so remaining second row does not inherit it, and locks buttons while submitting', async () => {
      const twoMedicines = [
        {
          id: 401,
          medicineId: 10,
          medicineCode: 'PCT-01',
          medicineName: 'Paracetamol 500 mg',
          availableStock: 100,
          unit: 'Tablet',
          unitPrice: 800
        },
        {
          id: 402,
          medicineId: 11,
          medicineCode: 'AMX-01',
          medicineName: 'Amoxicillin 500 mg',
          availableStock: 50,
          unit: 'Kapsul',
          unitPrice: 1500
        }
      ];
      mutationsService.getWarehouseStocks.mockResolvedValue({ data: twoMedicines });

      const wrapper = mount(MutationFormModal, {
        props: {
          isOpen: true,
          warehouses: mockWarehouseList,
          isSubmitting: false,
          apiErrors: {}
        },
        global: { stubs: { teleport: true } }
      });

      await wrapper.find('#form-source-wh').setValue(1);
      await wrapper.find('#form-source-wh').trigger('change');
      await wrapper.find('#form-target-wh').setValue(2);
      await flushPromises();

      await wrapper.find('#search-sediaan').setValue('Paracetamol');
      await wrapper.find('.dropdown-result-item').trigger('click');
      await wrapper.find('#search-sediaan').setValue('Amoxicillin');
      await wrapper.find('.dropdown-result-item').trigger('click');

      await wrapper.find('form').trigger('submit.prevent');

      // Server rejects row 0 (Paracetamol), row 1 (Amoxicillin) has no error
      await wrapper.setProps({
        apiErrors: {
          'items.0.quantity': ['Stok Paracetamol di server kosong.']
        }
      });

      // Deleting Paracetamol must NOT shift row 0's error onto Amoxicillin
      await wrapper.find('button[aria-label="Hapus Paracetamol 500 mg"]').trigger('click');
      const remainingInput = wrapper.find('.qty-input');
      expect(remainingInput.attributes('aria-invalid')).toBeUndefined();
      expect(remainingInput.attributes('aria-describedby')).toBeUndefined();
      expect(wrapper.text()).not.toContain('Stok Paracetamol di server kosong.');

      // While isSubmitting is true, submit and close are locked
      await wrapper.setProps({ isSubmitting: true });
      const submitBtn = wrapper.find('button[type="submit"]');
      expect(submitBtn.attributes('disabled')).toBeDefined();
      expect(submitBtn.text()).toContain('Menyimpan...');
      await wrapper.find('form').trigger('submit.prevent');
      expect(wrapper.emitted('submit')).toHaveLength(1);
    });
  });

  describe('MutationDetailModal Component', () => {
    it('renders read-only Data Mutasi and List Sediaan via BaseModal and BaseDataTable', () => {
      const detailMutation = {
        id: 1,
        mutationNumber: 'MUT-202610-0001',
        dateDisplay: '29 Okt 2026, 09:30 WIB',
        sourceWarehouse: 'Gudang Utama',
        targetWarehouse: 'Apotek Rawat Jalan',
        notes: 'Restock rutin pagi',
        totalValue: 80000,
        items: [
          {
            id: 1,
            medicineId: 10,
            medicineName: 'Paracetamol 500 mg',
            medicineCode: 'DRG000031917',
            batchNumber: 'BATCH-P1',
            quantity: 10,
            unit: 'Tablet',
            unitPrice: 800,
            subtotal: 8000
          }
        ]
      };

      const wrapper = mount(MutationDetailModal, {
        props: {
          isOpen: true,
          mutation: detailMutation
        },
        global: {
          stubs: { teleport: true }
        }
      });

      expect(wrapper.find('[role="dialog"]').exists()).toBe(true);
      expect(wrapper.text()).toContain('MUT-202610-0001');
      expect(wrapper.text()).toContain('Data Mutasi');
      expect(wrapper.text()).toContain('List Sediaan');
      expect(wrapper.text()).toContain('Gudang Utama');
      expect(wrapper.text()).toContain('Apotek Rawat Jalan');
      expect(wrapper.text()).toContain('Restock rutin pagi');

      const ths = wrapper.findAll('table thead th');
      expect(ths.map((th) => th.text().trim())).toEqual(['Nama', 'Satuan', 'Jumlah', 'Harga']);

      // Aksi must not be in detail table
      expect(wrapper.find('table thead').text()).not.toContain('Aksi');

      expect(wrapper.text()).toContain('Paracetamol 500 mg');
      expect(wrapper.text()).toContain('BATCH-P1');
      expect(wrapper.text()).toContain('Tablet');
      expect(wrapper.text()).toContain('10');
      expect(wrapper.text()).toContain('Rp8.000');
      expect(wrapper.text()).toContain('TOTAL NILAI SEDIAAN');

      // Print classes and window.print invocation
      expect(wrapper.html()).toContain('print:hidden');
      expect(wrapper.html()).toContain('print:max-h-none');
      const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {});
      const printBtn = wrapper.findAll('button').find((b) => b.text().includes('Cetak Bukti Mutasi'));
      expect(printBtn.attributes('disabled')).toBeUndefined();
      printBtn.trigger('click');
      expect(printSpy).toHaveBeenCalledTimes(1);
      printSpy.mockRestore();
    });

    it('displays loading status and error state with retry action when detail fails', async () => {
      const loadingWrapper = mount(MutationDetailModal, {
        props: {
          isOpen: true,
          mutation: { id: 5, mutationNumber: 'MUT-202610-0005', items: null },
          loading: true,
          error: ''
        },
        global: { stubs: { teleport: true } }
      });

      expect(loadingWrapper.text()).toContain('Memuat detail mutasi barang...');
      const disabledPrintBtn = loadingWrapper
        .findAll('button')
        .find((b) => b.text().includes('Cetak Bukti Mutasi'));
      expect(disabledPrintBtn.attributes('disabled')).toBeDefined();

      const errorWrapper = mount(MutationDetailModal, {
        props: {
          isOpen: true,
          mutation: { id: 5, mutationNumber: 'MUT-202610-0005', items: null },
          loading: false,
          error: 'Gagal mengambil rincian mutasi dari server.'
        },
        global: { stubs: { teleport: true } }
      });

      expect(errorWrapper.text()).toContain('Gagal mengambil rincian mutasi dari server.');
      const retryBtn = errorWrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
      await retryBtn.trigger('click');
      expect(errorWrapper.emitted('retry')).toBeTruthy();
    });
  });

  describe('MutationView Page Component', () => {
    it('fetches initial data on mount and renders migrated Base layout', async () => {
      const wrapper = mount(MutationView);
      await flushPromises();

      expect(mutationsService.getWarehousesLookup).toHaveBeenCalled();
      expect(mutationsService.getSummary).toHaveBeenCalled();
      expect(mutationsService.list).toHaveBeenCalled();

      expect(wrapper.find('h1').text()).toBe('Mutasi Barang');
      expect(wrapper.find('nav[aria-label="Breadcrumb"]').text()).toContain('Logistik Farmasi');
      expect(wrapper.findComponent(MutationSummaryCards).exists()).toBe(true);
      expect(wrapper.findComponent(MutationFilters).exists()).toBe(true);
      expect(wrapper.findComponent(MutationAuditBanner).exists()).toBe(true);
      expect(wrapper.findComponent(MutationTable).exists()).toBe(true);
      expect(wrapper.find('nav[aria-label="Paginasi"]').text()).toContain('Menampilkan 1–1 dari 1 data');
    });

    it('renders BaseListState error and retries loading list cleanly', async () => {
      mutationsService.list.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Gagal memuat riwayat mutasi.' } }
      });

      const wrapper = mount(MutationView);
      await flushPromises();

      expect(wrapper.text()).toContain('Gagal Memuat Daftar Mutasi');
      expect(wrapper.text()).toContain('Gagal memuat riwayat mutasi.');

      mutationsService.list.mockResolvedValueOnce({
        data: mockMutationList,
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 }
      });

      const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
      await retryBtn.trigger('click');
      await flushPromises();

      expect(wrapper.find('tbody tr').text()).toContain('Gudang Utama');
      expect(toast.toasts.value[0]?.tone).toBe('success');
    });

    it('shows error + Coba Lagi when meta: { total: 20 } is incomplete and renders empty Laravel page after retry', async () => {
      mutationsService.list.mockResolvedValueOnce({
        data: mockMutationList,
        meta: { total: 20 }
      });

      const wrapper = mount(MutationView);
      await flushPromises();

      expect(wrapper.text()).toContain('Gagal Memuat Daftar Mutasi');
      expect(wrapper.text()).toContain('{ data, meta }');
      expect(wrapper.findComponent(MutationTable).exists()).toBe(false);

      const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
      expect(retryBtn).toBeTruthy();

      mutationsService.list.mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: null, to: null }
      });

      await retryBtn.trigger('click');
      await flushPromises();

      expect(wrapper.text()).not.toContain('Gagal Memuat Daftar Mutasi');
      expect(wrapper.findComponent(MutationTable).exists()).toBe(true);
      expect(wrapper.text()).toContain('Belum Ada Mutasi Barang');
    });

    it('changes per-page to 50 returning to page 1 and exports CSV with active filters', async () => {
      window.URL.createObjectURL = vi.fn().mockReturnValue('blob:csv');
      window.URL.revokeObjectURL = vi.fn();
      mutationsService.exportCsv.mockResolvedValueOnce(new Blob(['No,Tanggal\n'], { type: 'text/csv' }));

      const wrapper = mount(MutationView);
      await flushPromises();

      await wrapper.find('#filter-source').setValue('1');
      await wrapper.find('#filter-source').trigger('change');
      await flushPromises();

      await wrapper.find('#mutation-per-page').setValue('50');
      await flushPromises();

      expect(mutationsService.list).toHaveBeenLastCalledWith(
        expect.objectContaining({
          source_warehouse_id: 1,
          page: 1,
          per_page: 50
        })
      );

      const exportBtn = wrapper.findAll('button').find((b) => b.text().includes('Ekspor CSV'));
      await exportBtn.trigger('click');
      await flushPromises();

      expect(mutationsService.exportCsv).toHaveBeenCalledWith(
        expect.objectContaining({
          source_warehouse_id: 1
        })
      );
      expect(toast.toasts.value.some((t) => t.tone === 'success' && t.message.includes('dieks'))).toBe(true);
    });

    it('handles form submission error without showing success toast', async () => {
      mutationsService.create.mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Stok tidak mencukupi untuk Paracetamol',
            errors: { 'items.0.quantity': ['Stok tidak mencukupi.'] }
          }
        }
      });

      const wrapper = mount(MutationView);
      await flushPromises();

      // Open modal and submit invalid payload
      wrapper.vm.openAddModal();
      await wrapper.vm.handleFormSubmit({
        date: '2026-10-29 10:00',
        sourceWarehouseId: 1,
        targetWarehouseId: 2,
        items: [{ medicineId: 10, quantity: 999 }]
      });

      await flushPromises();

      expect(toast.toasts.value).toHaveLength(1);
      expect(toast.toasts.value[0].tone).toBe('danger');
      expect(toast.toasts.value[0].message).toContain('Stok tidak mencukupi');
      expect(wrapper.vm.formErrors).toEqual({ 'items.0.quantity': 'Stok tidak mencukupi.' });
    });

    it('locks handler against duplicate submit during in-flight POST and shows refresh warning if list refresh fails after save', async () => {
      let resolvePost;
      mutationsService.create.mockImplementationOnce(
        () =>
          new Promise((resolve) => {
            resolvePost = resolve;
          })
      );

      const wrapper = mount(MutationView, {
        global: { stubs: { teleport: true } }
      });
      await flushPromises();

      wrapper.vm.openAddModal();
      const firstSubmit = wrapper.vm.handleFormSubmit({
        date: '2026-10-29 10:00',
        sourceWarehouseId: 1,
        targetWarehouseId: 2,
        items: [{ medicineId: 10, quantity: 5 }]
      });

      // Second submit while first is in-flight must be locked
      await wrapper.vm.handleFormSubmit({
        date: '2026-10-29 10:00',
        sourceWarehouseId: 1,
        targetWarehouseId: 2,
        items: [{ medicineId: 10, quantity: 5 }]
      });
      expect(mutationsService.create).toHaveBeenCalledTimes(1);

      // POST succeeds, but post-save list refresh fails
      mutationsService.list.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Koneksi daftar terputus.' } }
      });
      resolvePost({ data: { id: 99, mutationNumber: 'MUT-202610-0099' } });
      await firstSubmit;
      await flushPromises();

      expect(wrapper.find('.refresh-alert-banner').exists()).toBe(true);
      expect(wrapper.text()).toContain('Mutasi Sudah Tersimpan, Tetapi Daftar Perlu Dimuat Ulang');
      expect(wrapper.text()).toContain('Jangan kirim ulang mutasi yang sama.');
      expect(
        toast.toasts.value.some((t) => t.title.includes('Perlu Muat Ulang') && t.message.includes('sudah tersimpan'))
      ).toBe(true);
    });

    it('displays the last selected transaction when opening two details sequentially and hides background content on print', async () => {
      const twoMutations = createMockMutations(2);
      mutationsService.list.mockResolvedValue({
        data: twoMutations,
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 2, from: 1, to: 2 }
      });

      let resolveFirstDetail;
      let resolveSecondDetail;
      mutationsService.get
        .mockImplementationOnce(
          () =>
            new Promise((resolve) => {
              resolveFirstDetail = resolve;
            })
        )
        .mockImplementationOnce(
          () =>
            new Promise((resolve) => {
              resolveSecondDetail = resolve;
            })
        );

      const wrapper = mount(MutationView, {
        global: { stubs: { teleport: true } }
      });
      await flushPromises();

      const viewBtns = wrapper.findAll('button[aria-label*="Lihat Detail"]');
      expect(viewBtns).toHaveLength(2);

      // Open detail 1 (slow), then immediately open detail 2 (fast)
      const p1 = viewBtns[0].trigger('click');
      const p2 = viewBtns[1].trigger('click');
      await flushPromises();

      resolveSecondDetail({
        data: {
          ...twoMutations[1],
          mutationNumber: 'MUT-202610-0002',
          notes: 'Detail Transaksi Kedua Terbaru',
          items: [{ id: 2, medicineName: 'Amoxicillin Kedua', quantity: 20, unit: 'Kapsul', unitPrice: 1000, subtotal: 20000 }]
        }
      });
      await flushPromises();

      // Late detail 1 resolves last -> must be ignored
      resolveFirstDetail({
        data: {
          ...twoMutations[0],
          mutationNumber: 'MUT-202610-0001',
          notes: 'Detail Transaksi Pertama Usang',
          items: [{ id: 1, medicineName: 'Paracetamol Lama', quantity: 10, unit: 'Tablet', unitPrice: 500, subtotal: 5000 }]
        }
      });
      await Promise.all([p1, p2]);
      await flushPromises();

      const detailModal = wrapper.findComponent(MutationDetailModal);
      expect(detailModal.text()).toContain('MUT-202610-0002');
      expect(detailModal.text()).toContain('Amoxicillin Kedua');
      expect(detailModal.text()).not.toContain('Paracetamol Lama');
      expect(detailModal.text()).not.toContain('Detail Transaksi Pertama Usang');

      // Main background page gets print:hidden while detail modal is open
      expect(wrapper.find('div').classes()).toContain('print:hidden');
    });
  });
});
