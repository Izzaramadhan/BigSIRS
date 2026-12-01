import { describe, it, expect, vi, beforeEach } from 'vitest'
import { usePatients } from '../usePatients'
import patientService from '@/services/registration/patient.service'

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    list: vi.fn(),
    get: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    remove: vi.fn(),
  },
}))

describe('usePatients composable', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    localStorage.clear()
  })

  it.each([
    ['array polos', [{ id: 1, name: 'Pasien A' }]],
    ['meta hanya total', { data: [{ id: 1, name: 'Pasien A' }], meta: { total: 20 } }],
    ['meta tanpa from/to', { data: [], meta: { current_page: 1, per_page: 10, last_page: 1, total: 0 } }],
  ])('menolak daftar pasien dengan metadata tidak lengkap (%s)', async (_label, payload) => {
    patientService.list.mockResolvedValueOnce(payload)

    const { rows, loadError, fetchList } = usePatients()
    const res = await fetchList()

    expect(res.ok).toBe(false)
    expect(rows.value).toEqual([])
    expect(loadError.value).toContain('{ data, meta }')
  })

  it('memuat daftar pasien berpaginasi ketat dan menjaga loadError terisolasi dari error 422 createPatientRecord', async () => {
    patientService.list.mockResolvedValueOnce({
      data: [
        {
          id: 1,
          name: 'Bambang',
          medical_record_number: '000001',
          gender: 'L',
          birth_date: '1990-01-01',
          phone: '081234',
          address: 'Sleman',
          guarantor: { id: 2, name: 'UMUM' },
        },
      ],
      meta: { current_page: 1, per_page: 10, last_page: 2, total: 15, from: 1, to: 10 },
    })

    const { rows, meta, loadError, fetchList, createPatientRecord } = usePatients()
    const listRes = await fetchList()

    expect(listRes.ok).toBe(true)
    expect(loadError.value).toBe('')
    expect(meta.total).toBe(15)
    expect(meta.lastPage).toBe(2)
    expect(rows.value[0].patient_name).toBe('Bambang')

    patientService.create.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          message: 'Validasi gagal.',
          errors: { name: ['Nama lengkap maksimal 50 karakter.'] },
        },
      },
    })

    const createRes = await createPatientRecord({ name: 'X'.repeat(60) })
    expect(createRes.ok).toBe(false)
    expect(createRes.error.fieldErrors.name).toBe('Nama lengkap maksimal 50 karakter.')
    expect(loadError.value).toBe('')
    expect(rows.value).toHaveLength(1)
  })
})
