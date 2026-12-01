import http from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/patients')

export const patientService = {
  ...resource,
  // Endpoint pencarian/daftar pasien menggunakan GET /patients/search
  list: (params = {}, config = {}) =>
    http.get('/patients/search', { params, ...config }).then((res) => res.data),
  remove: (id, reason = '') =>
    http.delete(`/patients/${id}`, { data: { reason } }).then((res) => res.data),
  getAdmissions: (id, params = {}) =>
    http.get(`/patients/${id}/admissions`, { params }).then((res) => res.data),
  getTimeline: (id, params = {}) =>
    http.get(`/patients/${id}/timeline`, { params }).then((res) => res.data),

  // Alias kompatibilitas untuk pemanggil lama (mis. modul Admisi sebelum dimigrasi)
  searchPatients: (params = {}, config = {}) => http.get('/patients/search', { params, ...config }),
  getPatient: (id, config = {}) => http.get(`/patients/${id}`, config),
  getPatientAdmissions: (id, params = {}) => http.get(`/patients/${id}/admissions`, { params }),
  getPatientTimeline: (id, params = {}) => http.get(`/patients/${id}/timeline`, { params }),
  createPatient: (payload) => http.post('/patients', payload),
  updatePatient: (id, payload) => http.put(`/patients/${id}`, payload),
  deletePatient: (id, reason = '') => http.delete(`/patients/${id}`, { data: { reason } }),
}

export default patientService
