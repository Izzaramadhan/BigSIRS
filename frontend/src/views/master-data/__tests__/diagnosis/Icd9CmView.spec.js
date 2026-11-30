import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createRouter, createWebHistory } from 'vue-router';
import Icd9CmView from '../../diagnosis/Icd9CmView.vue';
import { useToast } from '@/composables/core/useToast';
import icd9cmService from '@/services/master-data/icd9cm.service';

vi.mock('@/services/master-data/icd9cm.service', () => ({
  default: {
    getList: vi.fn(),
    getIcd9Cms: vi.fn(),
    getDetail: vi.fn(),
    getIcd9Cm: vi.fn(),
    create: vi.fn(),
    createIcd9Cm: vi.fn(),
    update: vi.fn(),
    updateIcd9Cm: vi.fn(),
    delete: vi.fn(),
    deleteIcd9Cm: vi.fn(),
  },
}));

const mockCodes = {
  data: [
    {
      id: 1,
      code: '01.01',
      name: 'Cisternal puncture',
      inacbg_code: 'Q-5-10-I',
      inacbg_name: 'Prosedur Cranial Ringan',
      class_1_tariff: 1500000,
      class_2_tariff: 1200000,
      class_3_tariff: 900000,
    },
    {
      id: 2,
      code: '01.02',
      name: 'Ventriculopuncture',
      inacbg_code: null,
      inacbg_name: null,
      class_1_tariff: null,
      class_2_tariff: null,
      class_3_tariff: null,
    },
  ],
  meta: {
    current_page: 1,
    last_page: 1,
    per_page: 10,
    total: 2,
    from: 1,
    to: 2,
  },
};

const mockEmptyCodes = {
  data: [],
  meta: {
    current_page: 1,
    last_page: 1,
    per_page: 10,
    total: 0,
    from: 0,
    to: 0,
  },
};

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/',
      redirect: '/master-data/diagnoses/icd9',
    },
    {
      path: '/master-data/diagnoses/icd9',
      name: 'master-data.icd9',
      component: Icd9CmView,
    },
  ],
});

