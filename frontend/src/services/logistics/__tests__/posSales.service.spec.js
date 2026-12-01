import { describe, it, expect, vi, beforeEach } from 'vitest';
import posSalesService from '../posSales.service';
import axios from '@/utils/axios';

vi.mock('@/utils/axios', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn()
  }
}));

describe('PosSalesService', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('calls createResourceService standard CRUD methods (list, get, create, update, remove) and aliases', async () => {
    const mockPage = { data: [{ id: 1 }], meta: { current_page: 1, last_page: 1, total: 1 } };
    axios.get.mockResolvedValueOnce({ data: mockPage });
    expect(await posSalesService.list({ page: 1 })).toEqual(mockPage);
    expect(axios.get).toHaveBeenCalledWith('/logistics/pos-sales', { params: { page: 1 } });

    axios.get.mockResolvedValueOnce({ data: mockPage });
    expect(await posSalesService.getPosSales({ page: 2 })).toEqual(mockPage);
    expect(axios.get).toHaveBeenCalledWith('/logistics/pos-sales', { params: { page: 2 } });

    axios.get.mockResolvedValueOnce({ data: { data: { id: 7 } } });
    expect(await posSalesService.get(7)).toEqual({ data: { id: 7 } });
    expect(axios.get).toHaveBeenCalledWith('/logistics/pos-sales/7');

    axios.post.mockResolvedValueOnce({ data: { data: { id: 10, status: 'Draft' } } });
    expect(await posSalesService.create({ pembeli: 'Pasien A' })).toEqual({ data: { id: 10, status: 'Draft' } });
    expect(axios.post).toHaveBeenCalledWith('/logistics/pos-sales', { pembeli: 'Pasien A' });

    axios.put.mockResolvedValueOnce({ data: { data: { id: 10, pembeli: 'Pasien B' } } });
    expect(await posSalesService.update(10, { pembeli: 'Pasien B' })).toEqual({ data: { id: 10, pembeli: 'Pasien B' } });
    expect(axios.put).toHaveBeenCalledWith('/logistics/pos-sales/10', { pembeli: 'Pasien B' });

    axios.delete.mockResolvedValueOnce({ data: { success: true } });
    expect(await posSalesService.remove(10)).toEqual({ success: true });
    expect(axios.delete).toHaveBeenCalledWith('/logistics/pos-sales/10');
  });

  it('calls custom POS sales endpoints cleanly', async () => {
    axios.get.mockResolvedValueOnce({ data: { data: { todayTransactions: '5' } } });
    await posSalesService.getSummary();
    expect(axios.get).toHaveBeenCalledWith('/logistics/pos-sales/summary', { params: {} });

    axios.get.mockResolvedValueOnce({ data: { data: { warehouses: [] } } });
    await posSalesService.getFormOptions();
    expect(axios.get).toHaveBeenCalledWith('/logistics/pos-sales/form-options');

    axios.get.mockResolvedValueOnce({ data: { data: [] } });
    await posSalesService.getCustomers({ search: 'Budi' });
    expect(axios.get).toHaveBeenCalledWith('/logistics/pos-sales/customers', { params: { search: 'Budi' } });

    axios.get.mockResolvedValueOnce({ data: { data: [] } });
    await posSalesService.getAvailableStocks(3, { search: 'Para', issue_date: '2026-11-30' });
    expect(axios.get).toHaveBeenCalledWith('/logistics/warehouses/3/available-stocks', {
      params: { search: 'Para', issue_date: '2026-11-30' }
    });

    axios.post.mockResolvedValueOnce({ data: { data: { status: 'Dibatalkan' } } });
    await posSalesService.cancelPosSale(7, 'Batal');
    expect(axios.post).toHaveBeenCalledWith('/logistics/pos-sales/7/cancel', { reason: 'Batal' });

    axios.post.mockResolvedValueOnce({ data: { data: { id: 11 } } });
    await posSalesService.addItem(7, { quantity: 2 });
    expect(axios.post).toHaveBeenCalledWith('/logistics/pos-sales/7/items', { quantity: 2 });

    axios.put.mockResolvedValueOnce({ data: { data: { id: 11, quantity: 3 } } });
    await posSalesService.updateItem(7, 11, { quantity: 3 });
    expect(axios.put).toHaveBeenCalledWith('/logistics/pos-sales/7/items/11', { quantity: 3 });

    axios.delete.mockResolvedValueOnce({ data: { success: true } });
    await posSalesService.deleteItem(7, 11);
    expect(axios.delete).toHaveBeenCalledWith('/logistics/pos-sales/7/items/11');

    const mockBlob = new Blob(['a,b'], { type: 'text/csv' });
    axios.get.mockResolvedValueOnce({ data: mockBlob });
    expect(await posSalesService.exportCsv({ startDate: '2026-11-01' })).toEqual(mockBlob);
    expect(axios.get).toHaveBeenCalledWith('/logistics/pos-sales/export', {
      params: { startDate: '2026-11-01' },
      responseType: 'blob'
    });
  });
});
