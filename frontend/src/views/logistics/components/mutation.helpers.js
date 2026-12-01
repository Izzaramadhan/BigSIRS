/*
 * Fungsi murni modul Mutasi Barang: opsi paginasi, format tanggal & gudang,
 * label aksesibilitas aksi baris, validasi form, pemetaan error 422 berbasis baris,
 * serta penyusunan payload mutasi.
 */

import { validatePaginatedResponse } from '@/composables/core/useCrudResource';

export const PER_PAGE_OPTIONS = [10, 25, 50, 100];

const MONTHS_ID = [
  'Jan',
  'Feb',
  'Mar',
  'Apr',
  'Mei',
  'Jun',
  'Jul',
  'Agu',
  'Sep',
  'Okt',
  'Nov',
  'Des'
];

export function createDefaultMutationFilters() {
  return {
    startDate: '',
    endDate: '',
    sourceWarehouseId: '',
    targetWarehouseId: '',
    keyword: ''
  };
}

export function getNowLocalDateTime() {
  const now = new Date();
  const offset = now.getTimezoneOffset();
  const local = new Date(now.getTime() - offset * 60000);
  return local.toISOString().slice(0, 16);
}

export function formatRupiah(val) {
  return 'Rp' + Number(val || 0).toLocaleString('id-ID');
}

export function normalizeWarehouseOptions(warehouses = []) {
  if (!Array.isArray(warehouses)) return [];
  return warehouses.map((wh) => {
    if (typeof wh === 'object' && wh !== null) {
      return {
        id: wh.id,
        code: wh.code || '',
        name: wh.name || wh.nama || ''
      };
    }
    return { id: wh, code: '', name: String(wh) };
  });
}

export function formatMutationWarehouse(warehouse, fallback = '-') {
  if (warehouse && typeof warehouse === 'object') {
    return warehouse.name || warehouse.nama || fallback;
  }
  return warehouse || fallback;
}

export function formatMutationDate(mutation) {
  if (!mutation) return '-';
  if (mutation.dateDisplay) return mutation.dateDisplay;
  const rawDate = mutation.mutationDate ?? mutation.mutation_date;
  if (!rawDate) return '-';

  const parsed = new Date(rawDate);
  if (Number.isNaN(parsed.getTime())) {
    return String(rawDate);
  }

  const day = String(parsed.getDate()).padStart(2, '0');
  const month = MONTHS_ID[parsed.getMonth()] || '';
  const year = parsed.getFullYear();
  const hours = String(parsed.getHours()).padStart(2, '0');
  const mins = String(parsed.getMinutes()).padStart(2, '0');
  return `${day} ${month} ${year}, ${hours}:${mins} WIB`;
}

export function formatMutationRowLabel(mutation) {
  const source = formatMutationWarehouse(mutation?.sourceWarehouse, 'Gudang Asal');
  const target = formatMutationWarehouse(mutation?.targetWarehouse, 'Gudang Tujuan');
  const dateLabel = formatMutationDate(mutation);
  return `${source} ke ${target}${dateLabel !== '-' ? ` (${dateLabel})` : ''}`;
}

export function getIntegrityBadgeTone(summary) {
  if (
    !summary ||
    summary.integrityAvailable === false ||
    summary.integrity === 'Belum Tersedia' ||
    summary.integrity === '-'
  ) {
    return 'neutral';
  }
  if (summary.integrity === '100%') {
    return 'success';
  }
  return 'warning';
}

export function isValidMutationsListResponse(res) {
  try {
    validatePaginatedResponse(res, 'mutasi');
    return true;
  } catch {
    return false;
  }
}

export function calculateMutationItemSubtotal(item) {
  const qty = Number(item?.quantity) || 0;
  const unitPrice = Number(item?.unitPrice ?? item?.unit_price) || 0;
  return qty * unitPrice;
}

export function calculateMutationTotalValue(items = []) {
  if (!Array.isArray(items)) return 0;
  return items.reduce((sum, item) => sum + calculateMutationItemSubtotal(item), 0);
}

export function calculateDetailTotalValue(mutation) {
  if (mutation?.totalValue !== undefined && mutation?.totalValue !== null) {
    return Number(mutation.totalValue);
  }
  if (!Array.isArray(mutation?.items)) return 0;
  return mutation.items.reduce((sum, it) => {
    const sub =
      it?.subtotal !== undefined && it?.subtotal !== null
        ? Number(it.subtotal)
        : calculateMutationItemSubtotal(it);
    return sum + sub;
  }, 0);
}

