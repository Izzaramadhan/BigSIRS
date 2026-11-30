import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import DistrictView from '../../basic-data/DistrictView.vue';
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

const mockDistricts = [
  { id: 1, code: '327301', name: 'Sukasari', regency_id: 1, regency_name: 'Kota Bandung' },
  { id: 2, code: '327302', name: 'Coblong', regency_id: 1, regency_name: 'Kota Bandung' },
];

const listResponse = (data = mockDistricts, metaOverrides = {}) => ({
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

describe('DistrictView.vue', () => {
  const toast = useToast();

  beforeEach(() => {
    vi.clearAllMocks();
    vi.useRealTimers();
    toast.clear();

    axios.get.mockImplementation((url) => {
      if (url === '/lookups/regencies') {
        return Promise.resolve({ data: { data: [{ id: 1, name: 'Kota Bandung' }] } });
      }
      return Promise.resolve(listResponse());
    });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  const mountView = async () => {
    const wrapper = mount(DistrictView, {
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

    expect(wrapper.get('h1').text()).toBe('Kecamatan');
    expect(wrapper.text()).toContain('Kelola data dasar kecamatan berdasarkan kabupaten atau kota.');
    expect(wrapper.text()).toContain('Dashboard');
    expect(wrapper.text()).toContain('Data Dasar');

    const addBtn = wrapper.find('header button');
    expect(addBtn.exists()).toBe(true);
    expect(addBtn.text()).toContain('Tambah Kecamatan');

    const headers = wrapper.findAll('thead th').map((th) => th.text());
    expect(headers).toEqual(['No', 'Kode', 'Kecamatan', 'Kabupaten/Kota', 'Aksi']);
    expect(wrapper.text()).toContain('Sukasari');
    expect(wrapper.text()).toContain('Kota Bandung');
  });

  it('shows empty state with BaseButton add action when no data exists', async () => {
    axios.get.mockResolvedValue(listResponse([]));
    const wrapper = await mountView();

    expect(wrapper.text()).toContain('Belum ada data kecamatan');

    const emptyAddBtn = wrapper
      .findAll('button')
      .filter((btn) => btn.text().includes('Tambah Kecamatan'))
      .pop();
    expect(emptyAddBtn).toBeDefined();
    await emptyAddBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Tambah Kecamatan');
  });

  it('shows error state and retries loading when Coba Lagi is clicked', async () => {
    axios.get.mockRejectedValueOnce({
      response: { data: { message: 'Gagal memuat data kecamatan' } },
    });

    const wrapper = mount(DistrictView, {
      global: { stubs: { Teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Gagal memuat data kecamatan');

    axios.get.mockResolvedValueOnce(listResponse());
    const retryBtn = wrapper.findAll('button').find((btn) => btn.text().trim() === 'Coba Lagi');
    expect(retryBtn).toBeDefined();
    await retryBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Sukasari');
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
      '/master-data/districts',
      expect.objectContaining({
        params: expect.objectContaining({ search: 'TidakAda', page: 1 }),
      }),
    );
    expect(wrapper.text()).toContain('Kecamatan tidak ditemukan');

    axios.get.mockResolvedValueOnce(listResponse());
    const resetBtn = wrapper.findAll('button').find((btn) => btn.text().trim() === 'Reset Pencarian');
    expect(resetBtn).toBeDefined();
    await resetBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Sukasari');
  });

  it('handles create flow and displays success toast', async () => {
    axios.post.mockResolvedValue({ data: { data: { id: 3, name: 'Cicendo' } } });
    const wrapper = await mountView();

    await wrapper.get('header button').trigger('click');
    await flushPromises();

    await wrapper.get('#district-regency').setValue('1');
    await wrapper.get('#district-code').setValue('327303');
    await wrapper.get('#district-name').setValue('Cicendo');
    await wrapper.get('form').trigger('submit.prevent');
    await flushPromises();

    expect(axios.post).toHaveBeenCalledWith(
      '/master-data/districts',
      expect.objectContaining({ name: 'Cicendo', code: '327303' }),
    );
    expect(toast.toasts.value.map((t) => t.message)).toContain('Data kecamatan berhasil ditambahkan.');
  });

  it('handles delete confirmation dialog and preserves table when delete fails', async () => {
    axios.delete.mockRejectedValueOnce({
      response: { data: { message: 'Kecamatan masih digunakan.' } },
    });
    const wrapper = await mountView();

    await wrapper.get('button[aria-label="Hapus Sukasari"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="dialog"] h2').text()).toBe('Hapus Kecamatan?');
    expect(wrapper.get('[role="dialog"]').text()).toContain('Sukasari');

    const confirmBtn = wrapper
      .findAll('[role="dialog"] button')
      .find((btn) => btn.text().trim() === 'Ya, Hapus');
    await confirmBtn.trigger('click');
    await flushPromises();

    expect(toast.toasts.value.map((t) => t.message)).toContain('Kecamatan masih digunakan.');
    expect(wrapper.text()).toContain('Sukasari');

    axios.delete.mockResolvedValueOnce({});
    await wrapper.get('button[aria-label="Hapus Sukasari"]').trigger('click');
    await flushPromises();
    const retryConfirmBtn = wrapper
      .findAll('[role="dialog"] button')
      .find((btn) => btn.text().trim() === 'Ya, Hapus');
    await retryConfirmBtn.trigger('click');
    await flushPromises();

    expect(axios.delete).toHaveBeenCalledWith('/master-data/districts/1');
    expect(toast.toasts.value.map((t) => t.message)).toContain('Data kecamatan berhasil dihapus.');
  });
});
