import { ref } from 'vue';
import axios from 'axios';
import { describe, expect, it, vi } from 'vitest';
import {
  STOCK_SEARCH_ERROR_MESSAGE,
  createAvailableStockSearch,
  extractAvailableStocks,
  isStockSearchCancelError,
  mapAvailableStockOption
} from '../availableStock.helpers';

const createDeferred = () => {
  let resolve;
  let reject;
  const promise = new Promise((res, rej) => {
    resolve = res;
    reject = rej;
  });
  return { promise, resolve, reject };
};

describe('availableStock.helpers', () => {
  describe('extractAvailableStocks', () => {
    it('mengembalikan array data dari respons kontrak { data: [...] }', () => {
      const items = [{ stock_id: 1, item_name: 'Paracetamol' }];
      expect(extractAvailableStocks({ data: items })).toEqual(items);
      expect(extractAvailableStocks({ data: [], meta: { total: 0 } })).toEqual([]);
    });

    it.each([
      ['array polos', [{ stock_id: 1 }]],
      ['nested data.data', { data: { data: [{ stock_id: 1 }] } }],
      ['objek tanpa field data', { items: [{ stock_id: 1 }] }],
      ['null', null],
      ['undefined', undefined],
      ['string', 'invalid']
    ])('menolak format tidak sesuai kontrak (%s)', (_label, payload) => {
      expect(() => extractAvailableStocks(payload)).toThrow(
        'Format respons stok tersedia tidak valid.'
      );
    });
  });

  describe('isStockSearchCancelError', () => {
    it('mengenali AbortError, CanceledError, ERR_CANCELED, canceled, dan Axios Cancel', () => {
      expect(isStockSearchCancelError({ name: 'AbortError' })).toBe(true);
      expect(isStockSearchCancelError({ name: 'CanceledError' })).toBe(true);
      expect(isStockSearchCancelError({ code: 'ERR_CANCELED' })).toBe(true);
      expect(isStockSearchCancelError({ message: 'canceled' })).toBe(true);
      expect(isStockSearchCancelError(new axios.Cancel('dibatalkan'))).toBe(true);
      expect(isStockSearchCancelError(new Error('Network error'))).toBe(false);
    });
  });

  describe('mapAvailableStockOption', () => {
    it('memetakan item WarehouseStockResource dan mengabaikan baris tanpa identitas stok', () => {
      expect(mapAvailableStockOption(null)).toBeNull();
      expect(mapAvailableStockOption({ item_name: 'Tanpa ID' })).toBeNull();

      const mapped = mapAvailableStockOption(
        {
          warehouse_stock_id: 42,
          medicine_id: 9,
          medicine_code: 'MED-42',
          medicine_name: 'Amoxicillin 500 mg',
          unit_name: 'Strip',
          batch_number: 'B-42',
          expired_date: '2027-08-01',
          quantity: 12,
          unit_price: 5500
        },
        { warehouseId: 3, warehouseName: 'Gudang Utama' }
      );

      expect(mapped).toMatchObject({
        id: 42,
        stock_id: 42,
        item_id: 9,
        item_code: 'MED-42',
        item_name: 'Amoxicillin 500 mg',
        unit_name: 'Strip',
        batch_number: 'B-42',
        expiry_date: '2027-08-01',
        available_stock: 12,
        selling_price: 5500,
        warehouse_id: 3,
        warehouse_name: 'Gudang Utama'
      });
    });
  });

  describe('createAvailableStockSearch', () => {
    const setupController = (fetchStocks) => {
      const options = ref([]);
      const hasSearched = ref(false);
      const errorMessage = ref('');
      const loading = ref(false);
      const resetOptionRefs = vi.fn();
      const setHighlight = vi.fn();
      const resetHighlight = vi.fn();

      const search = createAvailableStockSearch({
        fetchStocks,
        getWarehouseId: () => 5,
        getWarehouseName: () => 'Gudang Farmasi',
        getTransactionDate: () => '2026-11-30',
        debounceMs: 300,
        options,
        hasSearched,
        errorMessage,
        loading,
        resetOptionRefs,
        setHighlight,
        resetHighlight
      });

      return { options, hasSearched, errorMessage, loading, setHighlight, search };
    };

    it('mengabaikan respons dan error pencarian lama ketika permintaan baru telah dimulai', async () => {
      const firstReq = createDeferred();
      const secondReq = createDeferred();
      const thirdReq = createDeferred();

      const fetchStocks = vi
        .fn()
        .mockReturnValueOnce(firstReq.promise)
        .mockReturnValueOnce(secondReq.promise)
        .mockReturnValueOnce(thirdReq.promise);

      const { options, errorMessage, loading, setHighlight, search } = setupController(fetchStocks);

      const firstPromise = search.execute('amo');
      expect(search.isPending()).toBe(true);
      const secondPromise = search.execute('par');

      secondReq.resolve({
        data: [{ stock_id: 2, item_name: 'Paracetamol 500 mg', available_stock: 15 }]
      });
      await secondPromise;

      expect(search.isPending()).toBe(false);
      expect(loading.value).toBe(false);
      expect(options.value.map((o) => o.item_name)).toEqual(['Paracetamol 500 mg']);

      // Respons lama datang terlambat -> wajib diabaikan
      firstReq.resolve({
        data: [{ stock_id: 1, item_name: 'Amoxicillin Lama', available_stock: 5 }]
      });
      await firstPromise;

      expect(options.value.map((o) => o.item_name)).toEqual(['Paracetamol 500 mg']);
      expect(setHighlight).toHaveBeenCalledTimes(1);

      // Permintaan dibatalkan eksplisit sebelum selesai -> resolusi terlambat juga diabaikan
      const thirdPromise = search.execute('ibu');
      expect(loading.value).toBe(true);
      search.cancel();
      thirdReq.resolve({
        data: [{ stock_id: 3, item_name: 'Ibuprofen Terlambat', available_stock: 20 }]
      });
      await thirdPromise;

      expect(options.value.map((o) => o.item_name)).toEqual(['Paracetamol 500 mg']);
      expect(errorMessage.value).toBe('');
    });

    it('menandai payload tidak valid sebagai error pemuatan', async () => {
      const fetchStocks = vi.fn().mockResolvedValueOnce([{ stock_id: 1 }]);
      const { options, hasSearched, errorMessage, loading, search } = setupController(fetchStocks);

      await search.execute('par');

      expect(loading.value).toBe(false);
      expect(hasSearched.value).toBe(true);
      expect(options.value).toEqual([]);
      expect(errorMessage.value).toBe(STOCK_SEARCH_ERROR_MESSAGE);
    });
  });
});
