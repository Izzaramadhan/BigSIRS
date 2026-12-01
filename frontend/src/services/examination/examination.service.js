import http from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const API_URL = '/examinations'
const { list: resourceList, get: resourceGet } = createResourceService(API_URL)

export const examinationService = {
  list: (params = {}, config = {}) =>
    Object.keys(config).length > 0
      ? http.get(API_URL, { params, ...config }).then((res) => res.data)
      : resourceList(params),

  get: (id, config = {}) =>
    Object.keys(config).length > 0
      ? http.get(`${API_URL}/${id}`, config).then((res) => res.data)
      : resourceGet(id),

  // Alias kompatibilitas untuk caller / unit test lama
  getExaminations: (params = {}, config = {}) => examinationService.list(params, config),
  getExamination: (id, config = {}) => examinationService.get(id, config),

  updateStatus: (id, status) =>
    http.put(`${API_URL}/${id}/status`, { status }).then((res) => res.data),

  saveVitals: (id, payload) =>
    http.put(`${API_URL}/${id}/vitals`, payload).then((res) => res.data),

  saveClinical: (id, payload) =>
    http.put(`${API_URL}/${id}/clinical`, payload).then((res) => res.data),

  getAllergies: (id) => http.get(`${API_URL}/${id}/allergies`).then((res) => res.data),

  saveAllergies: (id, payload) =>
    http.put(`${API_URL}/${id}/allergies`, payload).then((res) => res.data),

  addDiagnosis: (id, payload) =>
    http.post(`${API_URL}/${id}/diagnoses`, payload).then((res) => res.data),

  deleteDiagnosis: (id, diagnosisId) =>
    http.delete(`${API_URL}/${id}/diagnoses/${diagnosisId}`).then((res) => res.data),

  addProcedure: (id, payload) =>
    http.post(`${API_URL}/${id}/procedures`, payload).then((res) => res.data),

  deleteProcedure: (id, procedureId) =>
    http.delete(`${API_URL}/${id}/procedures/${procedureId}`).then((res) => res.data),

  savePrescription: (id, payload) =>
    http.post(`${API_URL}/${id}/prescriptions`, payload).then((res) => res.data),

  saveLabOrder: (id, payload) =>
    http.post(`${API_URL}/${id}/labs`, payload).then((res) => res.data),

  saveRadiologyOrder: (id, payload) =>
    http.post(`${API_URL}/${id}/radiologies`, payload).then((res) => res.data),
}

export default examinationService