export function getMutationItemQuantityError(item) {
  if (!item) return '';
  const raw = item.quantity;
  const qty = Number(raw);
  if (raw === '' || raw === null || raw === undefined || Number.isNaN(qty) || qty <= 0) {
    return 'Jumlah harus lebih besar dari 0.';
  }
  const available = Number(item.availableStock ?? 0);
  if (qty > available) {
    return `Jumlah melebihi stok yang tersedia. Stok saat ini: ${available} ${item.unit || 'Unit'}.`;
  }
  return '';
}

export function validateMutationForm(formData) {
  const fieldErrors = {};
  const rowErrors = {};

  if (!formData?.date) {
    fieldErrors.date = 'Tanggal mutasi wajib diisi.';
  }

  if (!formData?.sourceWarehouseId) {
    fieldErrors.sourceWarehouseId = 'Gudang asal wajib dipilih.';
  }

  if (!formData?.targetWarehouseId) {
    fieldErrors.targetWarehouseId = 'Gudang tujuan wajib dipilih.';
  } else if (
    formData?.sourceWarehouseId &&
    Number(formData.sourceWarehouseId) === Number(formData.targetWarehouseId)
  ) {
    fieldErrors.targetWarehouseId = 'Gudang tujuan tidak boleh sama dengan gudang asal.';
  }

  const items = Array.isArray(formData?.items) ? formData.items : [];
  if (items.length === 0) {
    fieldErrors.items = 'Minimal satu sediaan harus ditambahkan ke List Sediaan.';
  } else {
    let firstSummaryItemError = '';
    items.forEach((it, index) => {
      const msg = getMutationItemQuantityError(it);
      if (msg) {
        const key = it?.id != null ? String(it.id) : String(index);
        rowErrors[key] = msg;
        if (!firstSummaryItemError) {
          firstSummaryItemError =
            Number(it.quantity) > Number(it.availableStock ?? 0)
              ? `Jumlah untuk "${it.medicineName || 'Sediaan'}" melebihi stok yang tersedia (${it.availableStock} ${it.unit || 'Unit'}).`
              : msg;
        }
      }
    });
    if (firstSummaryItemError) {
      fieldErrors.items = firstSummaryItemError;
    }
  }

  return {
    fieldErrors,
    rowErrors,
    isValid: Object.keys(fieldErrors).length === 0 && Object.keys(rowErrors).length === 0
  };
}

export function buildMutationPayload(formData) {
  return {
    date: formData?.date || '',
    mutationDate: formData?.date || '',
    sourceWarehouseId: Number(formData?.sourceWarehouseId),
    targetWarehouseId: Number(formData?.targetWarehouseId),
    notes: formData?.notes ? String(formData.notes).trim() || null : null,
    items: (formData?.items || []).map((it) => {
      const mapped = {
        warehouseStockId: it.warehouseStockId,
        medicineId: Number(it.medicineId),
        quantity: Number(it.quantity)
      };
      if (it.batchNumber) {
        mapped.batchNumber = it.batchNumber;
        mapped.batch_number = it.batchNumber;
      }
      return mapped;
    })
  };
}

function firstErrorText(val) {
  if (Array.isArray(val)) return val[0] || '';
  return typeof val === 'string' ? val : '';
}

/**
 * Memetakan error validasi 422 Laravel ke field header serta per baris berdasar rowKey stabil.
 * Jika baris lain di atasnya dihapus, pesan error tetap menempel ke item yang benar.
 */
export function mapMutationApiErrors(rawErrors, submittedItemsOrKeys = []) {
  const fieldErrors = {};
  const rowErrors = {};

  if (!rawErrors || typeof rawErrors !== 'object') {
    return { fieldErrors, rowErrors };
  }

  for (const [key, rawVal] of Object.entries(rawErrors)) {
    const message = firstErrorText(rawVal);
    if (!message) continue;

    if (key === 'date' || key === 'mutation_date' || key === 'mutationDate') {
      fieldErrors.date = message;
      continue;
    }
    if (key === 'notes') {
      fieldErrors.notes = message;
      continue;
    }
    if (key === 'source_warehouse_id' || key === 'sourceWarehouseId' || key === 'sourceWarehouse') {
      fieldErrors.sourceWarehouseId = message;
      continue;
    }
    if (key === 'target_warehouse_id' || key === 'targetWarehouseId' || key === 'targetWarehouse') {
      fieldErrors.targetWarehouseId = message;
      continue;
    }
    if (key === 'items') {
      fieldErrors.items = message;
      continue;
    }

    const itemMatch = /^items\.(\d+)\.(.+)$/.exec(key);
    if (itemMatch) {
      const index = Number(itemMatch[1]);
      const targetEntry = submittedItemsOrKeys[index];
      const rowKey =
        targetEntry && typeof targetEntry === 'object' ? targetEntry.id : targetEntry;

      if (rowKey !== undefined && rowKey !== null) {
        const strKey = String(rowKey);
        if (!rowErrors[strKey]) {
          rowErrors[strKey] = message;
        }
      } else if (!fieldErrors.items) {
        fieldErrors.items = message;
      }
      continue;
    }

    if (!fieldErrors.general) {
      fieldErrors.general = message;
    }
  }

  return { fieldErrors, rowErrors };
}