describe('Icd9CmView.vue', () => {
  const toast = useToast();

  beforeEach(() => {
    vi.clearAllMocks();
    toast.clear();
  });

  const mountView = async (responseMock = mockCodes) => {
    icd9cmService.getList.mockResolvedValue(responseMock);
    icd9cmService.getIcd9Cms.mockResolvedValue(responseMock);
    const wrapper = mount(Icd9CmView, {
      global: {
        plugins: [router],
        stubs: {
          Teleport: true,
        },
      },
    });
    await flushPromises();
    return wrapper;
  };

  it('renders page header, breadcrumbs, and BaseButton add action correctly', async () => {
    const wrapper = await mountView();
    expect(wrapper.find('h1').text()).toBe('ICD-9');
    expect(wrapper.text()).toContain('Kelola referensi kode prosedur medis dan tindakan ICD-9.');
    expect(wrapper.text()).toContain('Dashboard');
    expect(wrapper.text()).toContain('Master Data');
    expect(wrapper.text()).toContain('Data Diagnosa');

    const addBtn = wrapper.find('header button');
    expect(addBtn.exists()).toBe(true);
    expect(addBtn.text()).toContain('Tambah ICD-9');
  });

  it('fetches and displays ICD-9 data on mount', async () => {
    const wrapper = await mountView();
    expect(icd9cmService.getList).toHaveBeenCalled();
    expect(wrapper.text()).toContain('01.01');
    expect(wrapper.text()).toContain('Cisternal puncture');
    expect(wrapper.text()).toContain('01.02');
  });

  it('displays empty state with BaseButton add action when there is no data', async () => {
    const wrapper = await mountView(mockEmptyCodes);
    expect(wrapper.text()).toContain('Belum ada data ICD-9');

    const emptyAddBtn = wrapper
      .findAll('button')
      .filter((btn) => btn.text().includes('Tambah ICD-9'))
      .pop();
    expect(emptyAddBtn).toBeDefined();
    await emptyAddBtn.trigger('click');
    await flushPromises();

    expect(wrapper.find('.modal-header h3').text()).toBe('Tambah ICD-9');
  });

  it('displays error state and retries fetching on Coba Lagi click', async () => {
    icd9cmService.getList.mockRejectedValueOnce(new Error('Network error'));
    const wrapper = mount(Icd9CmView, {
      global: {
        plugins: [router],
        stubs: {
          Teleport: true,
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Gagal memuat data');

    icd9cmService.getList.mockResolvedValueOnce(mockCodes);
    const retryBtn = wrapper.findAll('button').find((btn) => btn.text().trim() === 'Coba Lagi');
    expect(retryBtn).toBeDefined();
    await retryBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('01.01');
  });

  it('opens add modal when "Tambah ICD-9" header button is clicked', async () => {
    const wrapper = await mountView();
    const addBtn = wrapper.find('header button');
    await addBtn.trigger('click');
    await flushPromises();

    expect(wrapper.find('.modal-header h3').text()).toBe('Tambah ICD-9');
  });

  it('shows success toast on successful creation', async () => {
    const wrapper = await mountView();
    icd9cmService.create.mockResolvedValue({ success: true, data: {} });
    icd9cmService.createIcd9Cm.mockResolvedValue({ success: true, data: {} });

    await wrapper.find('header button').trigger('click');
    await flushPromises();

    await wrapper.find('#code').setValue('01.09');
    await wrapper.find('#name').setValue('Other cranial puncture');
    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(toast.toasts.value).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          tone: 'success',
          message: 'Data ICD-9 berhasil ditambahkan.',
        }),
      ]),
    );
  });

  it('shows success toast on successful update', async () => {
    const wrapper = await mountView();
    icd9cmService.getDetail.mockResolvedValue({ data: mockCodes.data[0] });
    icd9cmService.getIcd9Cm.mockResolvedValue({ data: mockCodes.data[0] });
    icd9cmService.update.mockResolvedValue({ success: true, data: {} });
    icd9cmService.updateIcd9Cm.mockResolvedValue({ success: true, data: {} });

    await wrapper.find('.actions-cell button[title="Edit"]').trigger('click');
    await flushPromises();

    expect(wrapper.find('.modal-header h3').text()).toBe('Edit ICD-9');

    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(toast.toasts.value).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          tone: 'success',
          message: 'Data ICD-9 berhasil diperbarui.',
        }),
      ]),
    );
  });

  it('handles delete flow with BaseConfirmDialog and success toast', async () => {
    const wrapper = await mountView();
    icd9cmService.delete.mockResolvedValue({ message: 'Deleted' });
    icd9cmService.deleteIcd9Cm.mockResolvedValue({ message: 'Deleted' });

    await wrapper.find('.actions-cell button[title="Hapus"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="dialog"] h2').text()).toBe('Hapus ICD-9');
    expect(wrapper.get('[role="dialog"]').text()).toContain('01.01 - Cisternal puncture');

    const confirmBtn = wrapper
      .findAll('[role="dialog"] button')
      .find((btn) => btn.text().trim() === 'Ya, Hapus');
    expect(confirmBtn).toBeDefined();
    await confirmBtn.trigger('click');
    await flushPromises();

    expect(icd9cmService.delete).toHaveBeenCalledWith(1);
    expect(toast.toasts.value).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          tone: 'success',
          message: 'Data ICD-9 berhasil dihapus.',
        }),
      ]),
    );
  });

  it('displays validation error toast on 422 failure', async () => {
    const wrapper = await mountView();
    icd9cmService.create.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Kode ICD-9 sudah ada.',
          errors: {
            code: ['Kode ICD-9 sudah digunakan.'],
          },
        },
      },
    });
    icd9cmService.createIcd9Cm.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Kode ICD-9 sudah ada.',
          errors: {
            code: ['Kode ICD-9 sudah digunakan.'],
          },
        },
      },
    });

    await wrapper.find('header button').trigger('click');
    await flushPromises();

    await wrapper.find('#code').setValue('01.01');
    await wrapper.find('#name').setValue('Duplicate');
    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(toast.toasts.value).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          tone: 'danger',
          message: 'Kode ICD-9 sudah ada.',
        }),
      ]),
    );
    expect(wrapper.text()).toContain('Kode ICD-9 sudah digunakan.');
  });
});
