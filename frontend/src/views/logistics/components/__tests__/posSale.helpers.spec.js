import { describe, it, expect } from 'vitest';
import {
  PER_PAGE_OPTIONS,
  buildPosDetailItemPayload,
  buildPosSaleHeaderPayload,
  calculatePosDetailPreviewSubtotal,
  calculatePosSaleDetailTotal,
  extractDateOnly,
  extractFirstPosFieldError,
  filterPosSaleDetailItems,
  formatNumberID,
  formatPosSaleDate,
  formatPosSaleRowLabel,
  formatPosStockExceededMessage,
  formatRupiah,
  getPosSaleCustomerName,
  getPosSaleItemUnitPrice,
  getPosSaleStatusTone,
  isValidCalendarYmd,
  mapPosDetailItemApiErrors,
  mapPosSaleApiErrors,
  mapPosSaleFormApiErrors,
  normalizeCustomerOptions,
  normalizeWarehouseOptions,
  resolveDefaultWarehouseOption,
  validatePosDetailAddItem,
  validatePosSaleHeaderForm
} from '../posSale.helpers';

describe('posSale.helpers', () => {
  it('exposes standard per-page options and currency formatters', () => {
    expect(PER_PAGE_OPTIONS).toEqual([10, 25, 50, 100]);
    expect(formatNumberID(125000)).toBe('125.000');
    expect(formatNumberID('bad')).toBe('0');
    expect(formatRupiah(125000)).toBe('Rp 125.000');
  });

  it('validates YYYY-MM-DD calendar dates safely without timezone rollover bugs', () => {
    expect(isValidCalendarYmd('2026-11-30')).toBe(true);
    expect(isValidCalendarYmd('2024-02-29')).toBe(true);
    expect(isValidCalendarYmd('2026-02-30')).toBe(false);
    expect(isValidCalendarYmd('30-11-2026')).toBe(false);
    expect(isValidCalendarYmd('')).toBe(false);
    expect(extractDateOnly('2026-11-30T10:20:00Z')).toBe('2026-11-30');
    expect(extractDateOnly('2026-11-30 14:00:00')).toBe('2026-11-30');
  });

  it('formats POS sale dates and accessible row labels cleanly', () => {
    expect(formatPosSaleDate({ formattedDate: '30-11-2026' })).toBe('30-11-2026');
    expect(formatPosSaleDate({ date: '2026-11-30' })).toBe('30-11-2026');
    expect(formatPosSaleDate({})).toBe('-');

    expect(getPosSaleCustomerName({ pembeli: 'Budi Santoso' })).toBe('Budi Santoso');
    expect(getPosSaleCustomerName({ customer_name: 'Rina' })).toBe('Rina');
    expect(getPosSaleCustomerName(null)).toBe('-');

    expect(formatPosSaleRowLabel({ pembeli: 'Budi', date: '2026-11-30' })).toBe('Budi (30-11-2026)');
  });

  it('maps status, payment method, and customer tones', () => {
    expect(getPosSaleStatusTone('Lunas', 'status')).toBe('success');
    expect(getPosSaleStatusTone('Draft', 'status')).toBe('warning');
    expect(getPosSaleStatusTone('Dibatalkan', 'status')).toBe('danger');
    expect(getPosSaleStatusTone('QRIS', 'payment')).toBe('primary');
    expect(getPosSaleStatusTone('Tunai', 'payment')).toBe('success');
    expect(getPosSaleStatusTone('Debit BCA', 'payment')).toBe('neutral');
    expect(getPosSaleStatusTone('Staf RS', 'customer')).toBe('primary');
    expect(getPosSaleStatusTone('Pasien Rawat Jalan', 'customer')).toBe('success');
  });

  it('normalizes customers & warehouses and validates/builds header form payloads', () => {
    expect(normalizeCustomerOptions(['Umum', { id: 9, customerName: 'Budi', code: 'C09' }])).toEqual([
      { id: 1, name: 'Umum', code: '' },
      { id: 9, name: 'Budi', code: 'C09' }
    ]);
    expect(normalizeWarehouseOptions([{ id: 3, nama: 'Apotek Depan' }, null])).toEqual([
      { id: 3, name: 'Apotek Depan' }
    ]);

    expect(validatePosSaleHeaderForm({ date: '', customerName: '' })).toEqual({
      date: 'Tanggal transaksi wajib diisi.',
      customerName: 'Nama pembeli wajib dipilih atau diisi.'
    });
    expect(validatePosSaleHeaderForm({ date: '2026-02-30', customerName: 'Umum' }).date).toContain('tidak valid');
    expect(validatePosSaleHeaderForm({ date: '2026-11-30', customerName: 'Umum' })).toEqual({});

    expect(buildPosSaleHeaderPayload({ date: '2026-11-30', customerId: 5, customerName: 'Andi' })).toEqual({
      transaction_date: '2026-11-30',
      date: '2026-11-30',
      customer_id: 5,
      customerId: 5,
      customer_name: 'Andi',
      customerName: 'Andi',
      pembeli: 'Andi'
    });
  });

  it('calculates detail preview subtotal, validates stock cap, and builds item payload', () => {
    const stock = {
      selling_price: 15000,
      unit_name: 'Box',
      batch_number: 'B-10',
      expiry_date: '2027-01-01'
    };
    expect(calculatePosDetailPreviewSubtotal(stock, 4)).toBe(60000);
    expect(validatePosDetailAddItem({ warehouseId: 1, medicineId: 2, quantity: 10, maxAvailableStock: 5 })).toEqual({
      quantity: 'Jumlah melebihi stok yang tersedia (Maks. 5).'
    });
    expect(
      buildPosDetailItemPayload({
        warehouseId: 1,
        stockId: 99,
        medicineId: 2,
        quantity: 3,
        selectedMedicine: stock,
        notes: 'OTC'
      })
    ).toEqual({
      warehouse_id: 1,
      warehouse_stock_id: 99,
      medicine_id: 2,
      quantity: 3,
      price: 15000,
      unit_price: 15000,
      unit: 'Box',
      batch_number: 'B-10',
      expired_date: '2027-01-01',
      notes: 'OTC'
    });
  });

  it('maps API 422 snake_case errors for forms and detail items', () => {
    const mapped = mapPosSaleApiErrors({
      transaction_date: ['Tanggal tidak valid'],
      customer_name: ['Nama pembeli wajib diisi'],
      qty: ['Stok gudang tidak mencukupi']
    });
    expect(mapped.transactionDate).toBe('Tanggal tidak valid');
    expect(mapped.customerName).toBe('Nama pembeli wajib diisi');
    expect(mapped.quantity).toBe('Stok gudang tidak mencukupi');

    expect(
      mapPosSaleFormApiErrors({
        date: ['Tanggal transaksi melewati batas'],
        pembeli: ['Nama pembeli terlalu panjang']
      })
    ).toEqual({
      date: 'Tanggal transaksi melewati batas',
      customerName: 'Nama pembeli terlalu panjang'
    });

    expect(
      mapPosDetailItemApiErrors({
        warehouse_id: ['Gudang tidak ditemukan'],
        warehouse_stock_id: ['Batch stok tidak aktif'],
        quantity: ['Stok kurang']
      })
    ).toEqual({
      warehouseId: 'Gudang tidak ditemukan',
      medicineId: 'Batch stok tidak aktif',
      quantity: 'Stok kurang'
    });
  });

  it('computes detail table totals, filters items, and resolves default warehouse helpers', () => {
    expect(getPosSaleItemUnitPrice({ unitPrice: 12500 })).toBe(12500);
    expect(getPosSaleItemUnitPrice({ price: 9000 })).toBe(9000);
    expect(getPosSaleItemUnitPrice(null)).toBe(0);

    const detailItems = [
      { id: 1, medicineName: 'Paracetamol 500mg', warehouseName: 'Gudang Utama', subtotal: 20000 },
      { id: 2, medicineName: 'Amoxicillin 500mg', warehouseName: 'Depo IGD', subtotal: 35000 }
    ];
    expect(filterPosSaleDetailItems(detailItems, '')).toHaveLength(2);
    expect(filterPosSaleDetailItems(detailItems, 'igd')).toHaveLength(1);
    expect(calculatePosSaleDetailTotal({ totalAmount: 75000, items: detailItems })).toBe(75000);
    expect(calculatePosSaleDetailTotal({ items: detailItems })).toBe(55000);

    const warehouses = [{ id: 1, name: 'Gudang Utama' }, { id: 5, name: 'Apotek Depan' }];
    expect(resolveDefaultWarehouseOption(warehouses, 5)).toEqual({ id: 5, name: 'Apotek Depan' });
    expect(resolveDefaultWarehouseOption(warehouses, 999)).toEqual({ id: 1, name: 'Gudang Utama' });
    expect(resolveDefaultWarehouseOption([])).toBeNull();

    expect(formatPosStockExceededMessage({ unit_name: 'Strip' }, 4)).toBe(
      'Jumlah melebihi stok (Maks. 4 Strip).'
    );
    expect(extractFirstPosFieldError(['Error pertama', 'Error kedua'])).toBe('Error pertama');
    expect(extractFirstPosFieldError('Pesan tunggal')).toBe('Pesan tunggal');
  });
});
