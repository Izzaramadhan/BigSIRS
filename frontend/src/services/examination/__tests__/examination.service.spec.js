import { beforeEach, describe, expect, it, vi } from 'vitest'
import http from '@/utils/axios'
import examinationService from '../examination.service'

vi.mock('@/utils/axios', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}))

describe('examinationService', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('memanggil GET /examinations via list dan get dengan payload res.data ter-unwrap', async () => {
    const paginated = {
      data: [{ id: 101, patient_name: 'Suryo Broto' }],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 1, from: 1, to: 1 },
    }
    http.get.mockResolvedValueOnce({ data: paginated })

    expect(await examinationService.list({ page: 1, per_page: 10 })).toEqual(paginated)
    expect(http.get).toHaveBeenLastCalledWith('/examinations', { params: { page: 1, per_page: 10 } })

    http.get.mockResolvedValueOnce({ data: { data: { id: 101 } } })
    expect(await examinationService.get(101)).toEqual({ data: { id: 101 } })
    expect(http.get).toHaveBeenLastCalledWith('/examinations/101')
  })

  it('memanggil endpoint klinis (status, alergi, vital, klinis, diagnosis, tindakan, resep, lab, radiologi) dan tidak menyertakan saveSurgeryReport palsu', async () => {
    expect('saveSurgeryReport' in examinationService).toBe(false)

    http.put.mockResolvedValue({ data: { success: true } })
    http.post.mockResolvedValue({ data: { success: true, data: { id: 5 } } })
    http.delete.mockResolvedValue({ data: { success: true } })
    http.get.mockResolvedValue({ data: { status: 'success', data: { allergy_note: 'Debu' } } })

    await examinationService.updateStatus(101, 'Sedang Diperiksa')
    expect(http.put).toHaveBeenCalledWith('/examinations/101/status', { status: 'Sedang Diperiksa' })

    await examinationService.saveAllergies(101, { allergy_note: 'Debu' })
    expect(http.put).toHaveBeenCalledWith('/examinations/101/allergies', { allergy_note: 'Debu' })

    await examinationService.saveVitals(101, { systole: '120' })
    expect(http.put).toHaveBeenCalledWith('/examinations/101/vitals', { systole: '120' })

    await examinationService.saveClinical(101, { subjective: 'Demam' })
    expect(http.put).toHaveBeenCalledWith('/examinations/101/clinical', { subjective: 'Demam' })

    await examinationService.addDiagnosis(101, { diagnosis_id: 1 })
    expect(http.post).toHaveBeenCalledWith('/examinations/101/diagnoses', { diagnosis_id: 1 })
    await examinationService.deleteDiagnosis(101, 5)
    expect(http.delete).toHaveBeenCalledWith('/examinations/101/diagnoses/5')

    await examinationService.addProcedure(101, { procedure_id: 2 })
    expect(http.post).toHaveBeenCalledWith('/examinations/101/procedures', { procedure_id: 2 })
    await examinationService.deleteProcedure(101, 7)
    expect(http.delete).toHaveBeenCalledWith('/examinations/101/procedures/7')

    await examinationService.savePrescription(101, { items: [{ medicine_name: 'Paracetamol', quantity: 10 }] })
    expect(http.post).toHaveBeenCalledWith('/examinations/101/prescriptions', {
      items: [{ medicine_name: 'Paracetamol', quantity: 10 }],
    })

    await examinationService.saveLabOrder(101, { items: [{ name: 'Ureum', item_id: 3 }] })
    expect(http.post).toHaveBeenCalledWith('/examinations/101/labs', {
      items: [{ name: 'Ureum', item_id: 3 }],
    })

    await examinationService.saveRadiologyOrder(101, { items: [{ name: 'Panoramik', item_id: 4 }] })
    expect(http.post).toHaveBeenCalledWith('/examinations/101/radiologies', {
      items: [{ name: 'Panoramik', item_id: 4 }],
    })
  })
})
