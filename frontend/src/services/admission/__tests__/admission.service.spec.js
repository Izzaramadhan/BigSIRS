import { beforeEach, describe, expect, it, vi } from 'vitest'
import http from '@/utils/axios'
import admissionService from '../admission.service'

vi.mock('@/utils/axios', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}))

describe('admissionService', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('memanggil GET /admissions via list dan mengembalikan payload { data, meta } ter-unwrap', async () => {
    const mockPayload = {
      data: [{ id: 101, patient_name: 'Budi Santoso' }],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 },
    }
    http.get.mockResolvedValueOnce({ data: mockPayload })

    const controller = new AbortController()
    const result = await admissionService.list(
      { page: 1, per_page: 10, guarantor: '3' },
      { signal: controller.signal },
    )

    expect(http.get).toHaveBeenCalledWith('/admissions', {
      params: { page: 1, per_page: 10, guarantor: '3' },
      signal: controller.signal,
    })
    expect(result).toEqual(mockPayload)
  })

  it('memanggil get, create, update, remove dan alias kompatibilitas dengan res.data ter-unwrap', async () => {
    http.get.mockResolvedValueOnce({ data: { data: { id: 55 } } })
    expect(await admissionService.get(55)).toEqual({ data: { id: 55 } })
    expect(http.get).toHaveBeenLastCalledWith('/admissions/55', {})

    http.post.mockResolvedValueOnce({ data: { data: { id: 56 } } })
    expect(await admissionService.create({ patient_id: 10 })).toEqual({ data: { id: 56 } })
    expect(http.post).toHaveBeenLastCalledWith('/admissions', { patient_id: 10 })

    http.put.mockResolvedValueOnce({ data: { data: { id: 56 } } })
    expect(await admissionService.update(56, { polyclinic_id: 3 })).toEqual({ data: { id: 56 } })
    expect(http.put).toHaveBeenLastCalledWith('/admissions/56', { polyclinic_id: 3 })

    http.delete.mockResolvedValueOnce({ data: { success: true } })
    expect(await admissionService.remove(56)).toEqual({ success: true })
    expect(http.delete).toHaveBeenLastCalledWith('/admissions/56')
  })
})
