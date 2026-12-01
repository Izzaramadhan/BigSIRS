import { describe, it, expect } from 'vitest';
import {
  PER_PAGE_OPTIONS,
  resolveGoodsIssueStatusCode,
  getGoodsIssueStatusTone,
  extractDateOnly,
  formatGoodsIssueDate,
  getGoodsIssuePurposeDisplay,
  formatGoodsIssueRowLabel,
  normalizeOfficerOptions,
  validateGoodsIssueForm,
  buildGoodsIssuePayload,
  mapGoodsIssueApiErrors,
  formatRupiah,
  normalizeWarehouseOptions,
  calculateGoodsIssueDetailTotal,
  validateGoodsIssueAddItem,
  buildGoodsIssueAddItemPayload,
  validateGoodsIssueEditItemQuantity,
  mapGoodsIssueItemApiErrors,
  applyDetailItemLocalMutation,
  filterGoodsIssueDetailItems,
  formatDeleteGoodsIssueItemMessage
} from '../goodsIssue.helpers';

describe('goodsIssue.helpers', () => {
  it('exposes standard pagination sizes', () => {
    expect(PER_PAGE_OPTIONS).toEqual([10, 25, 50, 100]);
  });

  it('resolves status code and badge tone consistently', () => {
    expect(resolveGoodsIssueStatusCode({ status: 'Selesai' })).toBe('completed');
    expect(resolveGoodsIssueStatusCode({ statusCode: 'cancelled' })).toBe('cancelled');
    expect(resolveGoodsIssueStatusCode({ status: 'Draft' })).toBe('draft');
    expect(resolveGoodsIssueStatusCode({})).toBe('draft');

    expect(getGoodsIssueStatusTone('Selesai')).toBe('success');
    expect(getGoodsIssueStatusTone('Dibatalkan')).toBe('danger');
    expect(getGoodsIssueStatusTone('Draft')).toBe('neutral');
  });

  it('formats dates, purpose fallback, and accessible row labels', () => {
    expect(extractDateOnly('2026-11-30T08:15:00Z')).toBe('2026-11-30');
    expect(extractDateOnly('2026-11-30 08:15:00')).toBe('2026-11-30');
    expect(formatGoodsIssueDate({ issue_date: '2026-01-05' })).toBe('05-01-2026');
    expect(formatGoodsIssueDate({ formattedDate: '13-12-2022' })).toBe('13-12-2022');
    expect(getGoodsIssuePurposeDisplay({ notes: '', purpose: 'Kebutuhan Internal' })).toBe('-');
    expect(getGoodsIssuePurposeDisplay({ notes: 'Baksos', purpose: 'Lainnya' })).toBe('Baksos');
    expect(
      formatGoodsIssueRowLabel({ officerName: 'Apt. Budi', issue_date: '2026-01-05', status: 'Draft' })
    ).toBe('Apt. Budi (05-01-2026) [Draft]');
  });

  it('normalizes officer options from API response', () => {
    expect(
      normalizeOfficerOptions([
        { id: 1, name: 'Apt. Budi Santoso', nip: '19880101' },
        { id: 2, name: 'Siti Rahmawati' },
        { id: 3, name: '' }
      ])
    ).toEqual([
      {
        id: 1,
        value: '1',
        name: 'Apt. Budi Santoso',
        nip: '19880101',
        label: 'Apt. Budi Santoso (19880101)'
      },
      {
        id: 2,
        value: '2',
        name: 'Siti Rahmawati',
        nip: '',
        label: 'Siti Rahmawati'
      }
    ]);
  });

  it('validates date, officer, and max notes length', () => {
    expect(validateGoodsIssueForm({ date: '', officerName: '  ', notes: '' })).toEqual({
      date: 'Tanggal wajib diisi.',
      officer: 'Nama petugas wajib dipilih atau diisi.'
    });

    expect(
      validateGoodsIssueForm({ date: '2026-02-30', officerName: 'Petugas A', notes: 'x'.repeat(1001) })
    ).toEqual({
      date: 'Format tanggal tidak valid.',
      notes: 'Keperluan maksimal 1000 karakter.'
    });

    expect(
      validateGoodsIssueForm({ date: '2026-11-30', officerName: 'Apt. Budi', notes: 'Baksos' })
    ).toEqual({});
  });

  it('validates YYYY-MM-DD calendar dates consistently in Asia/Jakarta and UTC without UTC shift', () => {
    const procEnv = globalThis.process?.env;
    const prevTz = procEnv?.TZ;
    const validDates = ['2026-11-30', '2026-01-01', '2026-12-31', '2024-02-29'];
    const invalidDates = ['2026-02-30', '2025-02-29', '2026-04-31', '2026-13-01', '2026-00-10', '30-11-2026'];

    try {
      for (const tz of ['Asia/Jakarta', 'UTC']) {
        if (procEnv) {
          procEnv.TZ = tz;
        }

        for (const date of validDates) {
          expect(
            validateGoodsIssueForm({ date, officerName: 'Apt. Budi', notes: 'Baksos' }),
            `${tz} should accept ${date}`
          ).toEqual({});
        }

        for (const date of invalidDates) {
          expect(
            validateGoodsIssueForm({ date, officerName: 'Apt. Budi', notes: 'Baksos' }),
            `${tz} should reject ${date}`
          ).toEqual({ date: 'Format tanggal tidak valid.' });
        }
      }
    } finally {
      if (procEnv) {
        if (prevTz === undefined) {
          delete procEnv.TZ;
        } else {
          procEnv.TZ = prevTz;
        }
      }
    }
  });

  it('builds payload and resolves matching officer_id automatically', () => {
    const officers = [{ id: 7, name: 'Apt. Budi Santoso' }];

    expect(
      buildGoodsIssuePayload(
        { date: '2026-11-30', officerId: '', officerName: '  apt. budi santoso ', notes: '  Uji coba ' },
        officers
      )
    ).toEqual({
      date: '2026-11-30',
      issue_date: '2026-11-30',
      officer_id: 7,
      officer_name: 'apt. budi santoso',
      notes: 'Uji coba',
      purpose: 'Uji coba'
    });

    expect(
      buildGoodsIssuePayload(
        { date: '2026-11-30', officerId: '', officerName: 'Petugas Luar', notes: '' },
        officers
      )
    ).toEqual({
      date: '2026-11-30',
      issue_date: '2026-11-30',
      officer_id: null,
      officer_name: 'Petugas Luar',
      notes: '',
      purpose: 'Kebutuhan Internal'
    });
  });

  it('maps Laravel 422 field errors to form field keys', () => {
    expect(
      mapGoodsIssueApiErrors({
        issue_date: ['Tanggal pengeluaran tidak valid.'],
        officer_id: ['Petugas otorisasi tidak valid.'],
        purpose: ['Jenis keperluan terlalu panjang.']
      })
    ).toEqual({
      date: 'Tanggal pengeluaran tidak valid.',
      officer: 'Petugas otorisasi tidak valid.',
      notes: 'Jenis keperluan terlalu panjang.'
    });
  });

  it('normalizes API warehouses without fabricating fallbacks and builds item payloads preserving stock identity', () => {
    expect(normalizeWarehouseOptions([])).toEqual([]);
    expect(normalizeWarehouseOptions(['Fallback'])).toEqual([]);
    expect(normalizeWarehouseOptions([{ id: 3, name: 'Apotek Ranap', code: 'AP-RI' }])).toEqual([
      { id: 3, name: 'Apotek Ranap', code: 'AP-RI' }
    ]);

    expect(
      validateGoodsIssueAddItem({
        warehouseId: 3,
        stockId: 81,
        medicineId: 17,
        quantity: 12,
        maxAvailableStock: 10
      })
    ).toEqual({
      quantity: 'Jumlah melebihi stok yang tersedia (Maks. 10).'
    });

    const payload = buildGoodsIssueAddItemPayload({
      warehouseId: 3,
      selectedStock: {
        stock_id: 81,
        item_id: 17,
        unit_name: 'Tablet',
        selling_price: 500,
        batch_number: '5524958',
        expiry_date: '2027-12-12'
      },
      quantity: 4,
      notes: '  Tambahan  '
    });
    expect(payload).toEqual({
      warehouse_id: 3,
      warehouse_stock_id: 81,
      stock_id: 81,
      medicine_id: 17,
      quantity: 4,
      price: 500,
      unit_price: 500,
      unit: 'Tablet',
      batch_number: '5524958',
      expired_date: '2027-12-12',
      notes: 'Tambahan'
    });

    expect(validateGoodsIssueEditItemQuantity(0)).toBe('Jumlah sediaan harus lebih besar dari 0.');
    expect(validateGoodsIssueEditItemQuantity(3)).toBe('');

    expect(
      mapGoodsIssueItemApiErrors({
        stock_id: ['Stok tidak valid'],
        quantity: ['Stok kurang']
      })
    ).toEqual({
      medicineId: 'Stok tidak valid',
      quantity: 'Stok kurang'
    });

    expect(formatRupiah(4500)).toBe('Rp 4.500');
  });

  it('applies detail item mutations locally and recalculates totals', () => {
    const baseIssue = {
      id: 1,
      items: [{ id: 10, quantity: 2, unitPrice: 500, subtotal: 1000 }]
    };

    const afterAdd = applyDetailItemLocalMutation(baseIssue, {
      type: 'add',
      item: { id: 11, quantity: 3, unitPrice: 1000, subtotal: 3000 }
    });
    expect(afterAdd.items.length).toBe(2);
    expect(afterAdd.totalQuantity).toBe(5);
    expect(afterAdd.totalValue).toBe(4000);
    expect(calculateGoodsIssueDetailTotal(afterAdd.items)).toBe(4000);

    const afterUpdate = applyDetailItemLocalMutation(afterAdd, {
      type: 'update',
      item: { id: 10, quantity: 5, subtotal: 2500 }
    });
    expect(afterUpdate.totalQuantity).toBe(8);
    expect(afterUpdate.totalValue).toBe(5500);

    const afterDelete = applyDetailItemLocalMutation(afterUpdate, {
      type: 'delete',
      itemId: 11
    });
    expect(afterDelete.items.length).toBe(1);
    expect(afterDelete.totalQuantity).toBe(5);
    expect(afterDelete.totalValue).toBe(2500);
  });

  it('filters detail items and builds delete confirmation message', () => {
    const items = [
      { id: 1, medicineName: 'Paracetamol', warehouseName: 'Gudang Utama', quantity: 3, unit: 'Strip' },
      { id: 2, medicineName: 'Amoxicillin', warehouseName: 'Apotek IGD', quantity: 5, unit: 'Box' }
    ];

    expect(filterGoodsIssueDetailItems(items, 'igd')).toHaveLength(1);
    expect(filterGoodsIssueDetailItems(items, 'paracetamol')).toHaveLength(1);
    expect(filterGoodsIssueDetailItems(items, '')).toHaveLength(2);
    expect(formatDeleteGoodsIssueItemMessage(items[0])).toBe(
      'Hapus Paracetamol sejumlah 3 Strip dari draft pengeluaran ini?'
    );
  });
});
