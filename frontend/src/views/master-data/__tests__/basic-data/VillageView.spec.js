import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import VillageView from '../../basic-data/VillageView.vue'
import LookupService from '@/services/core/lookup.service'

vi.mock('@/services/core/lookup.service')
vi.mock('@/composables/master-data/basic-data/useVillages', () => ({
  useVillages: () => ({
    villages: [],
    meta: { last_page: 1, total: 0 },
    loading: false,
    error: null,
    fetchVillages: vi.fn(),
    deleteVillage: vi.fn(),
  }),
}))

describe('VillageView.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    LookupService.getRegencies.mockResolvedValue([])
    LookupService.getDistricts.mockResolvedValue([])
  })

  it('renders header, breadcrumbs, and BaseButton add action correctly', () => {
    const wrapper = mount(VillageView)
    expect(wrapper.get('h1').text()).toBe('Kelurahan')
    expect(wrapper.text()).toContain('Dashboard')
    expect(wrapper.text()).toContain('Data Dasar')

    const addBtn = wrapper.find('header button')
    expect(addBtn.exists()).toBe(true)
    expect(addBtn.text()).toContain('Tambah Kelurahan')
  })

  it('shows empty state when no data', () => {
    const wrapper = mount(VillageView)
    expect(wrapper.text()).toContain('Belum ada data kelurahan')
  })
})
