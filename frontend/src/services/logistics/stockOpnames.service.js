import axios from '@/utils/axios';
import { createResourceService } from '@/services/core/createResourceService';

const baseResource = createResourceService('/logistics/stock-opnames');

export const stockOpnamesService = {
  ...baseResource,
  /**
   * Update warehouse stock via PATCH { stock, selling_price, expiration_date }
   * (overrides default PUT in createResourceService).
   */
  update: (id, payload) =>
    axios.patch(`/logistics/stock-opnames/${id}`, payload).then((response) => response.data),

  /**
   * Get paginated direct warehouse stocks with filters ({ data, meta })
   * @param {Object} params - Query params (warehouse_id, hide_zero_stock, search, page, per_page, sort, direction)
   */
  getStockOpnames: (params = {}) => baseResource.list(params),

  /**
   * Get single warehouse stock detail by ID
   * @param {number|string} id - Stock ID
   */
  getStockOpname: (id) => baseResource.get(id),

  /**
   * Update warehouse stock (expiration_date, selling_price, stock) via PATCH
   * @param {number|string} id - Stock ID
   * @param {Object} payload - Update data { expiration_date, selling_price, stock }
   */
  updateStockOpname: (id, payload) =>
    axios.patch(`/logistics/stock-opnames/${id}`, payload).then((response) => response.data),

  /**
   * Fetch active warehouses for dropdown filters (direct array response)
   */
  getWarehousesLookup: async (params = {}) => {
    const response = await axios.get('/lookups/warehouses', { params });
    return response.data;
  },

  /**
   * Export stock opnames as CSV blob
   */
  exportCsv: async (params = {}) => {
    const response = await axios.get('/logistics/stock-opnames/export', {
      params,
      responseType: 'blob'
    });
    return response.data;
  }
};

export default stockOpnamesService;
