import { describe, it, expect, vi, beforeEach } from 'vitest';
import invoicesService from '../invoices.service';
import axios from '@/utils/axios';

vi.mock('@/utils/axios', () => ({
  default: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn()
  }
}));

describe('InvoicesService', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('calls createResourceService canonical CRUD methods (list, get, create, update, remove)', async () => {
    const mockPage = { data: [{ id: 1, invoiceNumber: 'FKT-001' }], meta: { current_page: 1, last_page: 1, total: 1 } };
    axios.get.mockResolvedValueOnce({ data: mockPage });
    expect(await invoicesService.list({ page: 1 })).toEqual(mockPage);
    expect(axios.get).toHaveBeenCalledWith('/logistics/invoices', { params: { page: 1 } });

    axios.get.mockResolvedValueOnce({ data: { id: 5 } });
    expect(await invoicesService.get(5)).toEqual({ id: 5 });
    expect(axios.get).toHaveBeenCalledWith('/logistics/invoices/5');

    axios.post.mockResolvedValueOnce({ data: { id: 9 } });
    expect(await invoicesService.create({ invoiceNumber: 'FKT-009' })).toEqual({ id: 9 });
    expect(axios.post).toHaveBeenCalledWith('/logistics/invoices', { invoiceNumber: 'FKT-009' });

    axios.put.mockResolvedValueOnce({ data: { id: 9, status: 'Lunas' } });
    expect(await invoicesService.update(9, { status: 'Lunas' })).toEqual({ id: 9, status: 'Lunas' });
    expect(axios.put).toHaveBeenCalledWith('/logistics/invoices/9', { status: 'Lunas' });

    axios.delete.mockResolvedValueOnce({ data: { success: true } });
    expect(await invoicesService.remove(9)).toEqual({ success: true });
    expect(axios.delete).toHaveBeenCalledWith('/logistics/invoices/9');
  });

  it('calls getInvoices alias with correct endpoint and parameters', async () => {
    const mockData = { data: [{ id: 1, invoiceNumber: 'FKT-001' }] };
    axios.get.mockResolvedValueOnce({ data: mockData });

    const params = { page: 1, per_page: 10, search: 'KF' };
    const result = await invoicesService.getInvoices(params);

    expect(axios.get).toHaveBeenCalledWith('/logistics/invoices', { params });
    expect(result).toEqual(mockData);
  });

  it('calls getSummary endpoint', async () => {
    const mockSummary = { totalCount: 10, totalAmount: 5000000 };
    axios.get.mockResolvedValueOnce({ data: mockSummary });

    const result = await invoicesService.getSummary();

    expect(axios.get).toHaveBeenCalledWith('/logistics/invoices/summary', { params: {} });
    expect(result).toEqual(mockSummary);
  });

  it('calls getInvoice by ID', async () => {
    const mockInvoice = { id: 5, invoiceNumber: 'FKT-005' };
    axios.get.mockResolvedValueOnce({ data: mockInvoice });

    const result = await invoicesService.getInvoice(5);

    expect(axios.get).toHaveBeenCalledWith('/logistics/invoices/5');
    expect(result).toEqual(mockInvoice);
  });

  it('calls createInvoice with correct payload', async () => {
    const payload = { invoiceNumber: 'FKT-NEW', totalAmount: 1000000 };
    axios.post.mockResolvedValueOnce({ data: { id: 99, ...payload } });

    const result = await invoicesService.createInvoice(payload);

    expect(axios.post).toHaveBeenCalledWith('/logistics/invoices', payload);
    expect(result.id).toBe(99);
  });

  it('calls updateInvoice with correct endpoint and payload', async () => {
    const payload = { invoiceNumber: 'FKT-EDITED', status: 'Lunas' };
    axios.put.mockResolvedValueOnce({ data: { id: 12, ...payload } });

    const result = await invoicesService.updateInvoice(12, payload);

    expect(axios.put).toHaveBeenCalledWith('/logistics/invoices/12', payload);
    expect(result.status).toBe('Lunas');
  });

  it('calls deleteInvoice with correct ID', async () => {
    axios.delete.mockResolvedValueOnce({ data: { success: true } });

    const result = await invoicesService.deleteInvoice(12);

    expect(axios.delete).toHaveBeenCalledWith('/logistics/invoices/12');
    expect(result.success).toBe(true);
  });

  it('calls getSuppliersLookup with all=1 parameter', async () => {
    const mockSuppliers = [{ id: 1, name: 'PT Supplier' }];
    axios.get.mockResolvedValueOnce({ data: mockSuppliers });

    const result = await invoicesService.getSuppliersLookup();

    expect(axios.get).toHaveBeenCalledWith('/lookups/suppliers', {
      params: { all: 1 }
    });
    expect(result).toEqual(mockSuppliers);
  });

  it('calls getMedicinesLookup with all=1 parameter', async () => {
    const mockMedicines = [{ id: 1, name: 'Paracetamol' }];
    axios.get.mockResolvedValueOnce({ data: mockMedicines });

    const result = await invoicesService.getMedicinesLookup();

    expect(axios.get).toHaveBeenCalledWith('/lookups/medicines', {
      params: { all: 1 }
    });
    expect(result).toEqual(mockMedicines);
  });

  it('calls getWarehousesLookup endpoint', async () => {
    const mockWarehouses = [{ id: 1, name: 'Gudang Utama' }];
    axios.get.mockResolvedValueOnce({ data: mockWarehouses });

    const result = await invoicesService.getWarehousesLookup();

    expect(axios.get).toHaveBeenCalledWith('/lookups/warehouses', {
      params: {}
    });
    expect(result).toEqual(mockWarehouses);
  });

  it('calls exportCsv with responseType blob', async () => {
    const mockBlob = new Blob(['test,csv'], { type: 'text/csv' });
    axios.get.mockResolvedValueOnce({ data: mockBlob });

    const result = await invoicesService.exportCsv();

    expect(axios.get).toHaveBeenCalledWith('/logistics/invoices/export', {
      responseType: 'blob'
    });
    expect(result).toEqual(mockBlob);
  });

  it('forwards active filter params when exportCsv is called with filters', async () => {
    const mockBlob = new Blob(['test,csv'], { type: 'text/csv' });
    axios.get.mockResolvedValueOnce({ data: mockBlob });

    const params = { status: 'Lunas', search: 'FKT-002' };
    const result = await invoicesService.exportCsv(params);

    expect(axios.get).toHaveBeenCalledWith('/logistics/invoices/export', {
      params,
      responseType: 'blob'
    });
    expect(result).toEqual(mockBlob);
  });
});
