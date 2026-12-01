import http from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const API_URL = '/billings'
const { list: resourceList, get: resourceGet } = createResourceService(API_URL)

export const billingService = {
  list: (params = {}, config = {}) =>
    Object.keys(config).length > 0
      ? http.get(API_URL, { params, ...config }).then((res) => res.data)
      : resourceList(params),

  get: (visitId, config = {}) =>
    Object.keys(config).length > 0
      ? http.get(`${API_URL}/${visitId}`, config).then((res) => res.data)
      : resourceGet(visitId),

  getBillings: (params = {}, config = {}) => billingService.list(params, config),
  getBilling: (visitId, config = {}) => billingService.get(visitId, config),
}

export default billingService
