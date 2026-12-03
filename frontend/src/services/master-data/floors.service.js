import http from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/floors')

export const floorsService = {
  ...resource,
  getFloorOptions(params = {}) {
    return http.get('/master-data/floors/options', { params }).then((res) => res.data)
  },
  // Dipertahankan sebagai alias kompatibilitas untuk caller lama.
  getFloors: (params) => resource.list(params),
}
