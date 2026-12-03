import http from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/rooms')

export const roomsService = {
  ...resource,
  getRoomOptions(params = {}) {
    return http.get('/master-data/rooms/options', { params }).then((res) => res.data)
  },
  // Dipertahankan sebagai alias kompatibilitas untuk caller lama.
  getRooms: (params) => resource.list(params),
}
