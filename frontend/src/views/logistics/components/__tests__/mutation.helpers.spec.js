import { describe, it, expect } from 'vitest';
import {
  PER_PAGE_OPTIONS,
  createDefaultMutationFilters,
  normalizeWarehouseOptions,
  formatMutationWarehouse,
  formatMutationDate,
  formatMutationRowLabel,
  getIntegrityBadgeTone,
  isValidMutationsListResponse,
  calculateMutationItemSubtotal,
  calculateMutationTotalValue,
  calculateDetailTotalValue,
  getMutationItemQuantityError,
  validateMutationForm,
  buildMutationPayload,
  mapMutationApiErrors,
  normalizeMutationAvailableStocks,
  filterMutationAvailableStocks,
  hasDuplicateMutationItem,
  buildMutationSelectedItem
} from '../mutation.helpers';

describe('mutation.helpers', () => {
  it('exposes standard per-page options [10, 25, 50, 100]', () => {
    expect(PER_PAGE_OPTIONS).toEqual([10, 25, 50, 100]);
  });

  it('creates fresh default filter objects', () => {
    const first = createDefaultMutationFilters();
    const second = createDefaultMutationFilters();
    expect(first).toEqual({
      startDate: '',
      endDate: '',
      sourceWarehouseId: '',
      targetWarehouseId: '',
      keyword: ''
    });
    expect(first).not.toBe(second);
  });

  it('normalizes warehouse options from objects or primitives', () => {
    expect(
      normalizeWarehouseOptions([
        { id: 1, code: 'GU', name: 'Gudang Utama' },
        { id: 2, nama: 'Apotek IGD' },
        'Lainnya'
      ])
    ).toEqual([
      { id: 1, code: 'GU', name: 'Gudang Utama' },
      { id: 2, code: '', name: 'Apotek IGD' },
      { id: 'Lainnya', code: '', name: 'Lainnya' }
    ]);
  });

  it('formats mutation warehouse and row accessibility label cleanly', () => {
    expect(formatMutationWarehouse({ name: 'Gudang A' })).toBe('Gudang A');
    expect(formatMutationWarehouse('Gudang B')).toBe('Gudang B');
    expect(formatMutationWarehouse(null)).toBe('-');

    const row = {
      dateDisplay: '29 Okt 2026, 09:30 WIB',
      sourceWarehouse: 'Gudang Utama',
      targetWarehouse: 'Apotek Rawat Jalan'
    };
    expect(formatMutationDate(row)).toBe('29 Okt 2026, 09:30 WIB');
    expect(formatMutationRowLabel(row)).toBe(
      'Gudang Utama ke Apotek Rawat Jalan (29 Okt 2026, 09:30 WIB)'
    );
  });

  it('maps integrity badge tones accurately for synced, mismatch, and unavailable legacy state', () => {
    expect(getIntegrityBadgeTone({ integrity: '100%', integrityAvailable: true })).toBe('success');
    expect(getIntegrityBadgeTone({ integrity: 'Mismatch', integrityAvailable: true })).toBe(
      'warning'
    );
    expect(
      getIntegrityBadgeTone({ integrity: 'Belum Tersedia', integrityAvailable: false })
    ).toBe('neutral');
    expect(getIntegrityBadgeTone(null)).toBe('neutral');
  });

  it('validates { data, meta } API response shape strictly', () => {
    expect(
      isValidMutationsListResponse({
        data: [],
        meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: null, to: null }
      })
    ).toBe(true);
    expect(isValidMutationsListResponse({ data: [], meta: { total: 20 } })).toBe(false);
    expect(isValidMutationsListResponse({ data: [] })).toBe(false);
    expect(isValidMutationsListResponse([])).toBe(false);
    expect(isValidMutationsListResponse(null)).toBe(false);
  });

  it('calculates item subtotals and total values cleanly', () => {
    expect(calculateMutationItemSubtotal({ quantity: 5, unitPrice: 800 })).toBe(4000);
    expect(
      calculateMutationTotalValue([
        { quantity: 2, unitPrice: 1000 },
        { quantity: 3, unitPrice: 500 }
      ])
    ).toBe(3500);
    expect(calculateDetailTotalValue({ totalValue: 12000, items: [] })).toBe(12000);
    expect(
      calculateDetailTotalValue({
        items: [{ subtotal: 2500 }, { quantity: 4, unitPrice: 500 }]
      })
    ).toBe(4500);
  });

  it('validates form rules: different source/target warehouses, non-empty items, positive qty <= balance', () => {
    const emptyResult = validateMutationForm({
      date: '',
      sourceWarehouseId: '',
      targetWarehouseId: '',
      items: []
    });
    expect(emptyResult.isValid).toBe(false);
    expect(emptyResult.fieldErrors.date).toBeTruthy();
    expect(emptyResult.fieldErrors.sourceWarehouseId).toBeTruthy();
    expect(emptyResult.fieldErrors.targetWarehouseId).toBeTruthy();
    expect(emptyResult.fieldErrors.items).toContain('Minimal satu sediaan');

    const sameWarehouseResult = validateMutationForm({
      date: '2026-11-30T10:00',
      sourceWarehouseId: 1,
      targetWarehouseId: 1,
      items: [{ id: 'row-1', medicineName: 'Paracetamol', quantity: 5, availableStock: 10 }]
    });
    expect(sameWarehouseResult.isValid).toBe(false);
    expect(sameWarehouseResult.fieldErrors.targetWarehouseId).toContain('tidak boleh sama');

    const badQtyResult = validateMutationForm({
      date: '2026-11-30T10:00',
      sourceWarehouseId: 1,
      targetWarehouseId: 2,
      items: [
        { id: 'row-1', medicineName: 'Obat A', quantity: 0, availableStock: 10, unit: 'Tablet' },
        { id: 'row-2', medicineName: 'Obat B', quantity: 15, availableStock: 8, unit: 'Kapsul' }
      ]
    });
    expect(badQtyResult.isValid).toBe(false);
    expect(badQtyResult.rowErrors['row-1']).toContain('lebih besar dari 0');
    expect(badQtyResult.rowErrors['row-2']).toContain('Stok saat ini: 8 Kapsul');
    expect(getMutationItemQuantityError({ quantity: 5, availableStock: 8 })).toBe('');
  });

  it('builds clean mutation payload with optional batch_number', () => {
    const payload = buildMutationPayload({
      date: '2026-11-30T10:00',
      sourceWarehouseId: '1',
      targetWarehouseId: '2',
      notes: '  Buffer IGD  ',
      items: [
        { warehouseStockId: 101, medicineId: 10, quantity: 5 },
        { warehouseStockId: 202, medicineId: 11, batchNumber: 'BATCH-X', quantity: 3 }
      ]
    });

    expect(payload).toEqual({
      date: '2026-11-30T10:00',
      mutationDate: '2026-11-30T10:00',
      sourceWarehouseId: 1,
      targetWarehouseId: 2,
      notes: 'Buffer IGD',
      items: [
        { warehouseStockId: 101, medicineId: 10, quantity: 5 },
        {
          warehouseStockId: 202,
          medicineId: 11,
          batchNumber: 'BATCH-X',
          batch_number: 'BATCH-X',
          quantity: 3
        }
      ]
    });
  });

  it('maps 422 API validation errors to header fields and row keys stably', () => {
    const { fieldErrors, rowErrors } = mapMutationApiErrors(
      {
        target_warehouse_id: ['Gudang tujuan tidak valid.'],
        'items.1.quantity': ['Stok BATCH-B tidak mencukupi.']
      },
      ['row-A', 'row-B']
    );

    expect(fieldErrors.targetWarehouseId).toBe('Gudang tujuan tidak valid.');
    expect(rowErrors['row-A']).toBeUndefined();
    expect(rowErrors['row-B']).toBe('Stok BATCH-B tidak mencukupi.');
  });

  it('normalizes, filters, deduplicates, and builds selected stock items cleanly', () => {
    const normalized = normalizeMutationAvailableStocks([
      { id: 101, medicineId: 10, medicineCode: 'PCT', medicineName: 'Paracetamol', availableStock: 10, unit: 'Tablet', unitPrice: 500, batchNumber: 'B-01' },
      { id: 102, medicineId: 11, medicineCode: 'AMX', medicineName: 'Amoxicillin', availableStock: 0, unit: 'Kapsul', unitPrice: 800 }
    ]);
    expect(normalized).toHaveLength(1);
    expect(filterMutationAvailableStocks(normalized, 'b-01')).toHaveLength(1);
    expect(filterMutationAvailableStocks(normalized, 'zzz')).toHaveLength(0);

    const row = buildMutationSelectedItem(normalized[0], 'row-1');
    expect(row).toMatchObject({
      id: 'row-1',
      warehouseStockId: 101,
      medicineId: 10,
      batchNumber: 'B-01',
      quantity: 1
    });
    expect(hasDuplicateMutationItem([row], normalized[0])).toBe(true);
    expect(hasDuplicateMutationItem([row], { id: 999, medicineId: 10, batchNumber: 'B-02' })).toBe(
      false
    );
  });
});
