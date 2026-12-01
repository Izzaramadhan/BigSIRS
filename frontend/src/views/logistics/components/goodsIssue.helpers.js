/*
 * Fungsi murni modul Pengeluaran Barang: opsi paginasi, status dokumen, format tampilan,
 * label aksesibel baris, normalisasi pilihan petugas, validasi form, pemetaan error 422,
 * dan penyusunan payload create/update dokumen pengeluaran.
 */

import { formatDateDMY, parseDateSafe } from '@/utils/dateFormatters';

export const PER_PAGE_OPTIONS = [10, 25, 50, 100];

export function resolveGoodsIssueStatusCode(issue) {
  const rawCode = String(issue?.statusCode ?? issue?.status_code ?? '').trim().toLowerCase();
  const rawStatus = String(issue?.status ?? '').trim().toLowerCase();
  const candidate = rawCode || rawStatus;

  if (candidate === 'completed' || candidate === 'selesai') return 'completed';
  if (candidate === 'cancelled' || candidate === 'dibatalkan') return 'cancelled';
  return 'draft';
}

export function getGoodsIssueStatusTone(status) {
  const normalized = String(status || '').trim().toLowerCase();
  if (normalized === 'selesai' || normalized === 'completed') return 'success';
  if (normalized === 'dibatalkan' || normalized === 'cancelled') return 'danger';
  return 'neutral';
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

export function formatGoodsIssueDate(issue) {
  if (!issue) return '-';
  const formatted = issue.formattedDate || issue.formatted_date;
  if (formatted) return formatted;
  const raw = issue.issue_date || issue.issueDate || issue.date;
  if (typeof raw === 'string' && /^\d{2}-\d{2}-\d{4}$/.test(raw.trim())) {
    return raw.trim();
  }
  return formatDateDMY(raw, '-');
}

export function getGoodsIssuePurposeDisplay(issue) {
  if (!issue) return '-';
  if (typeof issue.notes === 'string' && issue.notes.trim() !== '') {
    return issue.notes.trim();
  }
  if (
    typeof issue.purpose === 'string' &&
    issue.purpose.trim() !== '' &&
    issue.purpose !== 'Kebutuhan Internal' &&
    issue.purpose !== '-'
  ) {
    return issue.purpose.trim();
  }
  return '-';
}

export function formatGoodsIssueRowLabel(issue) {
  if (!issue) return '';
  const officer = issue.officerName || issue.officer_name || 'Pengeluaran';
  const dateLabel = formatGoodsIssueDate(issue);
  const statusLabel = issue.status ? ` [${issue.status}]` : '';
  return `${officer}${dateLabel !== '-' ? ` (${dateLabel})` : ''}${statusLabel}`;
}

export function normalizeOfficerOptions(officers = []) {
  if (!Array.isArray(officers)) return [];
  const seen = new Set();
  const list = [];

  officers.forEach((item, index) => {
    const isObj = typeof item === 'object' && item !== null;
    const rawId = isObj ? item.id ?? null : null;
    const name = String(isObj ? item.name || item.officerName || item.nama || '' : item || '').trim();
    if (!name) return;

    const nip = isObj ? String(item.nip || '').trim() : '';
    const value = rawId !== null && rawId !== undefined && rawId !== '' ? String(rawId) : `name:${name}`;
    if (seen.has(value)) return;
    seen.add(value);

    list.push({
      id: rawId !== null && rawId !== undefined && rawId !== '' ? Number(rawId) || rawId : index + 1,
      value,
      name,
      nip,
      label: nip ? `${name} (${nip})` : name
    });
  });

  return list;
}

export function validateGoodsIssueForm(formData = {}) {
  const errors = {};
  const rawDate = String(formData.date || '').trim();
  const trimmedOfficer = String(formData.officerName || '').trim();
  const notes = typeof formData.notes === 'string' ? formData.notes : '';

  if (!rawDate) {
    errors.date = 'Tanggal wajib diisi.';
  } else if (!/^\d{4}-\d{2}-\d{2}$/.test(rawDate) || !parseDateSafe(rawDate)) {
    errors.date = 'Format tanggal tidak valid.';
  }

  if (!trimmedOfficer) {
    errors.officer = 'Nama petugas wajib dipilih atau diisi.';
  } else if (trimmedOfficer.length > 255) {
    errors.officer = 'Nama petugas maksimal 255 karakter.';
  }

  if (notes.length > 1000) {
    errors.notes = 'Keperluan maksimal 1000 karakter.';
  }

  return errors;
}

export function buildGoodsIssuePayload(formData = {}, officers = []) {
  const trimmedOfficer = String(formData.officerName || '').trim();
  const trimmedNotes = String(formData.notes || '').trim();
  const normalizedOfficers = normalizeOfficerOptions(officers);

  let matchedId = formData.officerId ? Number(formData.officerId) : null;
  if (!matchedId && trimmedOfficer) {
    const match = normalizedOfficers.find(
      (opt) => opt.name.toLowerCase() === trimmedOfficer.toLowerCase()
    );
    if (match && typeof match.id === 'number') {
      matchedId = match.id;
    }
  }

  return {
    date: String(formData.date || '').trim(),
    issue_date: String(formData.date || '').trim(),
    officer_id: matchedId || null,
    officer_name: trimmedOfficer,
    notes: trimmedNotes,
    purpose: trimmedNotes || 'Kebutuhan Internal'
  };
}

export function mapGoodsIssueApiErrors(fieldErrors = {}) {
  const mapped = {};
  if (!fieldErrors || typeof fieldErrors !== 'object') return mapped;

  const firstMsg = (val) => (Array.isArray(val) ? val[0] : val);

  const dateMsg = firstMsg(fieldErrors.issue_date ?? fieldErrors.date);
  if (dateMsg) {
    mapped.date = String(dateMsg);
  }

  const officerMsg = firstMsg(
    fieldErrors.officer_id ??
      fieldErrors.officerId ??
      fieldErrors.officer_name ??
      fieldErrors.officerName ??
      fieldErrors.officer
  );
  if (officerMsg) {
    mapped.officer = String(officerMsg);
  }

  const notesMsg = firstMsg(fieldErrors.notes ?? fieldErrors.purpose);
  if (notesMsg) {
    mapped.notes = String(notesMsg);
  }

  return mapped;
}

export function formatRupiah(val) {
  const num = Number(val) || 0;
  return 'Rp ' + Math.round(num).toLocaleString('id-ID');
}

export function normalizeWarehouseOptions(warehouses = []) {
  if (!Array.isArray(warehouses)) return [];
  const list = [];
  const seen = new Set();

  warehouses.forEach((w) => {
    if (typeof w !== 'object' || w === null) return;
    const rawId = w.id ?? w.warehouse_id ?? w.warehouseId;
    const name = String(w.name ?? w.nama ?? w.warehouseName ?? w.warehouse_name ?? '').trim();
    if (!rawId || !name) return;

    const id = Number(rawId) || rawId;
    if (seen.has(String(id))) return;
    seen.add(String(id));

    list.push({
      id,
      code: w.code ? String(w.code).trim() : '',
      name
    });
  });

  return list;
}

export function calculateGoodsIssueDetailTotal(items = []) {
  if (!Array.isArray(items) || items.length === 0) return 0;
  return items.reduce((sum, item) => {
    const lineTotal =
      item?.subtotal !== undefined && item?.subtotal !== null
        ? Number(item.subtotal)
        : (Number(item?.quantity) || 0) *
          (Number(item?.unitPrice ?? item?.unit_price ?? item?.price) || 0);
    return sum + (Number.isFinite(lineTotal) ? lineTotal : 0);
  }, 0);
}

export function validateGoodsIssueAddItem({
  warehouseId,
  stockId,
  medicineId,
  quantity,
  maxAvailableStock
} = {}) {
  const errors = {};

  if (!warehouseId) {
    errors.warehouseId = 'Gudang wajib dipilih.';
  }
  if (!stockId || !medicineId) {
    errors.medicineId = 'Nama sediaan obat wajib dipilih.';
  }
  const qty = Number(quantity);
  if (!qty || qty <= 0) {
    errors.quantity = 'Jumlah sediaan harus lebih besar dari 0.';
  } else if (
    maxAvailableStock !== null &&
    maxAvailableStock !== undefined &&
    qty > Number(maxAvailableStock)
  ) {
    errors.quantity = `Jumlah melebihi stok yang tersedia (Maks. ${Number(maxAvailableStock)}).`;
  }

  return errors;
}

export function buildGoodsIssueAddItemPayload({
  warehouseId,
  selectedStock,
  quantity,
  notes
} = {}) {
  const stockId = Number(selectedStock?.stock_id ?? selectedStock?.stockId ?? selectedStock?.id);
  const medicineId = Number(
    selectedStock?.item_id ?? selectedStock?.medicine_id ?? selectedStock?.medicineId
  );
  const unitPrice = Number(
    selectedStock?.selling_price ?? selectedStock?.price ?? selectedStock?.unitPrice ?? 0
  );

  return {
    warehouse_id: Number(warehouseId),
    warehouse_stock_id: stockId,
    stock_id: stockId,
    medicine_id: medicineId,
    quantity: Number(quantity),
    price: unitPrice,
    unit_price: unitPrice,
    unit: selectedStock?.unit_name || selectedStock?.unit || 'Unit',
    batch_number: selectedStock?.batch_number || null,
    expired_date: selectedStock?.expiry_date || selectedStock?.expired_date || null,
    notes: notes ? String(notes).trim() : null
  };
}

export function validateGoodsIssueEditItemQuantity(quantity) {
  const num = Number(quantity);
  if (!num || num <= 0) {
    return 'Jumlah sediaan harus lebih besar dari 0.';
  }
  return '';
}

export function mapGoodsIssueItemApiErrors(fieldErrors = {}) {
  const mapped = {};
  if (!fieldErrors || typeof fieldErrors !== 'object') return mapped;

  const firstMsg = (val) => (Array.isArray(val) ? val[0] : val);

  const whMsg = firstMsg(fieldErrors.warehouse_id ?? fieldErrors.warehouseId);
  if (whMsg) mapped.warehouseId = String(whMsg);

  const stockMsg = firstMsg(
    fieldErrors.stock_id ??
      fieldErrors.warehouse_stock_id ??
      fieldErrors.medicine_id ??
      fieldErrors.medicineId
  );
  if (stockMsg) mapped.medicineId = String(stockMsg);

  const qtyMsg = firstMsg(fieldErrors.quantity ?? fieldErrors['items.0.quantity']);
  if (qtyMsg) mapped.quantity = String(qtyMsg);

  return mapped;
}

export function applyDetailItemLocalMutation(issue, { type, item, itemId } = {}) {
  if (!issue || typeof issue !== 'object') return issue;
  const currentItems = Array.isArray(issue.items) ? [...issue.items] : [];

  let nextItems = currentItems;
  if (type === 'add' && item) {
    nextItems = [...currentItems, item];
  } else if (type === 'update' && item) {
    const targetId = item.id ?? itemId;
    nextItems = currentItems.map((it) => (String(it.id) === String(targetId) ? { ...it, ...item } : it));
  } else if (type === 'delete' && itemId !== undefined && itemId !== null) {
    nextItems = currentItems.filter((it) => String(it.id) !== String(itemId));
  }

  const totalQuantity = nextItems.reduce((sum, it) => sum + (Number(it.quantity) || 0), 0);
  const totalValue = calculateGoodsIssueDetailTotal(nextItems);

  return {
    ...issue,
    items: nextItems,
    itemCount: nextItems.length,
    totalQuantity,
    total_quantity: totalQuantity,
    totalValue,
    total_value: totalValue
  };
}

export function filterGoodsIssueDetailItems(items = [], query = '') {
  if (!Array.isArray(items)) return [];
  const q = String(query ?? '').trim().toLowerCase();
  if (!q) return items;

  return items.filter((it) => {
    const name = (it.medicineName || it.medicine_name || it.name || '').toLowerCase();
    const wh = (it.warehouseName || it.warehouse_name || '').toLowerCase();
    return name.includes(q) || wh.includes(q);
  });
}

export function formatDeleteGoodsIssueItemMessage(item) {
  if (!item) return '';
  const name = item.medicineName || item.medicine_name || item.name || 'Sediaan';
  const unit = item.unit || 'Unit';
  return `Hapus ${name} sejumlah ${item.quantity} ${unit} dari draft pengeluaran ini?`;
}
