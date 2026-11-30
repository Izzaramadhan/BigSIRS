import { describe, it, expect } from 'vitest';
import {
  PER_PAGE_OPTIONS,
  STANDARD_MARGINS,
  formatNumberID,
  formatRupiah,
  formatInvoiceDate,
  formatInvoiceRowLabel,
  calculateItemDiscountAmount,
  calculateInvoiceItemSubtotal,
  calculateInvoiceTotals,
  validateInvoiceForm,
  buildInvoicePayload,
  mapInvoiceApiErrors,
  getInvoiceItemError
} from '../invoice.helpers';

describe('invoice.helpers', () => {
  it('exposes standard per-page options and profit margins', () => {
    expect(PER_PAGE_OPTIONS).toEqual([10, 25, 50, 100]);
    expect(STANDARD_MARGINS.map((m) => m.value)).toEqual([0.28, 0.26, 0.21, 0.16, 0.09, 0.07]);
  });

  it('formats rupiah, Indonesian integers, dates, and row labels cleanly', () => {
    expect(formatNumberID(16000)).toBe('16.000');
    expect(formatNumberID(null)).toBe('0');
    expect(formatRupiah(0)).toContain('0');
    expect(formatRupiah(null)).toBe('Rp 0');
    expect(formatInvoiceDate('2026-09-12')).toBe('12 Sep 2026');
    expect(formatInvoiceDate(null)).toBe('-');
    expect(formatInvoiceRowLabel({ invoiceNumber: 'FKT-001', supplierName: 'PT Kalbe' })).toBe(
      'FKT-001 (PT Kalbe)'
    );
  });

  it('calculates item discount, subtotal, PPN 11%, and remaining bill accurately', () => {
    expect(
      calculateItemDiscountAmount({ discountType: 'percentage', discount: 10 }, 50000)
    ).toBe(5000);
    expect(
      calculateItemDiscountAmount({ discountType: 'nominal', discount: 60000 }, 50000)
    ).toBe(50000);
    expect(
      calculateInvoiceItemSubtotal({
        quantity: 3,
        price: 20000,
        discountType: 'nominal',
        discount: 5000
      })
    ).toBe(55000);

    const unpaidWithPpn = calculateInvoiceTotals(
      [{ quantity: 10, price: 10000, discountType: 'percentage', discount: 0 }],
      'ppn_11',
      'Belum Lunas'
    );
    expect(unpaidWithPpn).toEqual({
      subtotalGross: 100000,
      totalDiscount: 0,
      dpp: 100000,
      ppnAmount: 11000,
      totalAmount: 111000,
      remainingBill: 111000
    });

    const paidWithPpn = calculateInvoiceTotals(
      [{ quantity: 10, price: 10000, discountType: 'percentage', discount: 0 }],
      'ppn_11',
      'Lunas'
    );
    expect(paidWithPpn.remainingBill).toBe(0);
    expect(paidWithPpn.totalAmount).toBe(111000);
  });

  it('validates invoice header, conditional due date, and line item constraints cleanly', () => {
    const emptyErrors = validateInvoiceForm({
      invoiceDate: '',
      invoiceNumber: ' ',
      supplierId: '',
      status: 'Belum Lunas',
      dueDate: '',
      items: []
    });
    expect(emptyErrors).toEqual({
      invoiceDate: 'Tanggal faktur wajib diisi.',
      invoiceNumber: 'Nomor faktur wajib diisi.',
      supplierId: 'Supplier wajib dipilih.',
      dueDate: 'Tanggal jatuh tempo wajib diisi.',
      items: 'Minimal harus menambahkan satu obat/sediaan.'
    });

    const paidWithoutDueDateErrors = validateInvoiceForm({
      invoiceDate: '2026-11-30',
      invoiceNumber: 'FKT-01',
      supplierId: 1,
      status: 'Lunas',
      dueDate: '',
      items: [{ medicineId: 1, medicineName: 'Paracetamol', quantity: 2, price: 10000, discount: 0 }]
    });
    expect(paidWithoutDueDateErrors).toEqual({});

    const badDueAndItemErrors = validateInvoiceForm({
      invoiceDate: '2026-11-30',
      invoiceNumber: 'FKT-02',
      supplierId: 1,
      status: 'Belum Lunas',
      dueDate: '2026-11-15',
      items: [
        {
          medicineId: 1,
          medicineName: 'Paracetamol',
          quantity: 0,
          price: -5,
          discount: -1,
          expiredDate: '2026-11-01'
        }
      ]
    });
    expect(badDueAndItemErrors.dueDate).toBe(
      'Tanggal jatuh tempo tidak boleh lebih awal dari tanggal faktur.'
    );
    expect(badDueAndItemErrors['items.0.quantity']).toBe('Kuantitas harus lebih besar dari 0.');
    expect(badDueAndItemErrors['items.0.price']).toBe('Harga beli tidak boleh negatif.');
    expect(badDueAndItemErrors['items.0.discount']).toBe('Diskon tidak boleh negatif.');
    expect(badDueAndItemErrors['items.0.expiredDate']).toBe(
      'Kedaluwarsa tidak boleh sebelum tanggal faktur.'
    );
  });

  it('builds sanitized payloads without warehouseId or PO fields and maps 422 errors accurately', () => {
    const payload = buildInvoicePayload({
      invoiceNumber: '  FKT-2026-100 ',
      invoiceDate: '2026-11-30',
      status: 'Lunas',
      dueDate: '2026-12-30',
      supplierId: '4',
      taxType: 'ppn_11',
      notes: '  Faktur lunas ',
      items: [
        {
          medicineId: 10,
          medicineName: 'Amoxicillin',
          batchNumber: ' B001 ',
          expiredDate: '2028-01-01',
          quantity: '3',
          unit: 'Box',
          isRepack: false,
          price: '20000',
          discountType: 'nominal',
          discount: '5000',
          margin: 0.28
        }
      ]
    });

    expect(payload).not.toHaveProperty('warehouseId');
    expect(payload).not.toHaveProperty('warehouse_id');
    expect(payload).not.toHaveProperty('referenceNumber');
    expect(payload).not.toHaveProperty('purchase_order_number');
    expect(payload.dueDate).toBeNull();
    expect(payload.taxRate).toBe(11);
    expect(payload.totalAmount).toBe(61050);
    expect(payload.items[0].subtotal).toBe(55000);

    const mapped = mapInvoiceApiErrors({
      invoice_number: ['Nomor faktur bentrok.'],
      supplier_id: ['Supplier tidak valid.'],
      'items.0.unit_price': ['Harga negatif ditolak.']
    });
    expect(mapped.invoiceNumber).toBe('Nomor faktur bentrok.');
    expect(mapped.supplierId).toBe('Supplier tidak valid.');
    expect(getInvoiceItemError(mapped, 0, 'price')).toBe('Harga negatif ditolak.');
  });
});
