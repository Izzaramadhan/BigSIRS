import axios from '@/utils/axios';
import { createResourceService } from '@/services/core/createResourceService';

const baseResource = createResourceService('/logistics/mutations');

export const mutationsService = {
  ...baseResource,
  // Alias kompatibilitas untuk pemanggil lama.
  getMutations: (params = {}) => baseResource.list(params),
  getMutation: (id) => baseResource.get(id),
  createMutation: (payload) => baseResource.create(payload),
  getSummary: (params = {}) =>
    axios.get('/logistics/mutations/summary', { params }).then((response) => response.data),
  getWarehouseStocks: (params = {}) =>
    axios.get('/logistics/warehouse-stocks', { params }).then((response) => response.data),
  getWarehousesLookup: (params = {}) =>
    axios.get('/lookups/warehouses', { params }).then((response) => response.data),
  exportCsv: (params = {}) =>
    axios
      .get('/logistics/mutations/export', { params, responseType: 'blob' })
      .then((response) => response.data)
};

export default mutationsService;
