import axios from 'axios';

export const STOCK_SEARCH_ERROR_MESSAGE = 'Gagal memuat sediaan. Silakan coba lagi.';

/**
 * Validasi dan ekstraksi daftar stok dari kontrak endpoint
 * `GET /logistics/warehouses/{warehouse}/available-stocks` (`{ data: [...] }`).
 */
export function extractAvailableStocks(res) {
  if (!res || typeof res !== 'object' || Array.isArray(res) || !Array.isArray(res.data)) {
    throw new Error('Format respons stok tersedia tidak valid.');
  }

  return res.data;
}

/**
 * Deteksi error pembatalan permintaan (AbortController / Axios cancel).
 */
export function isStockSearchCancelError(err) {
  return Boolean(
    axios.isCancel(err) ||
      err?.name === 'CanceledError' ||
      err?.name === 'AbortError' ||
      err?.code === 'ERR_CANCELED' ||
      err?.message === 'canceled'
  );
}

/**
 * Normalisasi item `WarehouseStockResource` menjadi opsi combobox stok.
 */
export function mapAvailableStockOption(item, defaults = {}) {
  if (!item || typeof item !== 'object') return null;

  const stockId = item.stock_id ?? item.warehouse_stock_id ?? item.id;
  if (stockId === undefined || stockId === null || stockId === '') return null;

  const itemId = item.item_id ?? item.medicine_id ?? item.medicineId;
  const itemCode = item.item_code ?? item.medicine_code ?? item.medicineCode ?? '-';
  const itemName = item.item_name ?? item.medicine_name ?? item.medicineName ?? 'Sediaan Obat';
  const unitId = item.unit_id ?? item.medicine_unit_id ?? null;
  const unitName = item.unit_name ?? item.unit ?? 'Unit';
  const batchNumber = item.batch_number ?? item.batchNumber ?? '-';
  const expiryDate = item.expiry_date ?? item.expired_date ?? item.expiredDate ?? '-';
  const availableStock = Number(item.available_stock ?? item.availableStock ?? item.quantity ?? 0);
  const sellingPrice = Number(
    item.selling_price ?? item.price ?? item.unit_price ?? item.unitPrice ?? 0
  );
  const warehouseId = item.warehouse_id ?? item.warehouseId ?? defaults.warehouseId;
  const warehouseName = item.warehouse_name ?? item.warehouseName ?? defaults.warehouseName;

  return {
    id: stockId,
    stock_id: stockId,
    stockId,
    item_id: itemId,
    itemId,
    medicine_id: itemId,
    medicineId: itemId,
    item_code: itemCode,
    itemCode,
    medicine_code: itemCode,
    medicineCode: itemCode,
    item_name: itemName,
    itemName,
    name: itemName,
    unit_id: unitId,
    unitId,
    unit_name: unitName,
    unitName,
    unit: unitName,
    batch_number: batchNumber,
    batchNumber,
    expiry_date: expiryDate,
    expiryDate,
    expired_date: expiryDate,
    expiredDate: expiryDate,
    available_stock: availableStock,
    availableStock,
    selling_price: sellingPrice,
    sellingPrice,
    price: sellingPrice,
    unit_price: sellingPrice,
    unitPrice: sellingPrice,
    warehouse_id: warehouseId,
    warehouseId,
    warehouse_name: warehouseName,
    warehouseName
  };
}

/**
 * Pengelola permintaan pencarian stok tersedia dengan debounce, pembatalan,
 * dan penjagaan urutan respons terbaru agar respons terlambat diabaikan.
 */
export function createAvailableStockSearch({
  fetchStocks,
  getWarehouseId,
  getWarehouseName,
  getTransactionDate,
  perPage = 20,
  debounceMs = 350,
  options,
  hasSearched,
  errorMessage,
  loading,
  resetOptionRefs,
  setHighlight,
  resetHighlight
}) {
  let activeRequestId = 0;
  let debounceTimer = null;
  let currentAbortController = null;

  const clearTimer = () => {
    if (debounceTimer) {
      clearTimeout(debounceTimer);
      debounceTimer = null;
    }
  };

  const abortInFlight = () => {
    activeRequestId += 1;
    if (currentAbortController) {
      currentAbortController.abort();
      currentAbortController = null;
    }
  };

  const cancel = () => {
    clearTimer();
    abortInFlight();
  };

  const isPending = () => Boolean(debounceTimer || currentAbortController);

  const execute = async (rawQuery) => {
    const query = String(rawQuery ?? '').trim();
    const warehouseId = getWarehouseId();
    if (!warehouseId || query.length < 2) {
      loading.value = false;
      return;
    }

    abortInFlight();
    currentAbortController = new AbortController();
    const reqId = activeRequestId;

    loading.value = true;
    errorMessage.value = '';

    try {
      const res = await fetchStocks(
        warehouseId,
        {
          search: query,
          issue_date: getTransactionDate() || undefined,
          per_page: perPage
        },
        { signal: currentAbortController.signal }
      );

      if (reqId !== activeRequestId) return;

      const rawList = extractAvailableStocks(res);
      const warehouseName = getWarehouseName();
      const mapped = rawList
        .map((item) => mapAvailableStockOption(item, { warehouseId, warehouseName }))
        .filter(Boolean);

      resetOptionRefs();
      options.value = mapped;
      hasSearched.value = true;
      setHighlight(mapped.length > 0 ? 0 : -1);
    } catch (err) {
      if (isStockSearchCancelError(err) || reqId !== activeRequestId) return;

      errorMessage.value = STOCK_SEARCH_ERROR_MESSAGE;
      resetOptionRefs();
      options.value = [];
      hasSearched.value = true;
      resetHighlight();
    } finally {
      if (reqId === activeRequestId) {
        currentAbortController = null;
        loading.value = false;
      }
    }
  };

  const schedule = (rawQuery) => {
    clearTimer();
    debounceTimer = setTimeout(() => {
      debounceTimer = null;
      execute(rawQuery);
    }, debounceMs);
  };

  return {
    cancel,
    clearTimer,
    execute,
    isPending,
    schedule
  };
}
