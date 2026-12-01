import { h } from 'vue';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import BaseField from '@/components/ui/BaseField.vue';
import GoodsIssueView from '../GoodsIssueView.vue';
import GoodsIssueTable from '../components/GoodsIssueTable.vue';
import GoodsIssueFormModal from '../components/GoodsIssueFormModal.vue';
import GoodsIssueDeleteDialog from '../components/GoodsIssueDeleteDialog.vue';
import GoodsIssueStockSelect from '../components/GoodsIssueStockSelect.vue';
import GoodsIssueDetailView from '../GoodsIssueDetailView.vue';
import { useToast } from '@/composables/core/useToast';
import { useGoodsIssues } from '@/composables/logistics/useGoodsIssues';
import goodsIssuesService from '@/services/logistics/goodsIssues.service';

vi.mock('@/services/logistics/goodsIssues.service', () => ({
  default: {
    getGoodsIssues: vi.fn(),
    getGoodsIssue: vi.fn(),
    getSummary: vi.fn(),
    getFormOptions: vi.fn(),
    getWarehouseStocks: vi.fn(),
    getAvailableStocks: vi.fn(),
    createGoodsIssue: vi.fn(),
    updateGoodsIssue: vi.fn(),
    finalizeGoodsIssue: vi.fn(),
    cancelGoodsIssue: vi.fn(),
    deleteGoodsIssue: vi.fn(),
    addItem: vi.fn(),
    updateItem: vi.fn(),
    deleteItem: vi.fn(),
    exportCsv: vi.fn()
  }
}));

const mockPush = vi.fn();
vi.mock('vue-router', () => ({
  useRouter: () => ({
    push: mockPush
  }),
  useRoute: () => ({
    params: { id: '1' }
  }),
  RouterLink: {
    template: '<a><slot /></a>'
  }
}));

