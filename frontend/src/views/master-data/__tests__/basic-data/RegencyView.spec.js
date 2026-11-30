import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import RegencyView from '../../basic-data/RegencyView.vue';
import { useToast } from '@/composables/core/useToast';
import axios from '@/utils/axios';

vi.mock('@/utils/axios', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}));

const mockRegencies = [
  { id: 1, code: '3273', name: 'Kota Bandung', province_id: 32, province_name: 'Jawa Barat' },
  { id: 2, code: '3204', name: 'Kabupaten Bandung', province_id: 32, province_name: 'Jawa Barat' },
];

const listResponse = (data = mockRegencies, metaOverrides = {}) => ({
  data: {
    data,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 10,
      total: data.length,
      from: data.length > 0 ? 1 : 0,
      to: data.length,
      ...metaOverrides,
    },
  },
});

describe('RegencyView.vue', () => {
  const toast = useToast();

  beforeEach(() => {
    vi.clearAllMocks();
    vi.useRealTimers();
    toast.clear();

    axios.get.mockImplementation((url) => {
      if (url === '/lookups/provinces') {
        return Promise.resolve({ data: { data: [{ id: 32, name: 'Jawa Barat' }] } });
      }
      return Promise.resolve(listResponse());
    });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  const mountView = async () => {
    const wrapper = mount(RegencyView, {
      global: {
        stubs: {
          Teleport: true,
        },
      },
    });
    await flushPromises();
    return wrapper;
  };

  it('renders page header, breadcrumbs, BaseButton add action, and table columns', async () => {
    const wrapper = await mountView();

    expect(wrapper.get('h1').text()).toBe('Kabupaten/Kota');
    expect(wrapper.text()).toContain('Kelola data dasar kabupaten atau kota.');
    expect(wrapper.text()).toContain('Dashboard');
    expect(wrapper.text()).toContain('Data Dasar');

    const addBtn = wrapper.find('header button');
    expect(addBtn.exists()).toBe(true);
    expect(addBtn.text()).toContain('Tambah Kabupaten');

    const headers = wrapper.findAll('thead th').map((th) => th.text());
    expect(headers).toEqual(['No', 'Kode', 'Kabupaten/Kota', 'Provinsi', 'Aksi']);
    expect(wrapper.text()).toContain('Kota Bandung');
    expect(wrapper.text()).toContain('Jawa Barat');
  });

  it('shows empty state with BaseButton add action when no data exists', async () => {
    axios.get.mockResolvedValue(listResponse([]));
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Belum ada data kabupaten/kota');

    const emptyAddBtn = wrapper
      .findAll('button')
      .filter((btn) => btn.text().includes('Tambah Kabupaten'))
      .pop();
    expect(emptyAddBtn).toBeDefined();
    await emptyAddBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Tambah Kabupaten/Kota');
  });

  it('shows error state and retries loading when Coba Lagi is clicked', async () => {
    axios.get.mockRejectedValueOnce({
      response: { data: { message: 'Gagal memuat data kabupaten' } },
    });

    const wrapper = mount(RegencyView, {
      global: { stubs: { Teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Gagal memuat data kabupaten');

    axios.get.mockResolvedValueOnce(listResponse());
    const retryBtn = wrapper.findAll('button').find((btn) => btn.text().trim() === 'Coba Lagi');
    expect(retryBtn).toBeDefined();
    await retryBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Kota Bandung');
  });

  it('supports debounced search and Reset Pencarian button', async () => {
    vi.useFakeTimers();
    const wrapper = await mountView();

    axios.get.mockResolvedValueOnce(listResponse([]));
    const searchInput = wrapper.get('input[type="search"]');
    await searchInput.setValue('TidakAda');
    await vi.advanceTimersByTimeAsync(350);
    await flushPromises();

    expect(axios.get).toHaveBeenLastCalledWith(
      '/master-data/regencies',
      expect.objectContaining({
        params: expect.objectContaining({ search: 'TidakAda', page: 1 }),
      }),
    );
    expect(wrapper.text()).toContain('Kabupaten/Kota tidak ditemukan');

    axios.get.mockResolvedValueOnce(listResponse());
    const resetBtn = wrapper.findAll('button').find((btn) => btn.text().trim() === 'Reset Pencarian');
    expect(resetBtn).toBeDefined();
    await resetBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Kota Bandung');
  });

  it('handles create flow and displays success toast', async () => {
    axios.post.mockResolvedValue({ data: { data: { id: 3, name: 'Kota Bogor' } } });
    const wrapper = await mountView();

    await wrapper.get('header button').trigger('click');
    await flushPromises();

    await wrapper.get('#regency-province').setValue('32');
    await wrapper.get('#regency-code').setValue('3271');
    await wrapper.get('#regency-name').setValue('Kota Bogor');
    await wrapper.get('form').trigger('submit.prevent');
    await flushPromises();

    expect(axios.post).toHaveBeenCalledWith(
      '/master-data/regencies',
      expect.objectContaining({ name: 'Kota Bogor', code: '3271' }),
    );
    expect(toast.toasts.value.map((t) => t.message)).toContain('Data kabupaten berhasil ditambahkan.');
  });

  it('handles delete confirmation dialog and preserves table when delete fails', async () => {
    axios.delete.mockRejectedValueOnce({
      response: { data: { message: 'Kabupaten masih digunakan.' } },
    });
    const wrapper = await mountView();

    await wrapper.get('button[aria-label="Hapus Kota Bandung"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="dialog"] h2').text()).toBe('Hapus Kabupaten/Kota?');
    expect(wrapper.get('[role="dialog"]').text()).toContain('Kota Bandung');

    const confirmBtn = wrapper
      .findAll('[role="dialog"] button')
      .find((btn) => btn.text().trim() === 'Ya, Hapus');
    await confirmBtn.trigger('click');
    await flushPromises();

    expect(toast.toasts.value.map((t) => t.message)).toContain('Kabupaten masih digunakan.');
    expect(wrapper.text()).toContain('Kota Bandung');

    axios.delete.mockResolvedValueOnce({});
    await wrapper.get('button[aria-label="Hapus Kota Bandung"]').trigger('click');
    await flushPromises();
    const retryConfirmBtn = wrapper
      .findAll('[role="dialog"] button')
      .find((btn) => btn.text().trim() === 'Ya, Hapus');
    await retryConfirmBtn.trigger('click');
    await flushPromises();

    expect(axios.delete).toHaveBeenCalledWith('/master-data/regencies/1');
    expect(toast.toasts.value.map((t) => t.message)).toContain('Data kabupaten berhasil dihapus.');
  });
});
