import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useExaminations } from '../useExaminations'
import examinationService from '@/services/examination/examination.service'
import { polyclinicService } from '@/services/master-data/polyclinic'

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

function paginatedPayload(data = [], metaOverrides = {}) {
  return {
    data,
    meta: {
      current_page: 1,
      per_page: 10,
      last_page: 2,
      total: 15,
      from: data.length > 0 ? 1 : null,
      to: data.length > 0 ? data.length : null,
      ...metaOverrides,
    },
  }
}

describe('useExaminations', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    polyclinicService.getPolyclinics.mockResolvedValue({ data: { data: [{ id: 1, name: 'Poli Umum' }] } })
  })

  it('loads paginated examination queue with strict { data, meta } validation', async () => {
    examinationService.list.mockResolvedValue(
      paginatedPayload([
        {
          id: 1,
          queue_number: 'A-001',
          patient_name: 'Siti Aminah',
          medical_record_number: 'RM-001',
          polyclinic: 'Poli Umum',
          doctor: 'dr. Andhika',
          status: 'Menunggu',
        },
      ]),
    )

    const { items, meta, loadError, fetchExaminations } = useExaminations()
    const res = await fetchExaminations()

    expect(res.ok).toBe(true)
    expect(loadError.value).toBe('')
    expect(items.value).toHaveLength(1)
    expect(items.value[0].patient_name).toBe('Siti Aminah')
    expect(meta.total).toBe(15)
    expect(meta.lastPage).toBe(2)
  })

  it('rejects incomplete metadata instead of inventing single-page totals', async () => {
    examinationService.list.mockResolvedValue({
      data: [{ id: 1, patient_name: 'Ghost' }],
      meta: { total: 20 },
    })

    const { items, loadError, fetchExaminations } = useExaminations()
    const res = await fetchExaminations()

    expect(res.ok).toBe(false)
    expect(items.value).toEqual([])
    expect(loadError.value).toContain('{ data, meta }')
  })

  it('accepts valid empty Laravel page with from: null and to: null', async () => {
    examinationService.list.mockResolvedValue(
      paginatedPayload([], { total: 0, last_page: 1, from: null, to: null }),
    )

    const { items, meta, loadError, fetchExaminations } = useExaminations()
    const res = await fetchExaminations()

    expect(res.ok).toBe(true)
    expect(loadError.value).toBe('')
    expect(items.value).toEqual([])
    expect(meta.total).toBe(0)
  })

  it('ignores stale out-of-order search/filter responses', async () => {
    let resolveSlow
    examinationService.list
      .mockImplementationOnce(
        () =>
          new Promise((resolve) => {
            resolveSlow = resolve
          }),
      )
      .mockResolvedValueOnce(
        paginatedPayload([{ id: 2, patient_name: 'Pasien Terbaru', status: 'Menunggu' }], {
          total: 1,
          last_page: 1,
        }),
      )

    const { items, fetchExaminations, applyFilters } = useExaminations()
    const first = fetchExaminations()
    const second = applyFilters({ search: 'Terbaru' })

    await second
    expect(items.value.map((r) => r.patient_name)).toEqual(['Pasien Terbaru'])

    resolveSlow(paginatedPayload([{ id: 1, patient_name: 'Pasien Lama', status: 'Menunggu' }]))
    await first
    expect(items.value.map((r) => r.patient_name)).toEqual(['Pasien Terbaru'])
  })

  it('startExamination returns error cleanly when updateStatus API fails instead of faking local progress', async () => {
    examinationService.list.mockResolvedValue(
      paginatedPayload([{ id: 5, patient_name: 'Budi', status: 'Menunggu' }]),
    )
    examinationService.updateStatus.mockRejectedValue({
      response: { status: 422, data: { message: 'Antrian sedang dipanggil poli lain.' } },
    })

    const { items, fetchExaminations, startExamination } = useExaminations()
    await fetchExaminations()

    const result = await startExamination(5)
    expect(result.ok).toBe(false)
    expect(result.error).toContain('Antrian sedang dipanggil')
    expect(items.value[0].status).toBe('Menunggu')
  })

  it('loads polyclinic filter options from API', async () => {
    const { polyclinicOptions, loadPolyclinicOptions } = useExaminations()
    await loadPolyclinicOptions()
    expect(polyclinicOptions.value).toEqual(['Poli Umum'])
  })
})
