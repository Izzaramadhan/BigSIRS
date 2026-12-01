import { describe, it, expect, vi, beforeEach } from 'vitest'
import { usePatientSearch } from '../usePatientSearch'
import patientService from '@/services/registration/patient.service'

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    list: vi.fn(),
  },
}))

const createDeferred = () => {
  let resolve
  let reject
  const promise = new Promise((res, rej) => {
    resolve = res
    reject = rej
  })
  return { promise, resolve, reject }
}

describe('usePatientSearch composable', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('mengabaikan respons pencarian yang tiba setelah Reset diklik', async () => {
    const deferred = createDeferred()
    patientService.list.mockReturnValueOnce(deferred.promise)

    const patientSearch = usePatientSearch()
    patientSearch.keyword.value = 'Bambang'

    const pendingSearch = patientSearch.search(1)
    expect(patientSearch.loading.value).toBe(true)

    patientSearch.reset()
    expect(patientSearch.loading.value).toBe(false)
    expect(patientSearch.keyword.value).toBe('')
    expect(patientSearch.hasSearched.value).toBe(false)
    expect(patientSearch.results.value).toEqual([])

    deferred.resolve({
      data: [{ id: 1, name: 'Bambang Setyadi', medical_record_number: '000001' }],
      meta: { current_page: 1, per_page: 20, last_page: 1, total: 1, from: 1, to: 1 },
    })

    const res = await pendingSearch
    expect(res).toEqual({ ok: false, stale: true, data: [] })
    expect(patientSearch.loading.value).toBe(false)
    expect(patientSearch.hasSearched.value).toBe(false)
    expect(patientSearch.results.value).toEqual([])
    expect(patientSearch.meta.total).toBe(0)
  })

  it('mengabaikan error atau abort terlambat dari request sebelum Reset', async () => {
    const deferred = createDeferred()
    patientService.list.mockReturnValueOnce(deferred.promise)

    const patientSearch = usePatientSearch()
    patientSearch.keyword.value = 'Siti'
    const pendingSearch = patientSearch.search(1)

    patientSearch.reset()
    deferred.reject(new Error('Network late error'))

    const res = await pendingSearch
    expect(res).toEqual({ ok: false, stale: true, data: [] })
    expect(patientSearch.error.value).toBe('')
    expect(patientSearch.hasSearched.value).toBe(false)
    expect(patientSearch.loading.value).toBe(false)
  })

  it('menjaga loading tetap konsisten saat dua pencarian tumpang tindih selesai di luar urutan', async () => {
    const req1 = createDeferred()
    const req2 = createDeferred()
    patientService.list.mockReturnValueOnce(req1.promise).mockReturnValueOnce(req2.promise)

    const patientSearch = usePatientSearch()
    patientSearch.keyword.value = 'Bambang'
    const first = patientSearch.search(1)

    patientSearch.keyword.value = 'Ayu'
    const second = patientSearch.search(1)

    expect(patientSearch.loading.value).toBe(true)

    req2.resolve({
      data: [{ id: 2, name: 'Ayu Lestari' }],
      meta: { current_page: 1, per_page: 20, last_page: 1, total: 1, from: 1, to: 1 },
    })
    await second
    expect(patientSearch.loading.value).toBe(false)
    expect(patientSearch.results.value.map((r) => r.name)).toEqual(['Ayu Lestari'])

    req1.resolve({
      data: [{ id: 1, name: 'Bambang Lama' }],
      meta: { current_page: 1, per_page: 20, last_page: 1, total: 1, from: 1, to: 1 },
    })
    await first
    expect(patientSearch.loading.value).toBe(false)
    expect(patientSearch.results.value.map((r) => r.name)).toEqual(['Ayu Lestari'])
  })

  it.each([
    ['array polos', [{ id: 1, name: 'Tanpa Meta' }]],
    ['meta tidak lengkap', { data: [{ id: 1 }], meta: { total: 20 } }],
    ['tanpa meta', { data: [{ id: 1 }] }],
  ])('menolak respons kontrak tidak valid (%s)', async (_label, invalidResponse) => {
    patientService.list.mockResolvedValueOnce(invalidResponse)

    const patientSearch = usePatientSearch()
    patientSearch.keyword.value = 'Budi'
    const res = await patientSearch.search(1)

    expect(res.ok).toBe(false)
    expect(patientSearch.results.value).toEqual([])
    expect(patientSearch.hasSearched.value).toBe(true)
    expect(patientSearch.error.value).toContain('{ data, meta }')
  })

  it('menerima halaman kosong Laravel dengan from dan to bernilai null sebagai daftar kosong sah', async () => {
    patientService.list.mockResolvedValueOnce({
      data: [],
      meta: { current_page: 1, per_page: 20, last_page: 1, total: 0, from: null, to: null },
    })

    const patientSearch = usePatientSearch()
    patientSearch.keyword.value = 'TidakAdaPasien'
    const res = await patientSearch.search(1)

    expect(res.ok).toBe(true)
    expect(patientSearch.results.value).toEqual([])
    expect(patientSearch.error.value).toBe('')
    expect(patientSearch.meta.total).toBe(0)
    expect(patientSearch.hasSearched.value).toBe(true)
  })
})
