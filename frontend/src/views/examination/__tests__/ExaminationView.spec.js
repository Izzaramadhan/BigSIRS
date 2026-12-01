import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import examinationService from '@/services/examination/examination.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import ExaminationView from '../ExaminationView.vue'

const mockPush = vi.fn()

vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    useRouter: () => ({
      push: mockPush,
    }),
  }
})

vi.mock('@/services/examination/examination.service', () => ({
  default: {
    list: vi.fn(),
    get: vi.fn(),
    updateStatus: vi.fn(),
  },
}))

vi.mock('@/services/master-data/polyclinic', () => ({
  polyclinicService: {
    getPolyclinics: vi.fn(),
  },
}))

function createPaginatedResponse(rows = [], metaOverrides = {}) {
  return {
    data: rows,
    meta: {
      current_page: 1,
      per_page: 10,
      last_page: 2,
      total: 12,
      from: rows.length > 0 ? 1 : null,
      to: rows.length > 0 ? rows.length : null,
      ...metaOverrides,
    },
  }
}

const SAMPLE_ROWS = [
  {
    id: 101,
    visit_id: 101,
    queue_number: 'A-001',
    admission_date: '2026-12-01',
    admission_time: '08:15',
    patient_name: 'Siti Aminah',
    medical_record_number: '000101',
    gender: 'P',
    birth_date: '1992-05-14',
    polyclinic: 'Poli Umum',
    doctor: 'dr. Andhika Pratama',
    guarantor_type: 'BPJS',
    status: 'Menunggu',
  },
  {
    id: 102,
    visit_id: 102,
    queue_number: 'A-002',
    admission_date: '2026-12-01',
    admission_time: '08:30',
    patient_name: 'Budi Santoso',
    medical_record_number: '000102',
    gender: 'L',
    birth_date: '1988-03-10',
    polyclinic: 'Poli Gigi',
    doctor: 'drg. Rina Wijaya',
    guarantor_type: 'UMUM',
    status: 'Sedang Diperiksa',
  },
]

describe('ExaminationView', () => {
  const toast = useToast()

  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    polyclinicService.getPolyclinics.mockResolvedValue({
      data: { data: [{ id: 1, name: 'Poli Umum' }, { id: 2, name: 'Poli Gigi' }] },
    })
    examinationService.list.mockResolvedValue(createPaginatedResponse(SAMPLE_ROWS))
  })

  afterEach(() => {
    toast.clear()
  })

  it('renders examination queue list, metadata counts, and queue action controls', async () => {
    const wrapper = mount(ExaminationView)
    await flushPromises()

    expect(wrapper.text()).toContain('Pemeriksaan Rawat Jalan')
    expect(wrapper.text()).toContain('Siti Aminah')
    expect(wrapper.text()).toContain('A-001')
    expect(wrapper.text()).toContain('dr. Andhika Pratama')
    expect(wrapper.text()).toContain('Menampilkan 1–2 dari 12 data')
    expect(wrapper.find('select#exam-filter-polyclinic').text()).toContain('Poli Umum')
  })

  it('shows error state with Muat Ulang retry when server returns incomplete pagination meta', async () => {
    examinationService.list
      .mockResolvedValueOnce({ data: [{ id: 1, patient_name: 'Bad' }], meta: { total: 20 } })
      .mockResolvedValueOnce(createPaginatedResponse(SAMPLE_ROWS))

    const wrapper = mount(ExaminationView)
    await flushPromises()

    expect(wrapper.text()).toContain('Gagal memuat daftar pemeriksaan dari server.')
    expect(wrapper.text()).not.toContain('Bad')

    const retryBtn = wrapper.findAll('button').find((b) => b.text().includes('Muat Ulang'))
    await retryBtn.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Siti Aminah')
  })

  it('renders Laravel empty page with from: null and to: null cleanly', async () => {
    examinationService.list.mockResolvedValue(
      createPaginatedResponse([], { total: 0, last_page: 1, from: null, to: null }),
    )

    const wrapper = mount(ExaminationView)
    await flushPromises()

    expect(wrapper.text()).toContain('Belum ada pasien dalam antrian pemeriksaan.')
    expect(wrapper.text()).not.toContain('Gagal memuat')
  })

  it('applies search/polyclinic filters and navigates to RME only after status update succeeds', async () => {
    examinationService.updateStatus.mockResolvedValueOnce({ data: { id: 101, status: 'Sedang Diperiksa' } })

    const wrapper = mount(ExaminationView)
    await flushPromises()

    await wrapper.find('input#exam-filter-search').setValue('Siti')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(examinationService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ q: 'Siti', page: 1 }),
    )

    const startBtn = wrapper.find('button[aria-label="Mulai atau buka RME Siti Aminah"]')
    await startBtn.trigger('click')
    await flushPromises()

    expect(examinationService.updateStatus).toHaveBeenCalledWith(101, 'Sedang Diperiksa')
    expect(mockPush).toHaveBeenCalledWith('/pemeriksaan/101')
  })

  it('prevents navigation and shows error toast if startExamination API fails', async () => {
    examinationService.updateStatus.mockRejectedValueOnce({
      response: { status: 422, data: { message: 'Antrian sudah dibatalkan.' } },
    })

    const wrapper = mount(ExaminationView)
    await flushPromises()

    const startBtn = wrapper.find('button[aria-label="Mulai atau buka RME Siti Aminah"]')
    await startBtn.trigger('click')
    await flushPromises()

    expect(mockPush).not.toHaveBeenCalled()
    expect(toast.toasts.value[0].tone).toBe('danger')
    expect(toast.toasts.value[0].message).toContain('Antrian sudah dibatalkan.')
  })

  it('handles call-patient announcement and opens active examination directly', async () => {
    const wrapper = mount(ExaminationView)
    await flushPromises()

    const callBtn = wrapper.find('button[aria-label="Panggil pasien Budi Santoso"]')
    await callBtn.trigger('click')
    expect(wrapper.text()).toContain('Memanggil antrian A-002 — Budi Santoso (Poli Gigi).')

    const openBtn = wrapper.find('button[aria-label="Mulai atau buka RME Budi Santoso"]')
    await openBtn.trigger('click')
    expect(examinationService.updateStatus).not.toHaveBeenCalled()
    expect(mockPush).toHaveBeenCalledWith('/pemeriksaan/102')
  })
})
