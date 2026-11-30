import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import LaboratoryCategoryView from '../../laboratory/LaboratoryCategoryView.vue';
import { useToast } from '@/composables/core/useToast';
import { laboratoryCategoriesService } from '@/services/master-data/laboratoryCategories.service';

vi.mock('@/services/master-data/laboratoryCategories.service', () => ({
  laboratoryCategoriesService: {
    getLaboratoryCategories: vi.fn(),
    createLaboratoryCategory: vi.fn(),
    updateLaboratoryCategory: vi.fn(),
    deleteLaboratoryCategory: vi.fn(),
  },
}));

const paginatedResponse = {
  data: [
    {
      id: 1,
      name: 'Hematologi',
      description: 'Pemeriksaan darah',
      type: 'utama',
      is_active: true,
    },
    {
      id: 2,
      name: 'Kimia Klinik',
      description: 'Fungsi organ',
      type: 'penunjang',
      is_active: false,
    },
  ],
  meta: { current_page: 1, last_page: 1, per_page: 10, total: 2, from: 1, to: 2 },
};

describe('LaboratoryCategoryView.vue', () => {
  const toast = useToast();

  beforeEach(() => {
    vi.clearAllMocks();
    toast.clear();
    laboratoryCategoriesService.getLaboratoryCategories.mockResolvedValue(paginatedResponse);
  });

  const mountView = () =>
    mount(LaboratoryCategoryView, {
      global: {
        stubs: {
          Teleport: true,
        },
      },
    });

  it('renders header with BaseButton and fetches categories on mount', async () => {
    const wrapper = mountView();
    await flushPromises();

    expect(wrapper.get('h1').text()).toBe('Kategori Lab');
    const addButton = wrapper.find('header button');
    expect(addButton.exists()).toBe(true);
    expect(addButton.text()).toContain('Tambah Kategori Lab');

    expect(laboratoryCategoriesService.getLaboratoryCategories).toHaveBeenCalledTimes(1);
    const rows = wrapper.findAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].text()).toContain('Hematologi');
  });

  it('renders empty state when there is no data and allows opening add modal', async () => {
    laboratoryCategoriesService.getLaboratoryCategories.mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
    });

    const wrapper = mountView();
    await flushPromises();

    expect(wrapper.text()).toContain('Belum ada data kategori lab');
    const emptyAddBtn = wrapper.findAll('button').find((btn) => btn.text().includes('Tambah Kategori Lab'));
    expect(emptyAddBtn).toBeDefined();

    await emptyAddBtn.trigger('click');
    await flushPromises();
    expect(wrapper.find('.modal-header h3').text()).toBe('Tambah Kategori Lab');
  });

  it('opens confirm dialog and deletes category with toast notification', async () => {
    laboratoryCategoriesService.deleteLaboratoryCategory.mockResolvedValue({ success: true });
    const wrapper = mountView();
    await flushPromises();

    const deleteBtns = wrapper.findAll('button[title="Hapus"]');
    expect(deleteBtns.length).toBe(2);
    await deleteBtns[0].trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="dialog"] h2').text()).toBe('Hapus Kategori Lab');
    const confirmBtn = wrapper
      .findAll('[role="dialog"] button')
      .find((btn) => btn.text().trim() === 'Ya, Hapus');
    expect(confirmBtn).toBeDefined();

    await confirmBtn.trigger('click');
    await flushPromises();

    expect(laboratoryCategoriesService.deleteLaboratoryCategory).toHaveBeenCalledWith(1);
    expect(toast.toasts.value.map((item) => item.message)).toContain('Kategori lab berhasil dihapus.');
  });
});
