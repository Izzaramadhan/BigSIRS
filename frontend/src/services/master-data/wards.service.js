import http from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/wards')

export const wardsService = {
  ...resource,
  getWardOptions(params = {}) {
    return http.get('/master-data/wards/options', { params }).then((res) => res.data)
  },
  // Dipertahankan sebagai alias kompatibilitas untuk caller lama.
  getWards: (params) => resource.list(params),
}
