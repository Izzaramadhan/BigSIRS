import { describe, it, expect, vi, beforeEach } from 'vitest'
import patientService from '../patient.service'
import http from '@/utils/axios'

vi.mock('@/utils/axios', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}))

describe('patientService', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('memanggil GET /patients/search via list dan mengembalikan payload { data, meta }', async () => {
    const mockPayload = {
      data: [{ id: 1, name: 'Budi' }],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 },
    }
    http.get.mockResolvedValueOnce({ data: mockPayload })

    const controller = new AbortController()
    const result = await patientService.list({ page: 1, q: 'Budi' }, { signal: controller.signal })

    expect(http.get).toHaveBeenCalledWith('/patients/search', {
      params: { page: 1, q: 'Budi' },
      signal: controller.signal,
    })
    expect(result).toEqual(mockPayload)
  })

  it('memanggil get, create, update, remove, getAdmissions, dan getTimeline dengan res.data terunwrap', async () => {
    http.get.mockResolvedValueOnce({ data: { data: { id: 10 } } })
    expect(await patientService.get(10)).toEqual({ data: { id: 10 } })
    expect(http.get).toHaveBeenLastCalledWith('/patients/10')

    http.post.mockResolvedValueOnce({ data: { data: { id: 11 } } })
    expect(await patientService.create({ name: 'Ani' })).toEqual({ data: { id: 11 } })
    expect(http.post).toHaveBeenLastCalledWith('/patients', { name: 'Ani' })

    http.put.mockResolvedValueOnce({ data: { data: { id: 11 } } })
    expect(await patientService.update(11, { name: 'Ani Updated' })).toEqual({ data: { id: 11 } })
    expect(http.put).toHaveBeenLastCalledWith('/patients/11', { name: 'Ani Updated' })

    http.delete.mockResolvedValueOnce({ data: { success: true } })
    expect(await patientService.remove(11, 'Duplikat')).toEqual({ success: true })
    expect(http.delete).toHaveBeenLastCalledWith('/patients/11', { data: { reason: 'Duplikat' } })

    http.get.mockResolvedValueOnce({ data: { data: [{ id: 5 }] } })
    expect(await patientService.getAdmissions(10, { per_page: 50 })).toEqual({ data: [{ id: 5 }] })
    expect(http.get).toHaveBeenLastCalledWith('/patients/10/admissions', {
      params: { per_page: 50 },
    })

    http.get.mockResolvedValueOnce({ data: { data: [{ id: 'ev-1' }] } })
    expect(await patientService.getTimeline(10)).toEqual({ data: [{ id: 'ev-1' }] })
    expect(http.get).toHaveBeenLastCalledWith('/patients/10/timeline', { params: {} })
  })

  it('mempertahankan alias kompatibilitas untuk modul yang belum dimigrasi', async () => {
    const rawResponse = { data: { data: { id: 7 } } }
    http.get.mockResolvedValueOnce(rawResponse)
    expect(await patientService.getPatient(7)).toBe(rawResponse)

    const rawSearch = { data: { data: [], meta: {} } }
    http.get.mockResolvedValueOnce(rawSearch)
    expect(await patientService.searchPatients({ page: 1 })).toBe(rawSearch)
  })
})
