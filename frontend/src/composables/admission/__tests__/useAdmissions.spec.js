import { beforeEach, describe, expect, it, vi } from 'vitest'
import admissionService from '@/services/admission/admission.service'
import { useAdmissions } from '../useAdmissions'

vi.mock('@/services/admission/admission.service', () => ({
  default: {
    list: vi.fn(),
    get: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
  },
}))

const buildPaginatedAdmissions = (rows = [], metaOverrides = {}) => ({
  data: rows,
  meta: {
    current_page: 1,
    per_page: 10,
    last_page: 1,
    total: rows.length,
    from: rows.length > 0 ? 1 : null,
    to: rows.length > 0 ? rows.length : null,
    ...metaOverrides,
  },
})

describe('useAdmissions composable', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    localStorage.clear()
  })

  it('memuat daftar admisi dengan validasi ketat { data, meta } dan menerima halaman kosong Laravel', async () => {
    admissionService.list.mockResolvedValueOnce(
      buildPaginatedAdmissions([
        {
          id: 101,
          patient_name: 'Ahmad Pratama',
          medical_record_number: 'RM-000101',
          polyclinic: 'Poli Penyakit Dalam',
          guarantor_type: 'BPJS Kesehatan',
          queue_number: 'A-001',
          admission_date: '2026-11-18',
          admission_time: '09:00:00',
        },
      ]),
    )

    const admissions = useAdmissions()
    const res = await admissions.fetchList()

    expect(res.ok).toBe(true)
    expect(admissions.rows.value).toHaveLength(1)
    expect(admissions.meta.total).toBe(1)

    // Halaman kosong Laravel dengan from: null, to: null tetap valid
    admissionService.list.mockResolvedValueOnce(buildPaginatedAdmissions([]))
    const emptyRes = await admissions.setGuarantorFilter('3')
    expect(emptyRes.ok).toBe(true)
    expect(admissions.rows.value).toEqual([])
    expect(admissions.loadError.value).toBe('')
    expect(admissionService.list).toHaveBeenLastCalledWith({
      page: 1,
      per_page: 10,
      guarantor: '3',
      guarantor_id: 3,
    })
  })

  it('menolak array polos maupun metadata tidak lengkap ({ total: 20 })', async () => {
    const admissions = useAdmissions()

    admissionService.list.mockResolvedValueOnce([{ id: 1, patient_name: 'Array Polos' }])
    const arrayRes = await admissions.fetchList()
    expect(arrayRes.ok).toBe(false)
    expect(admissions.loadError.value).toContain('{ data, meta }')

    admissionService.list.mockResolvedValueOnce({
      data: [{ id: 2, patient_name: 'Meta Parsial' }],
      meta: { total: 20 },
    })
    const partialRes = await admissions.fetchList()
    expect(partialRes.ok).toBe(false)
    expect(admissions.rows.value).toEqual([])
    expect(admissions.loadError.value).toContain('{ data, meta }')
  })

  it('menjaga loading dan mengabaikan respons pencarian lama saat permintaan baru berjalan', async () => {
    let resolveSlow
    admissionService.list.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          resolveSlow = resolve
        }),
    )

    const admissions = useAdmissions()
    const slowPromise = admissions.fetchList()
    expect(admissions.loading.value).toBe(true)

    admissionService.list.mockResolvedValueOnce(
      buildPaginatedAdmissions([{ id: 200, patient_name: 'Respons Baru' }]),
    )
    const fastPromise = admissions.fetchList()
    await fastPromise

    expect(admissions.loading.value).toBe(false)
    expect(admissions.rows.value.map((r) => r.patient_name)).toEqual(['Respons Baru'])

    resolveSlow(buildPaginatedAdmissions([{ id: 199, patient_name: 'Respons Lama' }]))
    const slowRes = await slowPromise
    expect(slowRes.stale).toBe(true)
    expect(admissions.loading.value).toBe(false)
    expect(admissions.rows.value.map((r) => r.patient_name)).toEqual(['Respons Baru'])
  })

  it('menyimpan admisi baru lalu memuat ulang daftar serta memetakan error 422', async () => {
    admissionService.create.mockResolvedValueOnce({ data: { id: 501 } })
    admissionService.list.mockResolvedValueOnce(
      buildPaginatedAdmissions([{ id: 501, patient_name: 'Pasien Baru' }]),
    )

    const admissions = useAdmissions()
    const created = await admissions.createAdmissionRecord({
      patient_id: 10,
      polyclinic_id: 2,
      doctor_id: 3,
    })

    expect(created.ok).toBe(true)
    expect(admissionService.list).toHaveBeenCalledTimes(1)
    expect(admissions.rows.value[0].id).toBe(501)

    admissionService.create.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          message: 'Validasi gagal.',
          errors: {
            polyclinic_id: ['Poliklinik wajib dipilih.'],
          },
        },
      },
    })
    const invalidRes = await admissions.createAdmissionRecord({ patient_id: 10 })
    expect(invalidRes.ok).toBe(false)
    expect(invalidRes.error.fieldErrors.polyclinic).toBe('Poliklinik wajib dipilih.')
  })

  it('mengambil detail admisi, mengurutkan baris, menyembunyikan baris, dan menandai general consent', async () => {
    admissionService.list.mockResolvedValueOnce(
      buildPaginatedAdmissions([
        { id: 1, patient_name: 'Zaki', general_consent: 'Belum diprint' },
        { id: 2, patient_name: 'Budi', general_consent: 'Belum diprint' },
      ]),
    )

    const admissions = useAdmissions()
    await admissions.fetchList()

    admissions.toggleSort('nama')
    expect(admissions.rows.value.map((r) => r.patient_name)).toEqual(['Budi', 'Zaki'])

    admissions.markConsentPrinted(2)
    expect(admissions.rows.value.find((r) => r.id === 2).general_consent).toBe('Sudah diprint')

    admissions.hideRow(1)
    expect(admissions.rows.value).toHaveLength(1)
    expect(admissions.meta.total).toBe(1)

    admissionService.get.mockResolvedValueOnce({ data: { id: 2, patient_id: 20 } })
    const detail = await admissions.fetchAdmissionDetail(2)
    expect(detail.id).toBe(2)
  })
})
