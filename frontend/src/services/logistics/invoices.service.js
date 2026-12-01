import axios from '@/utils/axios'
import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/logistics/invoices')

export const invoicesService = {
  ...resource,
  // Dipertahankan sebagai alias kompatibilitas untuk pemanggil lama.
  getInvoices: (params = {}) => resource.list(params),
  getInvoice: (id) => resource.get(id),
  createInvoice: (payload) => resource.create(payload),
  updateInvoice: (id, payload) => resource.update(id, payload),
  deleteInvoice: (id) => resource.remove(id),
  getSummary: (params = {}) =>
    axios.get('/logistics/invoices/summary', { params }).then((response) => response.data),
  getSuppliersLookup: (params = {}) =>
    axios
      .get('/lookups/suppliers', { params: { all: 1, ...params } })
      .then((response) => response.data),
  getMedicinesLookup: (params = {}) =>
    axios
      .get('/lookups/medicines', { params: { all: 1, ...params } })
      .then((response) => response.data),
  getWarehousesLookup: (params = {}) =>
    axios.get('/lookups/warehouses', { params }).then((response) => response.data),
  exportCsv: (params = {}) => {
    const config = { responseType: 'blob' }
    if (params && Object.keys(params).length > 0) {
      config.params = params
    }
    return axios.get('/logistics/invoices/export', config).then((response) => response.data)
  },
}

export default invoicesService
