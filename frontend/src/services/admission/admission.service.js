import http from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const API_URL = '/admissions'
const resource = createResourceService(API_URL)

export const admissionService = {
  ...resource,
  list: (params = {}, config = {}) =>
    http.get(API_URL, { params, ...config }).then((res) => res.data),
  get: (id, config = {}) => http.get(`${API_URL}/${id}`, config).then((res) => res.data),

  // Alias kompatibilitas untuk pemanggil atau pengujian lama
  getAdmissions: (params = {}, config = {}) =>
    http.get(API_URL, { params, ...config }).then((res) => res.data),
  getAdmission: (id, config = {}) => http.get(`${API_URL}/${id}`, config).then((res) => res.data),
  createAdmission: (payload) => resource.create(payload),
  updateAdmission: (id, payload) => resource.update(id, payload),
  deleteAdmission: (id) => resource.remove(id),
}

export default admissionService
