import axios from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/logistics/pos-sales')

export const posSalesService = {
  ...resource,
  // Dipertahankan sebagai alias kompatibilitas untuk pemanggil lama.
  getPosSales: (params = {}) => resource.list(params),
  getPosSale: (id) => resource.get(id),
  createPosSale: (payload) => resource.create(payload),
  updatePosSale: (id, payload) => resource.update(id, payload),
  deletePosSale: (id) => resource.remove(id),
  getSummary: (params = {}) =>
    axios.get('/logistics/pos-sales/summary', { params }).then((response) => response.data),
  getFormOptions: () =>
    axios.get('/logistics/pos-sales/form-options').then((response) => response.data),
  cancelPosSale: (id, reason) =>
    axios.post(`/logistics/pos-sales/${id}/cancel`, { reason }).then((response) => response.data),
  getCustomers: (params = {}) =>
    axios.get('/logistics/pos-sales/customers', { params }).then((response) => response.data),
  getAvailableStocks: (warehouseId, params = {}, config = {}) =>
    axios
      .get(`/logistics/warehouses/${warehouseId}/available-stocks`, { params, ...config })
      .then((response) => response.data),
  addItem: (posSaleId, payload) =>
    axios.post(`/logistics/pos-sales/${posSaleId}/items`, payload).then((response) => response.data),
  updateItem: (posSaleId, itemId, payload) =>
    axios
      .put(`/logistics/pos-sales/${posSaleId}/items/${itemId}`, payload)
      .then((response) => response.data),
  deleteItem: (posSaleId, itemId) =>
    axios
      .delete(`/logistics/pos-sales/${posSaleId}/items/${itemId}`)
      .then((response) => response.data),
  exportCsv: (params = {}) =>
    axios
      .get('/logistics/pos-sales/export', { params, responseType: 'blob' })
      .then((response) => response.data),
}

export default posSalesService

