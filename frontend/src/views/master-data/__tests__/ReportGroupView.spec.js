import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import ReportGroupView from '../ReportGroupView.vue';
import reportGroupService from '@/services/master-data/reportGroup';

vi.mock('@/services/master-data/reportGroup', () => ({
  default: {
    getReportGroups: vi.fn(),
  },
}));

describe('ReportGroupView.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('renders page header, breadcrumbs, and report groups table cleanly', async () => {
    reportGroupService.getReportGroups.mockResolvedValue({
      data: {
        data: [
          {
            id: 1,
            name: 'Kelompok Rawat Jalan',
            description: 'Laporan kunjungan rajal',
            type: 'RAJAL',
            is_active: true,
          },
          {
            id: 2,
            name: 'Kelompok Penunjang',
            description: null,
            type: null,
            is_active: false,
          },
        ],
      },
    });

    const wrapper = mount(ReportGroupView);
    await flushPromises();

    expect(wrapper.get('h1').text()).toBe('Kelompok Laporan');
    expect(wrapper.text()).toContain('Master Data Kelompok Laporan (Read-only sementara)');
    expect(wrapper.text()).toContain('Dashboard');
    expect(wrapper.text()).toContain('Master Data');
    expect(wrapper.text()).toContain('Kelompok Rawat Jalan');
    expect(wrapper.text()).toContain('Aktif');
    expect(wrapper.text()).toContain('Nonaktif');
  });

  it('displays empty state when no report groups exist', async () => {
    reportGroupService.getReportGroups.mockResolvedValue({
      data: {
        data: [],
      },
    });

    const wrapper = mount(ReportGroupView);
    await flushPromises();

    expect(wrapper.text()).toContain('Belum ada data kelompok laporan');
  });

  it('displays error state and retries loading on Coba Lagi click', async () => {
    reportGroupService.getReportGroups.mockRejectedValueOnce(new Error('Network error'));

    const wrapper = mount(ReportGroupView);
    await flushPromises();

    expect(wrapper.text()).toContain('Gagal memuat data');

    reportGroupService.getReportGroups.mockResolvedValueOnce({
      data: {
        data: [{ id: 1, name: 'Kelompok Lab', description: null, type: 'LAB', is_active: true }],
      },
    });

    const retryBtn = wrapper.findAll('button').find((btn) => btn.text().trim() === 'Coba Lagi');
    expect(retryBtn).toBeDefined();
    await retryBtn.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Kelompok Lab');
  });
});
