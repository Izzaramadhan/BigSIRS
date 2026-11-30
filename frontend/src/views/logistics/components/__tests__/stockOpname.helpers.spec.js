import { describe, expect, it } from 'vitest';
import {
  createStockOpnameEditForm,
  formatBatchNumber,
  formatEditModalSubtitle,
  formatExpirationDisplay,
  formatMedicineName,
  formatPreviousStockText,
  formatRupiah,
  formatStockQuantity,
  formatStockRowEditLabel,
  formatUnitName,
  formatWarehouseName,
  getExpirationBadgeTone,
  mapStockOpnameApiErrors,
  parseDecimalInput,
  toStockOpnamePatchPayload,
  validateStockOpnameEditForm
} from '../stockOpname.helpers';

describe('stockOpname.helpers (pure logic without Vue)', () => {
  it('formats rupiah, integer/decimal stock, names, badges, and row action labels cleanly', () => {
    expect(formatRupiah(1000)).toBe('Rp1.000');
    expect(formatRupiah(0)).toBe('Rp0');
    expect(formatStockQuantity(500)).toBe('500');
    expect(formatStockQuantity(12.5)).toBe('12,5');
    expect(formatStockQuantity(0)).toBe('0');

    const row = {
      id: 9,
      warehouse: { id: 2, name: 'Apotek Rajal' },
      medicine: { id: 10, code: 'OBT01', name: 'Paracetamol 500mg' },
      unit: { id: 1, name: 'Tablet' },
      batch_number: 'BATCH-99',
      expiration_date_display: '31/12/2027',
      stock: 15.25,
      is_expired: false,
      is_expiring_soon: true
    };

    expect(formatWarehouseName(row)).toBe('Apotek Rajal');
    expect(formatMedicineName(row)).toBe('Paracetamol 500mg');
    expect(formatUnitName(row)).toBe('Tablet');
    expect(formatBatchNumber(row)).toBe('BATCH-99');
    expect(formatExpirationDisplay(row)).toBe('31/12/2027');
    expect(getExpirationBadgeTone(row)).toBe('warning');
    expect(getExpirationBadgeTone({ is_expired: true })).toBe('danger');
    expect(getExpirationBadgeTone({})).toBe('neutral');
    expect(formatStockRowEditLabel(row)).toBe('Paracetamol 500mg (Batch BATCH-99 - Apotek Rajal)');
    expect(formatEditModalSubtitle(row)).toBe('Paracetamol 500mg (Batch: BATCH-99)');
    expect(formatPreviousStockText(row)).toBe('Stok sebelumnya: 15,25 Tablet');
  });

  it('parses decimals and preserves empty strings as null without coercing empty to zero', () => {
    expect(parseDecimalInput('')).toBeNull();
    expect(parseDecimalInput('   ')).toBeNull();
    expect(parseDecimalInput(null)).toBeNull();
    expect(parseDecimalInput(undefined)).toBeNull();
    expect(parseDecimalInput(0)).toBe(0);
    expect(parseDecimalInput('0')).toBe(0);
    expect(parseDecimalInput('12.5')).toBe(12.5);
    expect(parseDecimalInput(0.75)).toBe(0.75);
    expect(Number.isNaN(parseDecimalInput('abc'))).toBe(true);
  });

  it('initializes edit form capturing row ID and readonly warehouse name', () => {
    const form = createStockOpnameEditForm({
      id: 42,
      warehouse: { id: 3, name: 'Gudang IGD' },
      expiration_date: '2027-08-15',
      selling_price: 2500,
      stock: 12.5
    });

    expect(form).toEqual({
      stockRowId: 42,
      warehouseName: 'Gudang IGD',
      expiration_date: '2027-08-15',
      selling_price: 2500,
      stock: 12.5
    });
  });

  it('accepts zero and decimal stock while rejecting empty or negative stock and price', () => {
    expect(
      validateStockOpnameEditForm({
        stock: 0,
        selling_price: 0,
        expiration_date: ''
      })
    ).toEqual({});

    expect(
      validateStockOpnameEditForm({
        stock: '12.75',
        selling_price: '1500.5',
        expiration_date: '2028-12-31'
      })
    ).toEqual({});

    expect(
      validateStockOpnameEditForm({
        stock: '',
        selling_price: '  ',
        expiration_date: '2028-02-30'
      })
    ).toEqual({
      stock: 'Stok sediaan wajib diisi berupa angka.',
      selling_price: 'Harga jual wajib diisi berupa angka.',
      expiration_date: 'Format tanggal kadaluarsa tidak valid.'
    });

    expect(
      validateStockOpnameEditForm({
        stock: -0.5,
        selling_price: -100,
        expiration_date: '2028-12-31'
      })
    ).toEqual({
      stock: 'Stok sediaan tidak boleh bernilai negatif.',
      selling_price: 'Harga jual tidak boleh bernilai negatif.'
    });
  });

  it('builds PATCH payload without warehouse_id and normalizes blank date to null', () => {
    const payloadA = toStockOpnamePatchPayload({
      stockRowId: 42,
      warehouseName: 'Gudang IGD',
      stock: '10.5',
      selling_price: '2500',
      expiration_date: ''
    });

    expect(payloadA).toEqual({
      stock: 10.5,
      selling_price: 2500,
      expiration_date: null
    });
    expect(payloadA).not.toHaveProperty('warehouse_id');

    const payloadB = toStockOpnamePatchPayload({
      stock: 0,
      selling_price: 1000,
      expiration_date: '2028-06-30'
    });

    expect(payloadB).toEqual({
      stock: 0,
      selling_price: 1000,
      expiration_date: '2028-06-30'
    });
  });

  it('maps API error keys and aliases cleanly from normalizeApiError or Laravel arrays', () => {
    expect(
      mapStockOpnameApiErrors({
        quantity: ['Stok fisik tidak valid.'],
        harga_jual: 'Harga jual terlalu rendah.',
        expirationDate: ['Tanggal kadaluarsa tidak valid.'],
        warehouse_id: ['Gudang bersifat read-only.']
      })
    ).toEqual({
      stock: 'Stok fisik tidak valid.',
      selling_price: 'Harga jual terlalu rendah.',
      expiration_date: 'Tanggal kadaluarsa tidak valid.',
      warehouse_id: 'Gudang bersifat read-only.'
    });

    expect(mapStockOpnameApiErrors(null)).toEqual({});
  });
});
