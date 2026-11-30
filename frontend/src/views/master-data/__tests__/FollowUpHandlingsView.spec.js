import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createRouter, createWebHistory } from 'vue-router';
import FollowUpHandlingsView from '../FollowUpHandlingsView.vue';
import { useToast } from '@/composables/core/useToast';
import { followUpHandlingsService } from '@/services/master-data/followUpHandlings.service';

vi.mock('@/services/master-data/followUpHandlings.service', () => {
  const service = {
    getFollowUpHandlings: vi.fn(),
    getHandlings: vi.fn(),
    getFollowUpHandling: vi.fn(),
    getHandling: vi.fn(),
    createFollowUpHandling: vi.fn(),
    createHandling: vi.fn(),
    updateFollowUpHandling: vi.fn(),
    updateHandling: vi.fn(),
    deleteFollowUpHandling: vi.fn(),
    deleteHandling: vi.fn(),
  };
  return {
    default: service,
    followUpHandlingsService: service,
  };
});

const mockData = {
  data: [
    {
      id: 1,
      name: 'Sembuh',
    },
    {
      id: 2,
      name: 'Rujuk Eksternal',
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

const mockEmptyData = {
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
      redirect: '/master-data/follow-up-handlings',
    },
    {
      path: '/master-data/follow-up-handlings',
      name: 'master-data.follow-up-handlings',
      component: FollowUpHandlingsView,
    },
  ],
});

describe('FollowUpHandlingsView.vue', () => {
  const toast = useToast();

  beforeEach(() => {
    vi.clearAllMocks();
    toast.clear();
  });

  const mountView = async (responseMock = mockData) => {
    followUpHandlingsService.getFollowUpHandlings.mockResolvedValue(responseMock);
    const wrapper = mount(FollowUpHandlingsView, {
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
    expect(wrapper.find('h1').text()).toBe('Penanganan Lanjutan');
    expect(wrapper.text()).toContain('Kelola data referensi penanganan lanjutan pasien.');
    expect(wrapper.text()).toContain('Dashboard');
    expect(wrapper.text()).toContain('Master Data');

    const addBtn = wrapper.find('header button');
    expect(addBtn.exists()).toBe(true);
    expect(addBtn.text()).toContain('Tambah Penanganan Lanjutan');
  });

  it('fetches and displays data on mount', async () => {
    const wrapper = await mountView();
    expect(followUpHandlingsService.getFollowUpHandlings).toHaveBeenCalled();
    expect(wrapper.text()).toContain('Sembuh');
    expect(wrapper.text()).toContain('Rujuk Eksternal');
  });

  it('displays empty state with BaseButton add action when there is no data', async () => {
    const wrapper = await mountView(mockEmptyData);
    expect(wrapper.text()).toContain('Belum ada data penanganan lanjutan');

    const emptyAddBtn = wrapper
      .findAll('button')
      .filter((btn) => btn.text().includes('Tambah Penanganan Lanjutan'))
      .pop();
    expect(emptyAddBtn).toBeDefined();
    await emptyAddBtn.trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="dialog"] h2').text()).toBe('Tambah Penanganan Lanjutan');
  });

  it('displays error state and retries fetching on Coba Lagi click', async () => {
    followUpHandlingsService.getFollowUpHandlings.mockRejectedValueOnce(new Error('Network error'));
    const wrapper = mount(FollowUpHandlingsView, {
      global: {
        plugins: [router],
        stubs: {
          Teleport: true,
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Gagal memuat data');

    followUpHandlingsService.getFollowUpHandlings.mockResolvedValueOnce(mockData);
    const retryBtn = wrapper.findAll('button').find((btn) => btn.text().trim() === 'Coba Lagi');
    expect(retryBtn).toBeDefined();
    await retryBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Sembuh');
  });

  it('opens add modal when "Tambah Penanganan Lanjutan" header button is clicked', async () => {
    const wrapper = await mountView();
    const addBtn = wrapper.find('header button');
    await addBtn.trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="dialog"] h2').text()).toBe('Tambah Penanganan Lanjutan');
  });

  it('shows success toast on successful creation', async () => {
    const wrapper = await mountView();
    followUpHandlingsService.createFollowUpHandling.mockResolvedValue({ success: true, data: {} });

    await wrapper.find('header button').trigger('click');
    await flushPromises();

    await wrapper.find('#name').setValue('Kontrol Rutin');
    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(toast.toasts.value).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          tone: 'success',
          message: 'Penanganan lanjutan berhasil ditambahkan.',
        }),
      ]),
    );
  });

  it('shows success toast on successful update', async () => {
    const wrapper = await mountView();
    followUpHandlingsService.updateFollowUpHandling.mockResolvedValue({ success: true, data: {} });

    await wrapper.get('button[aria-label="Edit Sembuh"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="dialog"] h2').text()).toBe('Edit Penanganan Lanjutan');

    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(toast.toasts.value).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          tone: 'success',
          message: 'Penanganan lanjutan berhasil diperbarui.',
        }),
      ]),
    );
  });

  it('handles delete flow with BaseConfirmDialog and success toast', async () => {
    const wrapper = await mountView();
    followUpHandlingsService.deleteFollowUpHandling.mockResolvedValue({ message: 'Deleted' });

    await wrapper.get('button[aria-label="Hapus Sembuh"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="dialog"] h2').text()).toBe('Hapus Penanganan Lanjutan');
    expect(wrapper.get('[role="dialog"]').text()).toContain('Sembuh');

    const confirmBtn = wrapper
      .findAll('[role="dialog"] button')
      .find((btn) => btn.text().trim() === 'Ya, Hapus');
    expect(confirmBtn).toBeDefined();
    await confirmBtn.trigger('click');
    await flushPromises();

    expect(followUpHandlingsService.deleteFollowUpHandling).toHaveBeenCalledWith(1);
    expect(toast.toasts.value).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          tone: 'success',
          message: 'Penanganan lanjutan berhasil dihapus.',
        }),
      ]),
    );
  });

  it('displays validation error toast on 422 failure', async () => {
    const wrapper = await mountView();
    followUpHandlingsService.createFollowUpHandling.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Nama penanganan lanjutan sudah ada.',
          errors: {
            name: ['Nama penanganan lanjutan sudah digunakan.'],
          },
        },
      },
    });

    await wrapper.find('header button').trigger('click');
    await flushPromises();

    await wrapper.find('#name').setValue('Sembuh');
    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(toast.toasts.value).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          tone: 'danger',
          message: 'Nama penanganan lanjutan sudah ada.',
        }),
      ]),
    );
    expect(wrapper.text()).toContain('Nama penanganan lanjutan sudah digunakan.');
  });
});
