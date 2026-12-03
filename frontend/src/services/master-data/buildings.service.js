import http from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/buildings')

export const buildingsService = {
  ...resource,
  getBuildingOptions(params = {}) {
    return http.get('/master-data/buildings/options', { params }).then((res) => res.data)
  },
  // Dipertahankan sebagai alias kompatibilitas untuk caller lama.
  getBuildings: (params) => resource.list(params),
}
