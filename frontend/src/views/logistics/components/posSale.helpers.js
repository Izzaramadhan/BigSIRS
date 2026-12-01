/*
 * Fungsi murni modul Penjualan Bebas (POS OTC): opsi paginasi, pemetaan tone badge,
 * format tanggal & mata uang, validasi kalender/nominal, payload form, dan pemetaan error 422.
 */

import { formatDateDMY, parseDateSafe } from '@/utils/dateFormatters';

export const PER_PAGE_OPTIONS = [10, 25, 50, 100];

export function formatNumberID(value) {
  const numeric = Number(value);
  if (!Number.isFinite(numeric)) return '0';
  return numeric.toLocaleString('id-ID');
}

export function formatRupiah(value) {
  return `Rp ${formatNumberID(value)}`;
}

export function getTodayDateISO() {
  const now = new Date();
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

export function extractDateOnly(rawDate) {
  if (!rawDate || typeof rawDate !== 'string') return '';
  const trimmed = rawDate.trim();
  if (!trimmed) return '';
  if (trimmed.includes('T')) return trimmed.split('T')[0];
  if (trimmed.includes(' ')) return trimmed.split(' ')[0];
  return trimmed;
}

export function isValidCalendarYmd(value) {
  const trimmed = String(value || '').trim();
  if (!/^\d{4}-\d{2}-\d{2}$/.test(trimmed)) return false;
  return parseDateSafe(trimmed) !== null;
}

export function formatPosSaleDate(item) {
  if (!item) return '-';
  if (item.formattedDate && item.formattedDate !== '-') {
    return item.formattedDate;
  }
  const val = item.date || item.transaction_date || item.transactionDate;
  if (typeof val === 'string' && /^\d{2}-\d{2}-\d{4}$/.test(val.trim())) {
    return val.trim();
  }
  return formatDateDMY(val, '-');
}

export function getPosSaleCustomerName(item) {
  if (!item) return '-';
  return item.pembeli || item.customerName || item.customer_name || '-';
}

export function formatPosSaleRowLabel(item) {
  if (!item) return '';
  const customer = getPosSaleCustomerName(item);
  const dateLabel = formatPosSaleDate(item);
  return dateLabel && dateLabel !== '-' ? `${customer} (${dateLabel})` : customer;
}

export function getPosSaleStatusTone(value, type = 'status') {
  const val = String(value || '').trim().toLowerCase();

  if (type === 'payment') {
    if (val.includes('qris')) return 'primary';
    if (val.includes('tunai') || val.includes('cash')) return 'success';
    if (val.includes('bca') || val.includes('mandiri') || val.includes('debit')) return 'neutral';
    return 'neutral';
  }

  if (type === 'customer') {
    if (val.includes('staf') || val.includes('karyawan')) return 'primary';
    if (val.includes('pasien')) return 'success';
    return 'neutral';
  }

  if (val === 'lunas' || val === 'selesai' || val === 'completed') return 'success';
  if (val === 'draft') return 'warning';
  if (val === 'dibatalkan' || val === 'cancelled') return 'danger';
  return 'neutral';
}

export function normalizeCustomerOptions(customers = []) {
  if (!Array.isArray(customers)) return [];
  return customers.map((item, index) => {
    if (typeof item === 'object' && item !== null) {
      return {
        id: item.id || index + 1,
        name: item.name || item.customerName || item.pembeli || `Pembeli ${index + 1}`,
        code: item.code || ''
      };
    }
    return {
      id: index + 1,
      name: String(item),
      code: ''
    };
  });
}

export function normalizeWarehouseOptions(warehouses = []) {
  if (!Array.isArray(warehouses)) return [];
  return warehouses
    .map((w, index) => {
      if (typeof w === 'object' && w !== null) {
        const id = w.id ?? w.warehouse_id ?? w.warehouseId ?? index + 1;
        const name = String(w.name ?? w.nama ?? w.warehouseName ?? w.warehouse_name ?? '').trim();
        return id && name ? { id, name } : null;
      }
      return null;
    })
    .filter(Boolean);
}

export function validatePosSaleHeaderForm(formData = {}) {
  const errors = {};
  const dateStr = String(formData.date || '').trim();
  if (!dateStr) {
    errors.date = 'Tanggal transaksi wajib diisi.';
  } else if (!isValidCalendarYmd(dateStr)) {
    errors.date = 'Format tanggal transaksi tidak valid.';
  }

  if (!formData.customerName || String(formData.customerName).trim() === '') {
    errors.customerName = 'Nama pembeli wajib dipilih atau diisi.';
  }
  return errors;
}

export function buildPosSaleHeaderPayload(formData = {}) {
  const date = String(formData.date || '').trim();
  const customerId = formData.customerId || null;
  const customerName = String(formData.customerName || '').trim();

  return {
    transaction_date: date,
    date,
    customer_id: customerId,
    customerId,
    customer_name: customerName,
    customerName,
    pembeli: customerName
  };
}

export function mapPosSaleFormApiErrors(rawErrors = {}) {
  if (!rawErrors || typeof rawErrors !== 'object') return {};
  const firstMsg = (val) => (Array.isArray(val) ? val[0] || '' : (typeof val === 'string' ? val : ''));

  const mapped = {};
  const dateErr = firstMsg(rawErrors.transaction_date ?? rawErrors.date);
  if (dateErr) mapped.date = dateErr;

  const customerErr = firstMsg(
    rawErrors.customer_name ?? rawErrors.customerName ?? rawErrors.pembeli ?? rawErrors.customer_id ?? rawErrors.customerId
  );
  if (customerErr) mapped.customerName = customerErr;

  return mapped;
}

export function getStockUnitPrice(stockItem) {
  if (!stockItem) return 0;
  const numeric = Number(stockItem.selling_price ?? stockItem.price ?? stockItem.unitPrice ?? 0);
  return Number.isFinite(numeric) ? numeric : 0;
}

export function calculatePosDetailPreviewSubtotal(stockItem, quantity) {
  const price = getStockUnitPrice(stockItem);
  const qty = Number(quantity) || 0;
  return price * qty;
}

export function validatePosDetailAddItem({ warehouseId, medicineId, quantity, maxAvailableStock } = {}) {
  const errors = {};
  if (!warehouseId) {
    errors.warehouseId = 'Gudang wajib dipilih.';
    return errors;
  }
  if (!medicineId) {
    errors.medicineId = 'Nama sediaan obat wajib dipilih.';
    return errors;
  }
  const numQty = Number(quantity);
  if (!numQty || Number.isNaN(numQty) || numQty <= 0) {
    errors.quantity = 'Jumlah sediaan harus lebih besar dari 0.';
    return errors;
  }
  if (maxAvailableStock !== undefined && maxAvailableStock !== null && numQty > Number(maxAvailableStock)) {
    errors.quantity = `Jumlah melebihi stok yang tersedia (Maks. ${maxAvailableStock}).`;
  }
  return errors;
}

export function buildPosDetailItemPayload({
  warehouseId,
  stockId,
  medicineId,
  quantity,
  selectedMedicine,
  notes = ''
} = {}) {
  const unitPrice = getStockUnitPrice(selectedMedicine);
  return {
    warehouse_id: warehouseId,
    warehouse_stock_id: stockId,
    medicine_id: medicineId,
    quantity: Number(quantity),
    price: unitPrice,
    unit_price: unitPrice,
    unit: selectedMedicine?.unit_name || selectedMedicine?.unit || 'Unit',
    batch_number: selectedMedicine?.batch_number || null,
    expired_date: selectedMedicine?.expiry_date || selectedMedicine?.expired_date || null,
    notes
  };
}

export function mapPosDetailItemApiErrors(rawErrors = {}) {
  if (!rawErrors || typeof rawErrors !== 'object') return {};
  const firstMsg = (val) => (Array.isArray(val) ? val[0] || '' : (typeof val === 'string' ? val : ''));
  const mapped = {};

  const whErr = firstMsg(rawErrors.warehouse_id ?? rawErrors.warehouseId);
  if (whErr) mapped.warehouseId = whErr;

  const medErr = firstMsg(
    rawErrors.medicine_id ?? rawErrors.medicineId ?? rawErrors.warehouse_stock_id ?? rawErrors.stock_id
  );
  if (medErr) mapped.medicineId = medErr;

  const qtyErr = firstMsg(rawErrors.quantity ?? rawErrors.qty);
  if (qtyErr) mapped.quantity = qtyErr;

  return mapped;
}

export function mapPosSaleApiErrors(rawErrors = {}) {
  const mapped = {};
  if (!rawErrors || typeof rawErrors !== 'object') return mapped;

  const firstMsg = (val) => (Array.isArray(val) ? val[0] : val);

  Object.entries(rawErrors).forEach(([key, val]) => {
    const msg = firstMsg(val);
    if (!msg) return;
    mapped[key] = String(msg);
  });

  const aliases = [
    ['transaction_date', 'transactionDate'],
    ['date', 'transactionDate'],
    ['customer_name', 'customerName'],
    ['pembeli', 'customerName'],
    ['notes', 'notes'],
    ['keterangan', 'notes'],
    ['warehouse_id', 'warehouseId'],
    ['medicine_id', 'medicineId'],
    ['batch_number', 'batchNumber'],
    ['qty', 'quantity'],
    ['jumlah', 'quantity'],
    ['unit_price', 'unitPrice'],
    ['reason', 'reason']
  ];

  aliases.forEach(([snake, camel]) => {
    if (mapped[snake] && !mapped[camel]) {
      mapped[camel] = mapped[snake];
    } else if (mapped[camel] && !mapped[snake]) {
      mapped[snake] = mapped[camel];
    }
  });

  return mapped;
}

export function getPosSaleItemUnitPrice(item) {
  if (!item) return 0;
  return Number(item.unitPrice ?? item.price ?? item.unit_price ?? 0) || 0;
}

export function filterPosSaleDetailItems(items = [], query = '') {
  if (!Array.isArray(items)) return [];
  const normalized = String(query || '').trim().toLowerCase();
  if (!normalized) return items;
  return items.filter((item) => {
    const name = String(item?.medicineName || item?.medicine_name || item?.name || '').toLowerCase();
    const wh = String(item?.warehouseName || item?.warehouse_name || '').toLowerCase();
    return name.includes(normalized) || wh.includes(normalized);
  });
}

export function calculatePosSaleDetailTotal(sale) {
  if (sale?.totalAmount != null) {
    return Number(sale.totalAmount) || 0;
  }
  if (!Array.isArray(sale?.items) || sale.items.length === 0) return 0;
  return sale.items.reduce((sum, item) => sum + (Number(item?.subtotal) || 0), 0);
}

export function resolveDefaultWarehouseOption(warehouses = [], preferredId = '') {
  if (!Array.isArray(warehouses) || warehouses.length === 0) return null;
  return warehouses.find((w) => String(w.id) === String(preferredId)) || warehouses[0];
}

export function formatPosStockExceededMessage(selectedMedicine, maxStock) {
  const unitLabel = selectedMedicine?.unit_name || selectedMedicine?.unit || '';
  return `Jumlah melebihi stok (Maks. ${maxStock}${unitLabel ? ` ${unitLabel}` : ''}).`;
}

export function extractFirstPosFieldError(value) {
  if (Array.isArray(value)) return value[0] || '';
  return typeof value === 'string' ? value : '';
}