export function normalizeMutationAvailableStocks(warehouseStocks = [], fallbackMedicines = []) {
  if (Array.isArray(warehouseStocks) && warehouseStocks.length > 0) {
    return warehouseStocks
      .filter((s) => Number(s.availableStock) > 0)
      .map((s) => ({
        id: s.id,
        medicineId: Number(s.medicineId || s.id),
        medicineCode: s.medicineCode || s.code || '',
        medicineName: s.medicineName || s.name || '',
        unit: s.unit || 'Unit',
        availableStock: Number(s.availableStock),
        unitPrice: Number(s.unitPrice ?? s.price ?? 0),
        batchNumber: s.batchNumber || s.batch_number || null,
        expiredDate: s.expiredDate || s.expired_date || null
      }));
  }

  if (Array.isArray(fallbackMedicines) && fallbackMedicines.length > 0) {
    return fallbackMedicines
      .filter((m) => Number(m.availableStock ?? 1) > 0)
      .map((m) => ({
        id: m.id,
        medicineId: Number(m.id),
        medicineCode: m.code || '',
        medicineName: m.name || '',
        unit: m.unit?.name || m.unit || 'Unit',
        availableStock: Number(m.availableStock ?? 100),
        unitPrice: Number(m.selling_price_per_unit ?? m.unitPrice ?? m.price ?? 0),
        batchNumber: null,
        expiredDate: null
      }));
  }

  return [];
}

export function filterMutationAvailableStocks(stocks = [], rawQuery = '') {
  if (!Array.isArray(stocks)) return [];
  const query = String(rawQuery ?? '').trim().toLowerCase();
  if (!query) return stocks;

  return stocks.filter((s) => {
    const nameMatch = (s.medicineName || '').toLowerCase().includes(query);
    const codeMatch = (s.medicineCode || '').toLowerCase().includes(query);
    const batchMatch = (s.batchNumber || '').toLowerCase().includes(query);
    return nameMatch || codeMatch || batchMatch;
  });
}

export function resolveMutationStockIdentity(item) {
  const warehouseStockId =
    item?.warehouseStockId ?? item?.warehouse_stock_id ?? item?.stock_id ?? item?.id ?? null;
  const rawBatch = item?.batchNumber ?? item?.batch_number ?? null;
  const batchNumber =
    rawBatch !== null && String(rawBatch).trim() !== '' ? String(rawBatch).trim() : null;
  const expiredDate = item?.expiredDate ?? item?.expired_date ?? null;

  return { warehouseStockId, batchNumber, expiredDate };
}

export function hasDuplicateMutationItem(existingItems = [], candidate) {
  if (!Array.isArray(existingItems) || !candidate) return false;
  const { warehouseStockId, batchNumber } = resolveMutationStockIdentity(candidate);

  return existingItems.some((it) => {
    if (
      warehouseStockId !== null &&
      it.warehouseStockId !== null &&
      it.warehouseStockId !== undefined
    ) {
      return Number(it.warehouseStockId) === Number(warehouseStockId);
    }
    return (
      Number(it.medicineId) === Number(candidate.medicineId) &&
      (it.batchNumber || '') === (batchNumber || '')
    );
  });
}

export function buildMutationSelectedItem(item, rowId) {
  const { warehouseStockId, batchNumber, expiredDate } = resolveMutationStockIdentity(item);

  return {
    id: rowId,
    warehouseStockId,
    medicineId: item.medicineId,
    medicineCode: item.medicineCode,
    medicineName: item.medicineName,
    batchNumber,
    expiredDate,
    unit: item.unit,
    availableStock: item.availableStock,
    quantity: 1,
    unitPrice: item.unitPrice
  };
}