describe('Goods Issue (Pengeluaran Barang) Module Tests', () => {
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
    vi.clearAllMocks();
    toast.clear();
    goodsIssuesService.getGoodsIssues.mockResolvedValue({
      data: [
        {
          id: 1,
          issue_date: '2022-12-13',
          formattedDate: '13-12-2022',
          officer_id: 1,
          officerName: 'Person 45655962',
          purpose: 'Kebutuhan Internal',
          notes: ''
        },
        {
          id: 2,
          issue_date: '2022-12-13',
          formattedDate: '13-12-2022',
          officer_id: 2,
          officerName: 'Person 13552',
          purpose: 'ya',
          notes: 'ya'
        }
      ],
      meta: {
        current_page: 1,
        per_page: 10,
        last_page: 1,
        total: 2,
        from: 1,
        to: 2
      }
    });

    goodsIssuesService.getFormOptions.mockResolvedValue({
      data: {
        warehouses: [
          { id: 1, name: 'Gudang Utama' },
          { id: 2, name: 'Apotek Rajal' }
        ],
        officers: [
          { id: 1, name: 'Person 45655962' },
          { id: 2, name: 'Person 13552' }
        ]
      }
    });

    goodsIssuesService.getWarehouseStocks.mockResolvedValue({
      data: [
        { id: 1, stock_id: 1, medicineId: 10, item_id: 10, name: 'Amoxan Drop Botol 15 ml', item_name: 'Amoxan Drop Botol 15 ml', availableStock: 100, available_stock: 100, price: 2252, selling_price: 2252, unit: 'Botol', unit_name: 'Botol', batch_number: 'B24001', item_code: 'AMX001' }
      ]
    });

    goodsIssuesService.getAvailableStocks.mockResolvedValue({
      data: [
        {
          id: 81,
          stock_id: 81,
          item_id: 17,
          medicineId: 17,
          item_code: 'DRG000047586',
          item_name: 'Vitamin C 50 mg (asam acsorbat)',
          name: 'Vitamin C 50 mg (asam acsorbat)',
          unit_name: 'Tablet',
          unit: 'Tablet',
          batch_number: '5524958',
          expiry_date: '2023-12-12',
          available_stock: 10,
          availableStock: 10,
          selling_price: 500,
          price: 500,
          warehouse_id: 3,
          warehouse_name: 'Apotek Ranap'
        }
      ]
    });

    goodsIssuesService.getGoodsIssue.mockResolvedValue({
      data: {
        id: 1,
        issue_date: '2022-12-13',
        formattedDate: '13-12-2022',
        officerName: 'Person 45655962',
        notes: '',
        purpose: '-',
        items: [
          {
            id: 101,
            medicineName: 'Amoxan Drop',
            medicineUnit: 'Botol 15 ml',
            unitPrice: 2252,
            quantity: 1,
            subtotal: 2252,
            warehouseName: 'Gudang Utama',
            warehouseId: 1
          }
        ]
      }
    });
  });

  describe('useGoodsIssues Composable', () => {
    let composable;

    beforeEach(() => {
      composable = useGoodsIssues();
    });

    it('initializes with default filters and pagination', () => {
      expect(composable.pagination.current_page).toBe(1);
      expect(composable.pagination.per_page).toBe(10);
    });

    it('fetches goods issues from service with correct parameters', async () => {
      await composable.fetchIssues();
      expect(goodsIssuesService.getGoodsIssues).toHaveBeenCalled();
      expect(composable.issues.value.length).toBe(2);
      expect(composable.issues.value[0].officerName).toBe('Person 45655962');
    });

    it('creates, updates, and deletes goods issues correctly via service', async () => {
      goodsIssuesService.createGoodsIssue.mockResolvedValueOnce({
        data: { id: 10, notes: 'Pengeluaran baru' }
      });
      goodsIssuesService.updateGoodsIssue.mockResolvedValueOnce({
        data: { id: 10, notes: 'Updated notes' }
      });
      goodsIssuesService.deleteGoodsIssue.mockResolvedValueOnce({ success: true });

      const resCreate = await composable.createIssue({ notes: 'Pengeluaran baru' });
      expect(resCreate.success).toBe(true);
      expect(goodsIssuesService.createGoodsIssue).toHaveBeenCalled();

      const resUpdate = await composable.updateIssue(10, { notes: 'Updated notes' });
      expect(resUpdate.success).toBe(true);
      expect(goodsIssuesService.updateGoodsIssue).toHaveBeenCalled();

      const resDel = await composable.deleteIssue(10);
      expect(resDel.success).toBe(true);
      expect(goodsIssuesService.deleteGoodsIssue).toHaveBeenCalledWith(10);
    });

    it('manages issue items (add, update, delete)', async () => {
      goodsIssuesService.addItem.mockResolvedValueOnce({ data: { id: 50, quantity: 2 } });
      goodsIssuesService.updateItem.mockResolvedValueOnce({ data: { id: 50, quantity: 5 } });
      goodsIssuesService.deleteItem.mockResolvedValueOnce({ success: true });

      const resAdd = await composable.addItem(1, { medicine_id: 10, quantity: 2, warehouse_id: 1 });
      expect(resAdd.success).toBe(true);
      expect(goodsIssuesService.addItem).toHaveBeenCalled();

      const resUpd = await composable.updateItem(1, 50, { quantity: 5 });
      expect(resUpd.success).toBe(true);
      expect(goodsIssuesService.updateItem).toHaveBeenCalled();

      const resDel = await composable.deleteItem(1, 50);
      expect(resDel.success).toBe(true);
      expect(goodsIssuesService.deleteItem).toHaveBeenCalled();
    });

    it('rejects missing or incomplete pagination metadata and accepts Laravel empty page with null from/to', async () => {
      // Plain array
      goodsIssuesService.getGoodsIssues.mockResolvedValueOnce([{ id: 1 }, { id: 2 }]);
      const arrayRes = await composable.fetchIssues();
      expect(arrayRes.success).toBe(false);
      expect(composable.issues.value).toEqual([]);
      expect(composable.error.value).toContain('{ data, meta }');
      expect(composable.paginationInfo.value).toMatchObject({ total: 0, last_page: 1, from: 0, to: 0 });

      // Missing meta -> must NOT fallback to issues.length / last_page = 1
      goodsIssuesService.getGoodsIssues.mockResolvedValueOnce({
        data: [{ id: 1 }, { id: 2 }, { id: 3 }]
      });
      const noMetaRes = await composable.fetchIssues();
      expect(noMetaRes.success).toBe(false);
      expect(composable.issues.value).toEqual([]);
      expect(composable.error.value).toContain('{ data, meta }');
      expect(composable.paginationInfo.value).toMatchObject({ total: 0, last_page: 1, from: 0, to: 0 });

      // Incomplete meta: only total provided -> must fail
      goodsIssuesService.getGoodsIssues.mockResolvedValueOnce({
        data: [{ id: 1 }],
        meta: { total: 20 }
      });
      const partialRes = await composable.fetchIssues();
      expect(partialRes.success).toBe(false);
      expect(composable.issues.value).toEqual([]);
      expect(composable.error.value).toContain('current_page');

      // Incomplete meta: missing from/to on non-empty rows -> must fail
      goodsIssuesService.getGoodsIssues.mockResolvedValueOnce({
        data: [{ id: 1 }],
        meta: { current_page: 1, per_page: 10, last_page: 2, total: 20 }
      });
      const missingRangeRes = await composable.fetchIssues();
      expect(missingRangeRes.success).toBe(false);
      expect(composable.issues.value).toEqual([]);
      expect(composable.error.value).toContain('from, to');

      // Valid Laravel empty page with from: null, to: null -> succeeds as empty list
      goodsIssuesService.getGoodsIssues.mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: null, to: null }
      });
      const emptyRes = await composable.fetchIssues();
      expect(emptyRes.success).toBe(true);
      expect(composable.error.value).toBeNull();
      expect(composable.issues.value).toEqual([]);
      expect(composable.paginationInfo.value).toMatchObject({
        current_page: 1,
        per_page: 10,
        last_page: 1,
        total: 0,
        from: 0,
        to: 0
      });
    });
  });

  describe('GoodsIssueTable Component', () => {
    const itemsMock = [
      {
        id: 1,
        formattedDate: '13-12-2022',
        officerName: 'Person 45655962',
        notes: '',
        purpose: 'Kebutuhan Internal'
      },
      {
        id: 2,
        formattedDate: '13-12-2022',
        officerName: 'Person 13552',
        notes: 'ya',
        purpose: 'ya'
      },
      {
        id: 3,
        formattedDate: '30-08-2022',
        officerName: 'Person 49460928',
        notes: 'test ks',
        purpose: 'test ks'
      }
    ];

    const paginationInfoMock = {
      current_page: 1,
      per_page: 10,
      last_page: 1,
      total: 3,
      from: 1,
      to: 3
    };

    it('renders exactly 5 columns matching the legacy structure: No., Tanggal, Petugas, Keperluan, Aksi', () => {
      const wrapper = mount(GoodsIssueTable, {
        props: {
          items: itemsMock,
          paginationInfo: paginationInfoMock,
          loading: false,
          search: ''
        }
      });

      const ths = wrapper.findAll('thead th');
      expect(ths.length).toBe(5);
      expect(ths[0].text()).toContain('No.');
      expect(ths[1].text()).toContain('Tanggal');
      expect(ths[2].text()).toContain('Petugas');
      expect(ths[3].text()).toContain('Keperluan');
      expect(ths[4].text()).toContain('Aksi');
    });

    it('renders row data with pagination row numbers and correct formatting', () => {
      const wrapper = mount(GoodsIssueTable, {
        props: {
          items: itemsMock,
          paginationInfo: paginationInfoMock,
          loading: false,
          search: ''
        }
      });

      const rows = wrapper.findAll('tbody tr');
      expect(rows.length).toBe(3);

      // First row
      expect(rows[0].text()).toContain('1');
      expect(rows[0].text()).toContain('13-12-2022');
      expect(rows[0].text()).toContain('Person 45655962');
      expect(rows[0].text()).toContain('-'); // Empty notes/purpose should fallback to '-'

      // Second row
      expect(rows[1].text()).toContain('2');
      expect(rows[1].text()).toContain('Person 13552');
      expect(rows[1].text()).toContain('ya');
    });

    it('renders 3 action buttons (Detail, Edit, Hapus) with accessible row labels and emits row actions', async () => {
      const wrapper = mount(GoodsIssueTable, {
        props: {
          items: itemsMock,
          paginationInfo: paginationInfoMock,
          loading: false
        }
      });

      const firstRow = wrapper.findAll('tbody tr')[0];
      const buttons = firstRow.findAll('button');
      expect(buttons.length).toBe(3);

      const btnDetail = firstRow.find('button[aria-label^="Lihat Detail Pengeluaran"]');
      const btnEdit = firstRow.find('button[aria-label^="Edit Pengeluaran"]');
      const btnDelete = firstRow.find('button[aria-label^="Hapus Pengeluaran"]');

      expect(btnDetail.attributes('aria-label')).toContain('Person 45655962');
      expect(btnEdit.attributes('aria-label')).toContain('Person 45655962');
      expect(btnDelete.attributes('aria-label')).toContain('Person 45655962');

      await btnDetail.trigger('click');
      expect(wrapper.emitted('view')).toBeTruthy();
      expect(wrapper.emitted('view')[0][0]).toEqual(itemsMock[0]);

      await btnEdit.trigger('click');
      expect(wrapper.emitted('edit')).toBeTruthy();
      expect(wrapper.emitted('edit')[0][0]).toEqual(itemsMock[0]);

      await btnDelete.trigger('click');
      expect(wrapper.emitted('delete')).toBeTruthy();
      expect(wrapper.emitted('delete')[0][0]).toEqual(itemsMock[0]);
    });

    it('renders BaseListState inside empty slot when items is empty in GoodsIssueTable', () => {
      const wrapper = mount(GoodsIssueTable, {
        props: {
          items: [],
          paginationInfo: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: 0, to: 0 },
          loading: false
        },
        slots: {
          empty: '<div class="empty-marker">Data pengeluaran barang tidak ditemukan</div>'
        }
      });

      expect(wrapper.text()).toContain('Data pengeluaran barang tidak ditemukan');
    });
  });

  describe('GoodsIssueFormModal Component', () => {
    it('renders migrated BaseModal form with Tanggal, Petugas (API options), and Keperluan fields', async () => {
      const wrapper = mountTracked(GoodsIssueFormModal, {
        props: {
          isOpen: true,
          issueToEdit: null,
          officers: [
            { id: 1, name: 'Person 45655962' },
            { id: 2, name: 'Person 13552' }
          ],
          isSubmitting: false
        },
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      expect(wrapper.text()).toContain('Tambah Pengeluaran');
      expect(wrapper.text()).toContain('Tanggal');
      expect(wrapper.text()).toContain('Petugas');
      expect(wrapper.text()).toContain('Keperluan');

      expect(wrapper.find('input#form-input-date[type="date"]').exists()).toBe(true);
      expect(wrapper.find('select#form-input-officer').exists()).toBe(true);
      expect(wrapper.find('[role="combobox"]').exists()).toBe(true);
      expect(wrapper.find('textarea#form-input-notes').exists()).toBe(true);
      expect(wrapper.find('input[type="number"]').exists()).toBe(false);

      // Select officer from API options and fill notes
      await wrapper.find('select#form-input-officer').setValue('1');
      await wrapper.find('textarea#form-input-notes').setValue('Baksos');
      await wrapper.find('form').trigger('submit.prevent');

      expect(wrapper.emitted('submit')).toBeTruthy();
      expect(wrapper.emitted('submit')[0][0].notes).toBe('Baksos');
      expect(wrapper.emitted('submit')[0][0].officer_id).toBe(1);
      expect(wrapper.emitted('submit')[0][0].officer_name).toBe('Person 45655962');
    });

    it('maps 422 errors via aria-describedby, preserves input values, and locks during isSubmitting', async () => {
      const wrapper = mountTracked(GoodsIssueFormModal, {
        props: {
          isOpen: true,
          issueToEdit: null,
          officers: [{ id: 1, name: 'Person 45655962' }],
          isSubmitting: false,
          apiErrors: {}
        },
        global: {
          stubs: { teleport: true }
        }
      });

      await wrapper.find('input#form-input-date').setValue('2026-11-30');
      await wrapper.find('select#form-input-officer').setValue('1');
      await wrapper.find('textarea#form-input-notes').setValue('Koreksi layanan');

      await wrapper.setProps({
        apiErrors: {
          issue_date: ['Tanggal pengeluaran tidak valid di server.'],
          officer_id: ['Petugas otorisasi tidak valid.'],
          notes: ['Catatan melebihi batas.']
        },
        submitError: 'Validasi gagal.'
      });

      expect(wrapper.text()).toContain('Validasi gagal.');
      expect(wrapper.text()).toContain('Tanggal pengeluaran tidak valid di server.');
      expect(wrapper.text()).toContain('Petugas otorisasi tidak valid.');
      expect(wrapper.text()).toContain('Catatan melebihi batas.');

      const dateInput = wrapper.find('input#form-input-date');
      const officerCombo = wrapper.find('[role="combobox"]');
      const notesInput = wrapper.find('textarea#form-input-notes');

      expect(dateInput.attributes('aria-describedby')).toBe('form-input-date-message');
      expect(wrapper.find('#form-input-date-message').text()).toContain('Tanggal pengeluaran tidak valid di server.');
      expect(officerCombo.attributes('aria-describedby')).toBe('form-input-officer-message');
      expect(wrapper.find('#form-input-officer-message').text()).toContain('Petugas otorisasi tidak valid.');
      expect(notesInput.attributes('aria-describedby')).toBe('form-input-notes-message');

      // Inputs must be preserved
      expect(dateInput.element.value).toBe('2026-11-30');
      expect(notesInput.element.value).toBe('Koreksi layanan');

      // Lock while submitting
      await wrapper.setProps({ isSubmitting: true });
      await flushPromises();
      expect(wrapper.find('input#form-input-date').attributes('disabled')).toBeDefined();
      expect(wrapper.find('[role="combobox"]').attributes('aria-disabled')).toBe('true');
      expect(wrapper.find('textarea#form-input-notes').attributes('disabled')).toBeDefined();
      const buttons = wrapper.findAll('button');
      expect(buttons.every((b) => b.attributes('disabled') !== undefined)).toBe(true);
    });
  });

  describe('GoodsIssueDeleteDialog Component', () => {
    it('renders BaseConfirmDialog and emits confirm', async () => {
      const wrapper = mountTracked(GoodsIssueDeleteDialog, {
        props: {
          isOpen: true,
          issue: { id: 1, formattedDate: '13-12-2022', officerName: 'Person 45655962', notes: 'Baksos' },
          isSubmitting: false
        },
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      expect(wrapper.text()).toContain('Konfirmasi Hapus Data');
      expect(wrapper.text()).toContain('Person 45655962');
      const confirmBtn = wrapper.findAll('button').find((b) => b.text().includes('Ya, Hapus'));
      await confirmBtn.trigger('click');
      expect(wrapper.emitted('confirm')).toBeTruthy();
    });
  });

  describe('GoodsIssueView Integration', () => {
    it('mounts GoodsIssueView with BasePageHeader, toolbar (10/25/50/100), BaseDataTable, BasePagination, and Tambah Pengeluaran button', async () => {
      const wrapper = mountTracked(GoodsIssueView, {
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      await flushPromises();

      expect(wrapper.text()).toContain('Logistik');
      expect(wrapper.text()).toContain('Pengeluaran Barang');

      const header = wrapper.find('header');
      const headerButtons = header.findAll('button');
      expect(headerButtons.length).toBe(1);
      expect(headerButtons[0].text()).toContain('Tambah Pengeluaran');

      const perPageSelect = wrapper.find('#goods-issue-per-page');
      expect(perPageSelect.findAll('option').map((o) => o.element.value)).toEqual(['10', '25', '50', '100']);
      expect(wrapper.find('input[type="search"]').exists()).toBe(true);
    });

    it('opens add modal on clicking Tambah Pengeluaran', async () => {
      const wrapper = mountTracked(GoodsIssueView, {
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      await flushPromises();
      const addBtn = wrapper.find('header button');
      await addBtn.trigger('click');
      expect(wrapper.findComponent(GoodsIssueFormModal).props('isOpen')).toBe(true);
    });

    it('navigates to detail page on view emit from table', async () => {
      const wrapper = mountTracked(GoodsIssueView, {
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      await flushPromises();
      const table = wrapper.findComponent(GoodsIssueTable);
      await table.vm.$emit('view', { id: 5 });
      expect(mockPush).toHaveBeenCalledWith({
        name: 'logistics.goods-issues.detail',
        params: { id: 5 }
      });
    });

    it('resets to page 1 with a single request when search or per-page changes, and ignores stale responses', async () => {
      goodsIssuesService.getGoodsIssues.mockResolvedValue({
        data: [
          { id: 1, formattedDate: '13-12-2022', officerName: 'Petugas 1', status: 'Draft', statusCode: 'draft' }
        ],
        meta: { current_page: 2, per_page: 10, last_page: 3, total: 25, from: 11, to: 20 }
      });

      const wrapper = mountTracked(GoodsIssueView, {
        global: {
          stubs: { teleport: true }
        }
      });
      await flushPromises();

      goodsIssuesService.getGoodsIssues.mockClear();

      // Typing search triggers debounce -> resets to page 1 with EXACTLY ONE request
      const searchEl = wrapper.find('input[type="search"]');
      await searchEl.setValue('Baksos');
      await new Promise((r) => setTimeout(r, 400));
      await flushPromises();

      expect(goodsIssuesService.getGoodsIssues).toHaveBeenCalledTimes(1);
      expect(goodsIssuesService.getGoodsIssues).toHaveBeenCalledWith(
        expect.objectContaining({ page: 1, search: 'Baksos' })
      );

      // Per-page change sends EXACTLY ONE request reset to page 1
      goodsIssuesService.getGoodsIssues.mockClear();
      await wrapper.find('#goods-issue-per-page').setValue('50');
      await flushPromises();

      expect(goodsIssuesService.getGoodsIssues).toHaveBeenCalledTimes(1);
      expect(goodsIssuesService.getGoodsIssues).toHaveBeenCalledWith(
        expect.objectContaining({ page: 1, per_page: 50 })
      );

      // Stale search response does not overwrite newer search response
      const composable = useGoodsIssues();
      let resolveFirst;
      let resolveSecond;
      goodsIssuesService.getGoodsIssues
        .mockImplementationOnce(() => new Promise((r) => { resolveFirst = r; }))
        .mockImplementationOnce(() => new Promise((r) => { resolveSecond = r; }));

      const firstPromise = composable.setSearch('Lama');
      const secondPromise = composable.setSearch('Baru');

      resolveSecond({
        data: [{ id: 20, officerName: 'Petugas Baru' }],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 }
      });
      await secondPromise;

      resolveFirst({
        data: [{ id: 10, officerName: 'Petugas Lama' }],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 }
      });
      const firstResult = await firstPromise;

      expect(firstResult.stale).toBe(true);
      expect(composable.issues.value.length).toBe(1);
      expect(composable.issues.value[0].officerName).toBe('Petugas Baru');
    });

    it('shows error state and Coba Lagi when meta is incomplete, then renders empty Laravel page after retry', async () => {
      goodsIssuesService.getGoodsIssues.mockResolvedValueOnce({
        data: [{ id: 1, officerName: 'Petugas Parsial' }],
        meta: { total: 20 }
      });

      const wrapper = mountTracked(GoodsIssueView, {
        global: {
          stubs: { teleport: true }
        }
      });
      await flushPromises();

      expect(wrapper.text()).toContain('Gagal Memuat Daftar Pengeluaran');
      expect(wrapper.text()).toContain('{ data, meta }');
      expect(wrapper.findComponent(GoodsIssueTable).exists()).toBe(false);

      const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
      expect(retryBtn).toBeTruthy();

      goodsIssuesService.getGoodsIssues.mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: null, to: null }
      });

      await retryBtn.trigger('click');
      await flushPromises();

      expect(wrapper.text()).not.toContain('Gagal Memuat Daftar Pengeluaran');
      expect(wrapper.findComponent(GoodsIssueTable).exists()).toBe(true);
      expect(wrapper.text()).toContain('Belum Ada Pengeluaran Barang');
    });

    it('guards double submit, keeps modal intact on 422, and opens detail only when server returns ID', async () => {
      const wrapper = mountTracked(GoodsIssueView, {
        global: {
          stubs: { teleport: true }
        }
      });
      await flushPromises();

      await wrapper.find('header button').trigger('click');
      const modal = wrapper.findComponent(GoodsIssueFormModal);
      await modal.find('input#form-input-date').setValue('2026-11-30');
      await modal.find('select#form-input-officer').setValue('1');
      await modal.find('textarea#form-input-notes').setValue('Pengeluaran uji');

      // 1. 422 error keeps modal open, displays field error, and preserves values
      goodsIssuesService.createGoodsIssue.mockRejectedValueOnce({
        response: {
          status: 422,
          data: {
            message: 'Data tidak valid.',
            errors: { notes: ['Keperluan mengandung kata terlarang.'] }
          }
        }
      });

      await modal.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(modal.props('isOpen')).toBe(true);
      expect(modal.text()).toContain('Keperluan mengandung kata terlarang.');
      expect(modal.find('textarea#form-input-notes').element.value).toBe('Pengeluaran uji');

      // 2. Concurrent double click sends only ONE create request
      let resolveCreate;
      goodsIssuesService.createGoodsIssue.mockImplementationOnce(
        () => new Promise((r) => { resolveCreate = r; })
      );

      modal.find('form').trigger('submit.prevent');
      modal.find('form').trigger('submit.prevent');
      await wrapper.vm.$nextTick();

      expect(goodsIssuesService.createGoodsIssue).toHaveBeenCalledTimes(2); // 1 failed + 1 pending

      resolveCreate({ data: { id: 88, status: 'Draft', statusCode: 'draft' } });
      await flushPromises();

      expect(modal.props('isOpen')).toBe(false);
      expect(mockPush).toHaveBeenCalledWith({
        name: 'logistics.goods-issues.detail',
        params: { id: 88 }
      });

      // Does not navigate when server returns no ID
      mockPush.mockClear();
      await wrapper.find('header button').trigger('click');
      await modal.find('select#form-input-officer').setValue('1');
      goodsIssuesService.createGoodsIssue.mockResolvedValueOnce({ data: { status: 'Draft' } });
      await modal.find('form').trigger('submit.prevent');
      await flushPromises();
      expect(mockPush).not.toHaveBeenCalled();
    });

    it('accepts 2026-11-30 and submits POST payload in both Asia/Jakarta and UTC while rejecting invalid dates', async () => {
      const procEnv = globalThis.process?.env;
      const prevTz = procEnv?.TZ;

      try {
        for (const [idx, tz] of ['Asia/Jakarta', 'UTC'].entries()) {
          if (procEnv) {
            procEnv.TZ = tz;
          }
          goodsIssuesService.createGoodsIssue.mockClear();
          mockPush.mockClear();

          const wrapper = mountTracked(GoodsIssueView, {
            global: {
              stubs: { teleport: true }
            }
          });
          await flushPromises();

          await wrapper.find('header button').trigger('click');
          const modal = wrapper.findComponent(GoodsIssueFormModal);
          await modal.find('select#form-input-officer').setValue('1');
          await modal.find('textarea#form-input-notes').setValue(`Uji ${tz}`);

          // Invalid / cleared date must show validation error and must not send POST
          await modal.find('input#form-input-date').setValue('');
          await modal.find('form').trigger('submit.prevent');
          await flushPromises();
          expect(modal.text()).toContain('Tanggal wajib diisi.');
          expect(goodsIssuesService.createGoodsIssue).not.toHaveBeenCalled();

          // Invalid calendar date loaded into form must also be rejected cleanly
          wrapper.findComponent(GoodsIssueTable).vm.$emit('edit', {
            id: 77 + idx,
            issue_date: '2026-02-30',
            officer_id: 1,
            officerName: 'Person 45655962',
            notes: `Invalid ${tz}`
          });
          await wrapper.vm.$nextTick();
          await modal.find('form').trigger('submit.prevent');
          await flushPromises();
          expect(modal.text()).toContain('Format tanggal tidak valid.');
          expect(goodsIssuesService.updateGoodsIssue).not.toHaveBeenCalled();

          // Re-open Add modal and verify 2026-11-30 passes validation and dispatches POST payload
          await wrapper.find('header button').trigger('click');
          await modal.find('select#form-input-officer').setValue('1');
          await modal.find('textarea#form-input-notes').setValue(`Uji ${tz}`);

          const createdId = 90 + idx;
          goodsIssuesService.createGoodsIssue.mockResolvedValueOnce({
            data: { id: createdId, status: 'Draft', statusCode: 'draft' }
          });

          await modal.find('input#form-input-date').setValue('2026-11-30');
          await modal.find('form').trigger('submit.prevent');
          await flushPromises();

          expect(goodsIssuesService.createGoodsIssue).toHaveBeenCalledTimes(1);
          expect(goodsIssuesService.createGoodsIssue).toHaveBeenCalledWith(
            expect.objectContaining({
              date: '2026-11-30',
              issue_date: '2026-11-30',
              officer_id: 1,
              notes: `Uji ${tz}`
            })
          );
          expect(mockPush).toHaveBeenCalledWith({
            name: 'logistics.goods-issues.detail',
            params: { id: createdId }
          });
        }
      } finally {
        if (procEnv) {
          if (prevTz === undefined) {
            delete procEnv.TZ;
          } else {
            procEnv.TZ = prevTz;
          }
        }
      }
    });
  });

  describe('GoodsIssueStockSelect Component', () => {
    it('is disabled and shows "Pilih gudang terlebih dahulu" when warehouseId is not set', () => {
      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: '',
          modelValue: ''
        }
      });

      const combobox = wrapper.get('[role="combobox"]');
      expect(combobox.attributes('placeholder')).toContain('Pilih gudang terlebih dahulu');
      expect(combobox.attributes('aria-disabled')).toBe('true');
      const box = wrapper.find('.select-box');
      expect(box.classes()).toContain('is-disabled');
      expect(wrapper.find('.dropdown-popover').exists()).toBe(false);
    });

    it('enables and shows search placeholder when warehouseId is provided', () => {
      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          modelValue: ''
        }
      });

      const combobox = wrapper.get('[role="combobox"]');
      expect(combobox.attributes('placeholder')).toContain('Cari nama atau kode sediaan...');
      expect(combobox.attributes('aria-disabled')).toBeUndefined();
      const box = wrapper.find('.select-box');
      expect(box.classes()).not.toContain('is-disabled');
      // When input is empty, dropdown remains closed and no request is sent
      expect(wrapper.find('.dropdown-popover').exists()).toBe(false);
      expect(goodsIssuesService.getAvailableStocks).not.toHaveBeenCalled();
    });

    it('does not send request and keeps dropdown closed when input is empty on click/focus', async () => {
      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          modelValue: ''
        }
      });

      await wrapper.find('.main-search-input').trigger('focus');
      await wrapper.find('.select-box').trigger('click');
      await wrapper.vm.$nextTick();

      expect(wrapper.find('.dropdown-popover').exists()).toBe(false);
      expect(goodsIssuesService.getAvailableStocks).not.toHaveBeenCalled();
    });

    it('shows hint "Ketik minimal 2 karakter" and does not send request when query has only 1 character', async () => {
      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          modelValue: ''
        }
      });

      const input = wrapper.find('.main-search-input');
      await input.setValue('V');
      await input.trigger('input');
      await wrapper.vm.$nextTick();

      expect(wrapper.find('.dropdown-popover').exists()).toBe(true);
      expect(wrapper.text()).toContain('Ketik minimal 2 karakter');
      expect(goodsIssuesService.getAvailableStocks).not.toHaveBeenCalled();
    });

    it('sends request and displays matching results when query is at least 2 characters', async () => {
      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          issueDate: '2026-10-30',
          modelValue: ''
        }
      });

      const input = wrapper.find('.main-search-input');
      await input.setValue('Vita');
      await input.trigger('input');

      // Wait debounce 350ms
      await new Promise((r) => setTimeout(r, 400));
      await wrapper.vm.$nextTick();

      expect(goodsIssuesService.getAvailableStocks).toHaveBeenCalledWith(
        3,
        expect.objectContaining({ search: 'Vita', issue_date: '2026-10-30' }),
        expect.anything()
      );

      expect(wrapper.find('.dropdown-popover').exists()).toBe(true);
      expect(wrapper.text()).toContain('Vitamin C 50 mg (asam acsorbat)');
      expect(wrapper.text()).toContain('10 Tablet');
      expect(wrapper.text()).toContain('Batch: 5524958');

      // Click option to select
      await wrapper.find('.option-item').trigger('click');
      expect(wrapper.emitted('update:modelValue')).toBeTruthy();
      expect(wrapper.emitted('update:modelValue')[0][0]).toBe(81);
      expect(wrapper.emitted('select')).toBeTruthy();
      expect(wrapper.emitted('select')[0][0].stock_id).toBe(81);
      expect(wrapper.emitted('select')[0][0].item_name).toBe('Vitamin C 50 mg (asam acsorbat)');

      // Dropdown closes after selection
      expect(wrapper.find('.dropdown-popover').exists()).toBe(false);
    });

    it('cancels previous selection and clears selectedStockId when user types again after choosing an item', async () => {
      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          modelValue: 81
        }
      });

      // Initially selected item
      wrapper.vm.selectedStockItem = {
        stock_id: 81,
        item_name: 'Vitamin C 50 mg (asam acsorbat)'
      };
      await wrapper.vm.$nextTick();

      // User starts typing again to search something else
      const input = wrapper.find('.main-search-input');
      await input.setValue('Amox');
      await input.trigger('input');

      // Must emit clear and reset modelValue immediately
      expect(wrapper.emitted('update:modelValue')).toBeTruthy();
      expect(wrapper.emitted('update:modelValue')[0][0]).toBe('');
      expect(wrapper.emitted('clear')).toBeTruthy();
      expect(wrapper.vm.selectedStockItem).toBeNull();
    });

    it('clears selection, query, and search results completely when warehouse changes', async () => {
      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          modelValue: 81
        }
      });

      wrapper.vm.selectedStockItem = { stock_id: 81, item_name: 'Vitamin C 50 mg' };
      wrapper.vm.searchQuery = 'Vita';
      wrapper.vm.options = [{ stock_id: 81, item_name: 'Vitamin C 50 mg' }];

      // Switch warehouse
      await wrapper.setProps({ warehouseId: 2, warehouseName: 'Apotek Rajal' });
      await wrapper.vm.$nextTick();

      expect(wrapper.vm.selectedStockItem).toBeNull();
      expect(wrapper.vm.searchQuery).toBe('');
      expect(wrapper.vm.options).toEqual([]);
      expect(wrapper.emitted('update:modelValue')).toBeTruthy();
      expect(wrapper.find('.dropdown-popover').exists()).toBe(false);
    });

    it('shows empty search message when search returns no results', async () => {
      goodsIssuesService.getAvailableStocks.mockResolvedValue({ data: [] });
      goodsIssuesService.getWarehouseStocks.mockResolvedValue({ data: [] });

      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          modelValue: ''
        }
      });

      const input = wrapper.find('.main-search-input');
      await input.setValue('Paracetamol');

      await new Promise((r) => setTimeout(r, 400));
      await wrapper.vm.$nextTick();

      expect(wrapper.text()).toContain('Sediaan tidak ditemukan pada gudang ini');
    });

    it('never falls back to getWarehouseStocks when getAvailableStocks fails and cancels prior request when typing continues', async () => {
      goodsIssuesService.getAvailableStocks.mockRejectedValue(new Error('Available stocks failed'));

      const wrapper = mountTracked(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          modelValue: ''
        }
      });

      const input = wrapper.find('.main-search-input');
      await input.setValue('Amox');
      await input.trigger('input');

      await new Promise((r) => setTimeout(r, 400));
      await flushPromises();

      expect(goodsIssuesService.getAvailableStocks).toHaveBeenCalledTimes(1);
      expect(goodsIssuesService.getWarehouseStocks).not.toHaveBeenCalled();
      expect(wrapper.text()).toContain('Gagal memuat sediaan. Silakan coba lagi.');
      expect(wrapper.find('button.btn-retry').exists()).toBe(true);

      // Verify prior AbortController signal gets aborted on subsequent search
      let firstSignal;
      goodsIssuesService.getAvailableStocks
        .mockImplementationOnce((_whId, _params, config) => {
          firstSignal = config.signal;
          return new Promise(() => {});
        })
        .mockResolvedValueOnce({ data: [] });

      await input.setValue('Para');
      await new Promise((r) => setTimeout(r, 400));
      expect(firstSignal.aborted).toBe(false);

      await input.setValue('Paracetamol');
      await new Promise((r) => setTimeout(r, 400));
      await flushPromises();
      expect(firstSignal.aborted).toBe(true);
    });

    it('shows error state and allows retry if request fails', async () => {
      goodsIssuesService.getAvailableStocks.mockRejectedValue(new Error('Network error'));
      goodsIssuesService.getWarehouseStocks.mockRejectedValue(new Error('Network error'));

      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          modelValue: ''
        }
      });

      const input = wrapper.find('.main-search-input');
      await input.setValue('Amox');
      await input.trigger('input');

      await new Promise((r) => setTimeout(r, 400));
      await wrapper.vm.$nextTick();

      expect(wrapper.text()).toContain('Gagal memuat sediaan. Silakan coba lagi.');
      expect(wrapper.find('button.btn-retry').exists()).toBe(true);
    });

    it('mengekspos role combobox, status buka, hubungan listbox, opsi aktif, dan label BaseField “Nama Sediaan”', async () => {
      vi.useFakeTimers();
      try {
        goodsIssuesService.getAvailableStocks.mockResolvedValueOnce({
          data: [
            {
              stock_id: 91,
              item_id: 10,
              item_name: 'Amoxicillin 500 mg Kapsul',
              item_code: 'OBT-01',
              batch_number: 'B-01',
              expiry_date: '2028-01-01',
              available_stock: 50,
              unit_name: 'Box'
            },
            {
              stock_id: 92,
              item_id: 11,
              item_name: 'Amoxan Drop 100 mg',
              item_code: 'OBT-02',
              batch_number: 'B-02',
              expiry_date: '2028-06-01',
              available_stock: 20,
              unit_name: 'Botol'
            }
          ]
        });

        const wrapper = mount(BaseField, {
          props: {
            id: 'detail-input-medicine',
            label: 'Nama Sediaan',
            required: true
          },
          slots: {
            default: (field) =>
              h(GoodsIssueStockSelect, {
                id: field.id,
                warehouseId: 1,
                warehouseName: 'Gudang Utama',
                issueDate: '2026-11-30',
                modelValue: '',
                ariaLabelledby: field['aria-labelledby'],
                ariaDescribedby: field['aria-describedby']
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
        const controlsId = combobox.attributes('aria-controls');
        expect(controlsId).toBeTruthy();

        await combobox.setValue('amo');
        await combobox.trigger('input');
        vi.advanceTimersByTime(400);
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
        const stockSelect = wrapper.findComponent(GoodsIssueStockSelect);
        expect(stockSelect.emitted('select')?.[0]?.[0]?.stock_id).toBe(92);
      } finally {
        vi.useRealTimers();
      }
    });

    it('menolak respons non-kontrak (array polos / data.data) sebagai error dan mendukung coba lagi', async () => {
      goodsIssuesService.getAvailableStocks
        .mockResolvedValueOnce([{ stock_id: 1, item_name: 'Array Polos' }])
        .mockResolvedValueOnce({ data: { data: [{ stock_id: 2, item_name: 'Nested Data' }] } })
        .mockResolvedValueOnce({
          data: [
            {
              stock_id: 81,
              item_id: 17,
              item_name: 'Vitamin C 50 mg',
              item_code: 'VIT-C',
              batch_number: 'B-81',
              expiry_date: '2028-02-01',
              available_stock: 15,
              unit_name: 'Tablet'
            }
          ]
        });

      const wrapper = mount(GoodsIssueStockSelect, {
        props: {
          warehouseId: 3,
          warehouseName: 'Apotek Ranap',
          issueDate: '2026-11-30',
          modelValue: ''
        }
      });

      const combobox = wrapper.get('[role="combobox"]');
      await combobox.setValue('vit');
      await combobox.trigger('input');
      await new Promise((r) => setTimeout(r, 400));
      await flushPromises();

      expect(wrapper.text()).toContain('Gagal memuat sediaan. Silakan coba lagi.');
      expect(wrapper.text()).not.toContain('Sediaan tidak ditemukan pada gudang ini');
      expect(wrapper.find('button.btn-retry').exists()).toBe(true);

      await wrapper.find('button.btn-retry').trigger('click');
      await flushPromises();
      expect(wrapper.text()).toContain('Gagal memuat sediaan. Silakan coba lagi.');
      expect(wrapper.find('button.btn-retry').exists()).toBe(true);

      await wrapper.find('button.btn-retry').trigger('click');
      await flushPromises();
      expect(wrapper.text()).not.toContain('Gagal memuat sediaan. Silakan coba lagi.');
      expect(wrapper.text()).toContain('Vitamin C 50 mg');
    });

    it('mengabaikan respons pencarian lama yang datang terlambat setelah query diperbarui', async () => {
      vi.useFakeTimers();
      try {
        let resolveFirst;
        const firstPromise = new Promise((resolve) => {
          resolveFirst = resolve;
        });

        goodsIssuesService.getAvailableStocks
          .mockReturnValueOnce(firstPromise)
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 95,
                item_id: 20,
                item_name: 'Paracetamol 500 mg Tablet',
                item_code: 'PCT-500',
                batch_number: 'B-95',
                expiry_date: '2028-04-01',
                available_stock: 30,
                unit_name: 'Tablet'
              }
            ]
          });

        const wrapper = mount(GoodsIssueStockSelect, {
          props: {
            warehouseId: 3,
            warehouseName: 'Apotek Ranap',
            issueDate: '2026-11-30',
            modelValue: ''
          }
        });

        const combobox = wrapper.get('[role="combobox"]');
        await combobox.setValue('amo');
        await combobox.trigger('input');
        vi.advanceTimersByTime(400);
        await flushPromises();

        await combobox.setValue('par');
        await combobox.trigger('input');
        vi.advanceTimersByTime(400);
        await flushPromises();

        expect(wrapper.text()).toContain('Paracetamol 500 mg Tablet');

        resolveFirst({
          data: [
            {
              stock_id: 90,
              item_id: 19,
              item_name: 'Amoxicillin Lama',
              item_code: 'AMX-01',
              batch_number: 'B-90',
              expiry_date: '2028-01-01',
              available_stock: 10,
              unit_name: 'Kapsul'
            }
          ]
        });
        await flushPromises();

        expect(wrapper.text()).toContain('Paracetamol 500 mg Tablet');
        expect(wrapper.text()).not.toContain('Amoxicillin Lama');
      } finally {
        vi.useRealTimers();
      }
    });

    it('mendukung navigasi ArrowUp, ArrowDown, Escape, dan Enter pada opsi stok', async () => {
      vi.useFakeTimers();
      try {
        goodsIssuesService.getAvailableStocks.mockResolvedValueOnce({
          data: [
            {
              stock_id: 91,
              item_id: 10,
              item_name: 'Amoxicillin 500 mg Kapsul',
              item_code: 'OBT-01',
              batch_number: 'B-01',
              expiry_date: '2028-01-01',
              available_stock: 50,
              unit_name: 'Box'
            },
            {
              stock_id: 92,
              item_id: 11,
              item_name: 'Amoxan Drop 100 mg',
              item_code: 'OBT-02',
              batch_number: 'B-02',
              expiry_date: '2028-06-01',
              available_stock: 20,
              unit_name: 'Botol'
            }
          ]
        });

        const wrapper = mount(BaseField, {
          props: {
            id: 'detail-input-medicine',
            label: 'Nama Sediaan',
            required: true
          },
          slots: {
            default: (field) =>
              h(GoodsIssueStockSelect, {
                id: field.id,
                warehouseId: 1,
                warehouseName: 'Gudang Utama',
                issueDate: '2026-11-30',
                modelValue: '',
                ariaLabelledby: field['aria-labelledby'],
                ariaDescribedby: field['aria-describedby']
              })
          }
        });

        const label = wrapper
          .findAll('label')
          .find((node) => node.text().replace('*', '').trim() === 'Nama Sediaan');
        const combobox = wrapper.get(`[role="combobox"][aria-labelledby="${label.attributes('id')}"]`);

        await combobox.setValue('amo');
        await combobox.trigger('input');
        vi.advanceTimersByTime(400);
        await flushPromises();

        const controlsId = combobox.attributes('aria-controls');
        const options = wrapper.get(`#${controlsId}[role="listbox"]`).findAll('[role="option"]');

        await combobox.trigger('keydown', { key: 'ArrowDown' });
        expect(combobox.attributes('aria-activedescendant')).toBe(options[1].attributes('id'));

        await combobox.trigger('keydown', { key: 'ArrowUp' });
        expect(combobox.attributes('aria-activedescendant')).toBe(options[0].attributes('id'));

        await combobox.trigger('keydown', { key: 'Escape' });
        expect(combobox.attributes('aria-expanded')).toBe('false');
        expect(combobox.attributes('aria-activedescendant')).toBeUndefined();

        await combobox.trigger('keydown', { key: 'ArrowDown' });
        expect(combobox.attributes('aria-expanded')).toBe('true');

        await combobox.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(wrapper.findComponent(GoodsIssueStockSelect).emitted('select')?.[0]?.[0]?.stock_id).toBe(91);
      } finally {
        vi.useRealTimers();
      }
    });

    it('mengosongkan hasil lama saat kata diubah dan mencegah Enter memilih stok lama sebelum pencarian baru selesai', async () => {
      vi.useFakeTimers();
      try {
        goodsIssuesService.getAvailableStocks
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 91,
                item_id: 10,
                item_name: 'Amoxicillin 500 mg Kapsul',
                item_code: 'OBT-01',
                batch_number: 'B-01',
                expiry_date: '2028-01-01',
                available_stock: 50,
                unit_name: 'Box'
              }
            ]
          })
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 95,
                item_id: 20,
                item_name: 'Paracetamol 500 mg Tablet',
                item_code: 'PCT-01',
                batch_number: 'P-01',
                expiry_date: '2028-05-01',
                available_stock: 30,
                unit_name: 'Strip'
              },
              {
                stock_id: 96,
                item_id: 21,
                item_name: 'Paracetamol Sirup 120 mg',
                item_code: 'PCT-02',
                batch_number: 'P-02',
                expiry_date: '2028-06-01',
                available_stock: 15,
                unit_name: 'Botol'
              }
            ]
          });

        const formSubmitSpy = vi.fn();
        const wrapper = mount({
          components: { GoodsIssueStockSelect },
          setup() {
            return { formSubmitSpy };
          },
          template: `
            <form @submit.prevent="formSubmitSpy">
              <GoodsIssueStockSelect
                :warehouse-id="3"
                warehouse-name="Apotek Ranap"
                issue-date="2026-11-30"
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

        const stockSelect = wrapper.findComponent(GoodsIssueStockSelect);
        const combobox = wrapper.get('[role="combobox"]');

        await combobox.setValue('amo');
        vi.advanceTimersByTime(400);
        await flushPromises();
        expect(wrapper.text()).toContain('Amoxicillin 500 mg Kapsul');
        expect(combobox.attributes('aria-activedescendant')).toBeTruthy();

        // Ubah kata pencarian -> hasil lama dan opsi aktif wajib langsung hilang
        await combobox.setValue('par');
        expect(stockSelect.vm.options).toEqual([]);
        expect(combobox.attributes('aria-activedescendant')).toBeUndefined();
        expect(wrapper.findAll('[role="option"]')).toHaveLength(0);

        // Tekan Enter sebelum timer pencarian baru berjalan -> tidak boleh memilih opsi awal atau submit form
        await combobox.trigger('keydown', { key: 'Enter' });
        expect(enterDefaultPrevented).toBe(true);
        expect(stockSelect.emitted('select')).toBeUndefined();
        expect(formSubmitSpy).not.toHaveBeenCalled();

        // Selesaikan pencarian baru -> gunakan ArrowDown lalu Enter untuk memilih hasil terbaru
        vi.advanceTimersByTime(400);
        await flushPromises();
        const latestOptions = wrapper.findAll('[role="option"]');
        expect(latestOptions).toHaveLength(2);
        await combobox.trigger('keydown', { key: 'ArrowDown' });
        expect(combobox.attributes('aria-activedescendant')).toBe(latestOptions[1].attributes('id'));
        await combobox.trigger('keydown', { key: 'Enter' });

        expect(stockSelect.emitted('select')).toHaveLength(1);
        expect(stockSelect.emitted('select')[0][0].stock_id).toBe(96);
      } finally {
        vi.useRealTimers();
      }
    });

    it('menahan respons awal, membatalkannya saat kata diubah, dan mengabaikan resolusi lama sebelum permintaan baru dikirim', async () => {
      vi.useFakeTimers();
      try {
        goodsIssuesService.getAvailableStocks.mockReset();
        let resolveFirst;
        let firstSignal;
        const firstPromise = new Promise((resolve) => {
          resolveFirst = resolve;
        });

        goodsIssuesService.getAvailableStocks
          .mockImplementationOnce((_whId, _params, config) => {
            firstSignal = config.signal;
            return firstPromise;
          })
          .mockResolvedValueOnce({
            data: [
              {
                stock_id: 97,
                item_id: 22,
                item_name: 'Paracetamol Forte 650 mg',
                item_code: 'PCT-03',
                batch_number: 'P-03',
                expiry_date: '2028-07-01',
                available_stock: 40,
                unit_name: 'Strip'
              }
            ]
          });

        const wrapper = mount(GoodsIssueStockSelect, {
          props: {
            warehouseId: 3,
            warehouseName: 'Apotek Ranap',
            issueDate: '2026-11-30',
            modelValue: ''
          }
        });

        const combobox = wrapper.get('[role="combobox"]');
        await combobox.setValue('amo');
        vi.advanceTimersByTime(400);
        expect(goodsIssuesService.getAvailableStocks).toHaveBeenCalledTimes(1);
        expect(firstSignal.aborted).toBe(false);

        // Ubah kata sebelum respons awal selesai -> permintaan awal langsung dibatalkan/kedaluwarsa
        await combobox.setValue('par');
        expect(firstSignal.aborted).toBe(true);
        expect(goodsIssuesService.getAvailableStocks).toHaveBeenCalledTimes(1);

        // Selesaikan respons lama SEBELUM timer permintaan baru berjalan
        resolveFirst({
          data: [
            {
              stock_id: 91,
              item_id: 10,
              item_name: 'Amoxicillin Terlambat',
              item_code: 'OBT-01',
              batch_number: 'B-01',
              expiry_date: '2028-01-01',
              available_stock: 50,
              unit_name: 'Box'
            }
          ]
        });
        await flushPromises();

        expect(wrapper.vm.options).toEqual([]);
        expect(wrapper.text()).not.toContain('Amoxicillin Terlambat');

        // Permintaan baru berjalan setelah debounce -> hasil terbaru tampil dan dapat dipilih
        vi.advanceTimersByTime(400);
        await flushPromises();
        expect(goodsIssuesService.getAvailableStocks).toHaveBeenCalledTimes(2);
        expect(wrapper.text()).toContain('Paracetamol Forte 650 mg');
        await combobox.trigger('keydown', { key: 'Enter' });
        expect(wrapper.emitted('select')?.[0]?.[0]?.stock_id).toBe(97);
      } finally {
        vi.useRealTimers();
      }
    });
  });

  describe('GoodsIssueDetailView Component', () => {
    it('renders INFO, FORM DETAIL, and DETAIL LIST DATA cards matching Penjualan Bebas design', async () => {
      const wrapper = mount(GoodsIssueDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: {
              template: '<a><slot /></a>'
            }
          }
        }
      });

      // Wait for data load
      await new Promise((r) => setTimeout(r, 20));

      expect(wrapper.text()).toContain('Data Detail Pengeluaran');
      expect(wrapper.text()).toContain('INFO');
      expect(wrapper.text()).toContain('FORM DETAIL');
      expect(wrapper.text()).toContain('DETAIL LIST DATA');

      // Info Pengeluaran fields
      expect(wrapper.text()).toContain('Tanggal');
      expect(wrapper.text()).toContain('Petugas');
      expect(wrapper.text()).toContain('Keperluan');

      // Form Pengeluaran fields
      expect(wrapper.text()).toContain('Nama Sediaan');
      expect(wrapper.text()).toContain('Gudang');
      expect(wrapper.text()).toContain('Jumlah');

      // Detail table columns & totals
      expect(wrapper.text()).toContain('Amoxan Drop');
      expect(wrapper.text()).toContain('Rp 2.252');
      expect(wrapper.text()).toContain('Total :');
      expect(wrapper.text()).toContain('Tutup');
      expect(wrapper.text()).toContain('Print Bukti Pengeluaran');
    });

    it('toggles collapse on clicking btn-collapse in FORM DETAIL header', async () => {
      const wrapper = mount(GoodsIssueDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: {
              template: '<a><slot /></a>'
            }
          }
        }
      });

      await new Promise((r) => setTimeout(r, 20));

      const collapseBtn = wrapper.find('.form-card-header .btn-collapse');
      expect(collapseBtn.exists()).toBe(true);
      expect(wrapper.vm.isFormCollapsed).toBe(false);

      await collapseBtn.trigger('click');
      expect(wrapper.vm.isFormCollapsed).toBe(true);

      await collapseBtn.trigger('click');
      expect(wrapper.vm.isFormCollapsed).toBe(false);
    });

    it('disables Jumlah field and Simpan button before medicine is selected, and validates quantity limit', async () => {
      const wrapper = mount(GoodsIssueDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: {
              template: '<a><slot /></a>'
            }
          }
        }
      });

      await new Promise((r) => setTimeout(r, 20));

      const qtyInput = wrapper.find('#detail-input-qty');
      const saveBtn = wrapper.find('.form-actions-row button.btn-save-blue');

      // Initially no medicine is selected: Jumlah and Simpan button must be disabled
      expect(qtyInput.attributes('disabled')).toBeDefined();
      expect(saveBtn.attributes('disabled')).toBeDefined();

      // Simulate stock selection
      const stockSelect = wrapper.findComponent(GoodsIssueStockSelect);
      stockSelect.vm.$emit('select', {
        id: 81,
        stock_id: 81,
        medicine_id: 17,
        item_name: 'Vitamin C 50 mg',
        available_stock: 10,
        unit_name: 'Tablet',
        selling_price: 500,
        batch_number: 'BATCH-81'
      });
      await wrapper.vm.$nextTick();

      // Now Jumlah input and Simpan button are enabled
      expect(qtyInput.attributes('disabled')).toBeUndefined();
      expect(saveBtn.attributes('disabled')).toBeUndefined();
      expect(wrapper.text()).toContain('Stok tersedia: 10 Tablet');

      // If quantity exceeds available stock (10)
      wrapper.vm.formDetail.quantity = 15;
      await wrapper.vm.$nextTick();

      expect(wrapper.text()).toContain('Jumlah melebihi stok (Maks. 10 Tablet)');
      expect(saveBtn.attributes('disabled')).toBeDefined();
    });

    it('does not fabricate fallback warehouses when form-options fails and supports retry', async () => {
      goodsIssuesService.getFormOptions.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Gagal memuat gudang dari server.' } }
      });

      const wrapper = mountTracked(GoodsIssueDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: { template: '<a><slot /></a>' }
          }
        }
      });

      await flushPromises();

      expect(wrapper.text()).toContain('Gagal memuat gudang dari server.');
      expect(wrapper.text()).not.toContain('Apotek IGD');
      const whSelect = wrapper.find('#detail-input-warehouse');
      expect(whSelect.attributes('disabled')).toBeDefined();

      // Retry loads real API warehouses
      goodsIssuesService.getFormOptions.mockResolvedValueOnce({
        data: {
          warehouses: [{ id: 9, name: 'Gudang Farmasi Pusat Real' }],
          officers: [{ id: 1, name: 'Person 45655962' }]
        }
      });

      const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
      await retryBtn.trigger('click');
      await flushPromises();

      expect(whSelect.attributes('disabled')).toBeUndefined();
      expect(wrapper.text()).toContain('Gudang Farmasi Pusat Real');
    });

    it('updates item quantity, subtotal, stock balance, reports write success vs reload failure separately, and prints proof cleanly', async () => {
      const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {});

      const initialDoc = {
        id: 1,
        issueNumber: 'OUT-202611-0001',
        issue_date: '2026-11-30',
        formattedDate: '30-11-2026',
        officerName: 'Petugas Detail',
        notes: 'Distribusi IGD',
        status: 'Draft',
        statusCode: 'draft',
        items: [
          {
            id: 101,
            medicineName: 'Amoxan Drop',
            unit: 'Botol',
            unitPrice: 2000,
            quantity: 1,
            subtotal: 2000,
            warehouseName: 'Gudang Utama'
          }
        ]
      };

      const afterAddDoc = {
        ...initialDoc,
        items: [
          ...initialDoc.items,
          {
            id: 102,
            medicineName: 'Vitamin C 50 mg',
            unit: 'Tablet',
            unitPrice: 500,
            quantity: 4,
            subtotal: 2000,
            warehouseName: 'Gudang Utama'
          }
        ]
      };

      const afterEditDoc = {
        ...initialDoc,
        items: [
          initialDoc.items[0],
          {
            id: 102,
            medicineName: 'Vitamin C 50 mg',
            unit: 'Tablet',
            unitPrice: 500,
            quantity: 6,
            subtotal: 3000,
            warehouseName: 'Gudang Utama'
          }
        ]
      };

      goodsIssuesService.getGoodsIssue.mockResolvedValueOnce({ data: initialDoc });

      const wrapper = mountTracked(GoodsIssueDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: { template: '<a><slot /></a>' }
          }
        }
      });

      await flushPromises();

      // 1. Add item -> succeeds, then reload succeeds -> updates subtotal & refreshes available stocks
      const stockSelect = wrapper.findComponent(GoodsIssueStockSelect);
      stockSelect.vm.$emit('select', {
        id: 81,
        stock_id: 81,
        medicine_id: 17,
        item_name: 'Vitamin C 50 mg',
        available_stock: 10,
        unit_name: 'Tablet',
        selling_price: 500,
        batch_number: 'BATCH-81'
      });
      await wrapper.vm.$nextTick();
      await wrapper.find('#detail-input-qty').setValue(4);

      goodsIssuesService.addItem.mockResolvedValueOnce({
        data: afterAddDoc.items[1]
      });
      goodsIssuesService.getGoodsIssue.mockResolvedValueOnce({ data: afterAddDoc });
      goodsIssuesService.getAvailableStocks.mockResolvedValueOnce({
        data: [{ id: 81, stock_id: 81, item_id: 17, item_name: 'Vitamin C 50 mg', available_stock: 6 }]
      });

      await wrapper.find('form').trigger('submit.prevent');
      await flushPromises();

      expect(goodsIssuesService.addItem).toHaveBeenCalledWith(
        1,
        expect.objectContaining({
          warehouse_id: 1,
          warehouse_stock_id: 81,
          stock_id: 81,
          medicine_id: 17,
          quantity: 4
        })
      );
      expect(wrapper.text()).toContain('Vitamin C 50 mg');
      expect(wrapper.text()).toContain('Rp 4.000');

      // 2. Edit item succeeds, BUT reload fails -> reports write success AND reload error separately!
      const editBtn = wrapper.findAll('button[aria-label^="Edit Jumlah"]')[1];
      await editBtn.trigger('click');
      await wrapper.vm.$nextTick();

      await wrapper.find('#edit-item-quantity').setValue(6);
      goodsIssuesService.updateItem.mockResolvedValueOnce({
        data: afterEditDoc.items[1]
      });
      goodsIssuesService.getGoodsIssue.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Reload detail gagal sementara.' } }
      });

      const saveEditBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Perubahan'));
      await saveEditBtn.trigger('click');
      await flushPromises();

      // Local updated item subtotal & total reflected immediately + BOTH save toast & reload error shown separately
      expect(wrapper.text()).toContain('Rp 5.000');
      expect(toastMessages()).toContain('Jumlah sediaan berhasil diperbarui.');
      expect(toastMessages()).toContain('Reload detail gagal sementara.');
      expect(wrapper.text()).toContain('Perubahan Sudah Tersimpan, Tetapi Gagal Menyegarkan Data.');

      // 3. Delete item succeeds
      const deleteBtn = wrapper.findAll('button[aria-label^="Hapus Sediaan"]')[1];
      await deleteBtn.trigger('click');
      await wrapper.vm.$nextTick();

      goodsIssuesService.deleteItem.mockResolvedValueOnce({ success: true });
      goodsIssuesService.getGoodsIssue.mockResolvedValueOnce({ data: initialDoc });

      const confirmDelBtn = wrapper.findAll('button').find((b) => b.text().includes('Ya, Hapus'));
      await confirmDelBtn.trigger('click');
      await flushPromises();

      expect(goodsIssuesService.deleteItem).toHaveBeenCalledWith(1, 102);
      expect(wrapper.text()).toContain('Rp 2.000');

      // 4. Print receipt invokes window.print, renders ALL items even beyond page size 10, and keeps print:hidden controls
      await wrapper.find('.btn-print-nota').trigger('click');
      expect(printSpy).toHaveBeenCalledTimes(1);
      expect(wrapper.text()).toContain('BUKTI PENGELUARAN BARANG');
      expect(wrapper.find('.print\\:hidden').exists()).toBe(true);
      wrapper.unmount();

      const twelveItems = Array.from({ length: 12 }, (_, idx) => ({
        id: 200 + idx,
        medicineName: `Obat Cetak ${idx + 1}`,
        unit: 'Tablet',
        unitPrice: 1000,
        quantity: 1,
        subtotal: 1000,
        warehouseName: 'Gudang Utama'
      }));
      goodsIssuesService.getGoodsIssue.mockResolvedValueOnce({
        data: { ...initialDoc, items: twelveItems }
      });
      const printWrapper = mountTracked(GoodsIssueDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: { template: '<a><slot /></a>' }
          }
        }
      });
      await flushPromises();

      // Screen page 1 shows 10 rows
      expect(printWrapper.findAll('tbody tr').length).toBe(10);

      let rowsDuringPrint = 0;
      printSpy.mockImplementation(() => {
        rowsDuringPrint = printWrapper.findAll('tbody tr').length;
      });

      await printWrapper.find('.btn-print-nota').trigger('click');
      await flushPromises();

      expect(rowsDuringPrint).toBe(12);
      expect(printWrapper.findAll('tbody tr').length).toBe(10);

      printSpy.mockRestore();
    });
  });

  describe('GoodsIssue Date Formatting via dateFormatters (FE-REF-03B.1)', () => {
    it('formats YYYY-MM-DD, SQL datetime, DD-MM-YYYY passthrough, and null/invalid cleanly', () => {
      const { formatDateIndo } = useGoodsIssues();

      expect(formatDateIndo('2026-09-12')).toBe('12-09-2026');
      expect(formatDateIndo('2025-12-31')).toBe('31-12-2025');
      expect(formatDateIndo('2026-01-01')).toBe('01-01-2026');
      expect(formatDateIndo('2026-11-20 09:15:00')).toBe('20-11-2026');
      expect(formatDateIndo('12-09-2026')).toBe('12-09-2026');
      expect(formatDateIndo(null)).toBe('-');
      expect(formatDateIndo(undefined)).toBe('-');
      expect(formatDateIndo('')).toBe('-');
      expect(formatDateIndo('2026-02-30')).toBe('2026-02-30');
      expect(formatDateIndo('invalid')).toBe('invalid');
    });

    it('renders DD-MM-YYYY consistently in GoodsIssueTable across date-only and passthrough rows', () => {
      const wrapper = mount(GoodsIssueTable, {
        props: {
          items: [
            { id: 1, issue_date: '2026-01-01', officer_name: 'Petugas A', purpose: 'Unit IGD' },
            { id: 2, issue_date: '12-09-2026', officer_name: 'Petugas B', purpose: 'Poli Gigi' }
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

  describe('GoodsIssue Status Alignment, Finalize, and Cancel Flows', () => {
    it('creates header-only document as Draft and supports finalizeIssue and cancelIssue in useGoodsIssues', async () => {
      const composable = useGoodsIssues();
      goodsIssuesService.createGoodsIssue.mockResolvedValueOnce({
        data: { id: 99, status: 'Draft', statusCode: 'draft' }
      });
      goodsIssuesService.finalizeGoodsIssue.mockResolvedValueOnce({
        data: { id: 99, status: 'Selesai', statusCode: 'completed' }
      });
      goodsIssuesService.cancelGoodsIssue.mockResolvedValueOnce({
        data: { id: 99, status: 'Dibatalkan', statusCode: 'cancelled' }
      });

      await composable.createIssue({ notes: 'Draft Baru' });
      expect(goodsIssuesService.createGoodsIssue).toHaveBeenCalledWith(
        expect.objectContaining({ is_draft: true, isDraft: true })
      );

      const finalizeRes = await composable.finalizeIssue(99);
      expect(finalizeRes.success).toBe(true);
      expect(goodsIssuesService.finalizeGoodsIssue).toHaveBeenCalledWith(99);

      const cancelRes = await composable.cancelIssue(99, 'Salah input');
      expect(cancelRes.success).toBe(true);
      expect(goodsIssuesService.cancelGoodsIssue).toHaveBeenCalledWith(99, 'Salah input');
    });

    it('renders status badges and aligns table action buttons per document status', async () => {
      const wrapper = mount(GoodsIssueTable, {
        props: {
          items: [
            { id: 1, formattedDate: '10-11-2026', officerName: 'Petugas Draft', purpose: 'Draft', status: 'Draft', statusCode: 'draft' },
            { id: 2, formattedDate: '10-11-2026', officerName: 'Petugas Selesai', purpose: 'Selesai', status: 'Selesai', statusCode: 'completed' },
            { id: 3, formattedDate: '10-11-2026', officerName: 'Petugas Batal', purpose: 'Batal', status: 'Dibatalkan', statusCode: 'cancelled' }
          ],
          paginationInfo: { current_page: 1, per_page: 10, last_page: 1, total: 3, from: 1, to: 3 },
          loading: false,
          search: ''
        }
      });

      const rows = wrapper.findAll('tbody tr');
      expect(rows.length).toBe(3);

      // Draft row: Detail, Edit, Hapus
      expect(rows[0].text()).toContain('Draft');
      expect(rows[0].find('button[aria-label^="Lihat Detail Pengeluaran"]').exists()).toBe(true);
      expect(rows[0].find('button[aria-label^="Edit Pengeluaran"]').exists()).toBe(true);
      expect(rows[0].find('button[aria-label^="Hapus Pengeluaran"]').exists()).toBe(true);
      expect(rows[0].find('button[aria-label^="Batalkan Pengeluaran"]').exists()).toBe(false);

      // Selesai row: Detail, Batalkan (no Edit/Hapus)
      expect(rows[1].text()).toContain('Selesai');
      expect(rows[1].find('button[aria-label^="Lihat Detail Pengeluaran"]').exists()).toBe(true);
      expect(rows[1].find('button[aria-label^="Batalkan Pengeluaran"]').exists()).toBe(true);
      expect(rows[1].find('button[aria-label^="Edit Pengeluaran"]').exists()).toBe(false);
      expect(rows[1].find('button[aria-label^="Hapus Pengeluaran"]').exists()).toBe(false);

      await rows[1].find('button[aria-label^="Batalkan Pengeluaran"]').trigger('click');
      expect(wrapper.emitted('cancel')).toBeTruthy();
      expect(wrapper.emitted('cancel')[0][0].id).toBe(2);

      // Dibatalkan row: Detail only
      expect(rows[2].text()).toContain('Dibatalkan');
      expect(rows[2].find('button[aria-label^="Lihat Detail Pengeluaran"]').exists()).toBe(true);
      expect(rows[2].find('button[aria-label^="Edit Pengeluaran"]').exists()).toBe(false);
      expect(rows[2].find('button[aria-label^="Hapus Pengeluaran"]').exists()).toBe(false);
      expect(rows[2].find('button[aria-label^="Batalkan Pengeluaran"]').exists()).toBe(false);
    });

    it('shows error toast and retry state when refresh fails, and handles cancel flow in GoodsIssueView', async () => {
      const wrapper = mountTracked(GoodsIssueView, {
        global: {
          stubs: {
            teleport: true
          }
        }
      });

      await flushPromises();

      goodsIssuesService.getGoodsIssues.mockRejectedValueOnce({
        response: { status: 500, data: { message: 'Server gagal merespons.' } }
      });
      const refreshBtn = wrapper.find('button[aria-label="Segarkan daftar pengeluaran"]');
      await refreshBtn.trigger('click');
      await flushPromises();

      expect(toastMessages()).toContain('Server gagal merespons.');
      expect(toastMessages()).not.toContain('Data pengeluaran barang berhasil disegarkan.');
      expect(wrapper.text()).toContain('Gagal Memuat Daftar Pengeluaran');

      // Clicking "Coba Lagi" recovers the table
      const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi'));
      expect(retryBtn).toBeTruthy();
      await retryBtn.trigger('click');
      await flushPromises();
      expect(wrapper.findComponent(GoodsIssueTable).exists()).toBe(true);

      // Open cancel dialog on Selesai row -> fails first (dialog stays open), then succeeds
      const completedRow = {
        id: 2,
        formattedDate: '10-11-2026',
        officerName: 'Petugas Selesai',
        purpose: 'Internal',
        status: 'Selesai',
        statusCode: 'completed'
      };
      wrapper.findComponent(GoodsIssueTable).vm.$emit('cancel', completedRow);
      await wrapper.vm.$nextTick();

      expect(wrapper.text()).toContain('Batalkan Pengeluaran Barang');
      goodsIssuesService.cancelGoodsIssue.mockRejectedValueOnce({
        response: { status: 403, data: { message: 'Sudah dibatalkan' } }
      });

      await wrapper.find('textarea').setValue('Koreksi input');
      const confirmCancelBtn = wrapper.findAll('button').find((b) => b.text().includes('Ya, Batalkan'));
      await confirmCancelBtn.trigger('click');
      await flushPromises();

      expect(wrapper.text()).toContain('Sudah dibatalkan');
      expect(wrapper.text()).toContain('Batalkan Pengeluaran Barang');

      goodsIssuesService.cancelGoodsIssue.mockResolvedValueOnce({
        data: { ...completedRow, status: 'Dibatalkan', statusCode: 'cancelled' }
      });
      await wrapper.findAll('button').find((b) => b.text().includes('Ya, Batalkan')).trigger('click');
      await flushPromises();

      expect(goodsIssuesService.cancelGoodsIssue).toHaveBeenLastCalledWith(2, 'Koreksi input');
      expect(toastMessages()).toContain('Dokumen pengeluaran berhasil dibatalkan.');
    });

    it('enables Finalize/Cancel on Draft detail, locks completed detail except Cancel/Print, and locks cancelled detail', async () => {
      // 1. Draft with items -> Finalize -> Selesai
      goodsIssuesService.getGoodsIssue.mockResolvedValueOnce({
        data: {
          id: 1,
          issue_date: '2026-11-10',
          formattedDate: '10-11-2026',
          officerName: 'Petugas Draft',
          notes: 'Draft siap finalisasi',
          status: 'Draft',
          statusCode: 'draft',
          items: [
            {
              id: 101,
              medicineName: 'Amoxan Drop',
              unit: 'Botol',
              unitPrice: 2252,
              quantity: 1,
              subtotal: 2252,
              warehouseName: 'Gudang Utama'
            }
          ]
        }
      });

      const wrapper = mount(GoodsIssueDetailView, {
        global: {
          stubs: {
            teleport: true,
            RouterLink: { template: '<a><slot /></a>' }
          }
        }
      });

      await flushPromises();
      expect(wrapper.find('.btn-finalize').exists()).toBe(true);
      expect(wrapper.find('.btn-finalize').attributes('disabled')).toBeUndefined();
      expect(wrapper.find('.btn-cancel-doc').exists()).toBe(true);
      expect(wrapper.find('form').exists()).toBe(true);
      expect(wrapper.find('button[aria-label^="Edit Jumlah"]').exists()).toBe(true);
      expect(wrapper.find('button[aria-label^="Hapus Sediaan"]').exists()).toBe(true);

      const finalizedDoc = {
        id: 1,
        formattedDate: '10-11-2026',
        officerName: 'Petugas Draft',
        notes: 'Draft siap finalisasi',
        status: 'Selesai',
        statusCode: 'completed',
        items: [
          {
            id: 101,
            medicineName: 'Amoxan Drop',
            unit: 'Botol',
            unitPrice: 2252,
            quantity: 1,
            subtotal: 2252,
            warehouseName: 'Gudang Utama'
          }
        ]
      };
      goodsIssuesService.finalizeGoodsIssue.mockResolvedValueOnce({ data: finalizedDoc });
      goodsIssuesService.getGoodsIssue.mockResolvedValueOnce({ data: finalizedDoc });

      await wrapper.find('.btn-finalize').trigger('click');
      await flushPromises();

      expect(goodsIssuesService.finalizeGoodsIssue).toHaveBeenCalledWith(1);
      expect(wrapper.text()).toContain('Dokumen Terkunci (Selesai)');
      expect(wrapper.find('.btn-finalize').exists()).toBe(false);
      expect(wrapper.find('.btn-cancel-doc').exists()).toBe(true);
      expect(wrapper.find('button[aria-label^="Edit Jumlah"]').exists()).toBe(false);
      expect(wrapper.find('button[aria-label^="Hapus Sediaan"]').exists()).toBe(false);

      // 2. Cancelled state -> locks everything except Tutup & Print
      const cancelledDoc = {
        ...finalizedDoc,
        status: 'Dibatalkan',
        statusCode: 'cancelled',
        cancellationReason: 'Salah entry'
      };
      goodsIssuesService.cancelGoodsIssue.mockResolvedValueOnce({ data: cancelledDoc });
      goodsIssuesService.getGoodsIssue.mockResolvedValueOnce({ data: cancelledDoc });

      await wrapper.find('.btn-cancel-doc').trigger('click');
      await wrapper.vm.$nextTick();
      const cancelModalTextarea = wrapper.findAll('textarea').at(-1);
      await cancelModalTextarea.setValue('Salah entry');
      await wrapper.findAll('button').find((b) => b.text().includes('Ya, Batalkan')).trigger('click');
      await new Promise((r) => setTimeout(r, 20));

      expect(goodsIssuesService.cancelGoodsIssue).toHaveBeenCalledWith(1, 'Salah entry');
      expect(wrapper.text()).toContain('Dokumen Terkunci (Dibatalkan)');
      expect(wrapper.find('.btn-cancel-doc').exists()).toBe(false);
      expect(wrapper.find('.btn-finalize').exists()).toBe(false);
      expect(wrapper.find('.btn-print-nota').exists()).toBe(true);
    });
  });
});
