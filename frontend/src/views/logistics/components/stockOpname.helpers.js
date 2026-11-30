/*
 * Fungsi murni modul Stok Opname: format tampilan, label aksesibilitas,
 * inisialisasi form koreksi, validasi, pemetaan error API, dan penyusunan payload PATCH.
 */

export function formatRupiah(val) {
  const num = Number(val || 0);
  return 'Rp' + num.toLocaleString('id-ID');
}

export function formatStockQuantity(val) {
  const num = Number(val ?? 0);
  if (Number.isInteger(num)) {
    return num.toLocaleString('id-ID');
  }
  return num.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 2 });
}

export function formatUnitName(item) {
  return item?.unit?.name || item?.unit_name || item?.unit || 'Unit';
}

export function formatWarehouseName(item, fallback = '-') {
  return item?.warehouse?.name || item?.warehouse_name || fallback;
}

export function formatMedicineName(item) {
  return item?.medicine?.name || item?.medicine_name || '-';
}

export function formatBatchNumber(item) {
  return item?.batch_number || item?.batchNumber || '-';
}

export function formatExpirationDisplay(item) {
  return item?.expiration_date_display || item?.expirationDateDisplay || '-';
}

export function getExpirationBadgeTone(item) {
  if (item?.is_expired || item?.isExpired) return 'danger';
  if (item?.is_expiring_soon || item?.isExpiringSoon) return 'warning';
  return 'neutral';
}

export function formatStockRowEditLabel(item) {
  const name = item?.medicine?.name || item?.medicine_name || 'Sediaan';
  const batch = item?.batch_number || item?.batchNumber;
  const warehouse = item?.warehouse?.name || item?.warehouse_name;
  const context = [batch && batch !== '-' ? `Batch ${batch}` : '', warehouse || ''].filter(Boolean);
  return context.length > 0 ? `${name} (${context.join(' - ')})` : name;
}

export function formatEditModalSubtitle(item) {
  if (!item) return '';
  const name = item.medicine?.name || item.medicine_name || '';
  const batch = item.batch_number || item.batchNumber;
  if (batch && batch !== '-') {
    return `${name} (Batch: ${batch})`.trim();
  }
  return name;
}

export function formatPreviousStockText(item) {
  const rawStock = item?.stock ?? item?.quantity ?? 0;
  return `Stok sebelumnya: ${formatStockQuantity(rawStock)} ${formatUnitName(item)}`;
}

export function parseDecimalInput(value) {
  if (value === '' || value === null || value === undefined) {
    return null;
  }
  if (typeof value === 'string') {
    const trimmed = value.trim();
    if (trimmed === '') return null;
    const parsed = Number(trimmed);
    return Number.isFinite(parsed) ? parsed : Number.NaN;
  }
  const num = Number(value);
  return Number.isFinite(num) ? num : Number.NaN;
}

function isValidIsoDate(value) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const [year, month, day] = value.split('-').map(Number);
  const date = new Date(Date.UTC(year, month - 1, day));
  return (
    date.getUTCFullYear() === year &&
    date.getUTCMonth() === month - 1 &&
    date.getUTCDate() === day
  );
}

export function createStockOpnameEditForm(item = null) {
  return {
    stockRowId: item?.id ?? null,
    warehouseName: formatWarehouseName(item, 'Gudang Utama'),
    expiration_date: item?.expiration_date || item?.expirationDate || '',
    selling_price: item?.selling_price ?? item?.sellingPrice ?? 0,
    stock: item?.stock ?? item?.quantity ?? 0
  };
}

/**
 * Validasi input koreksi stok opname.
 * Menerima stok 0 dan desimal, menolak nilai kosong atau negatif pada stok & harga jual.
 * @returns {Record<string, string>}
 */
export function validateStockOpnameEditForm(form) {
  const errors = {};

  const price = parseDecimalInput(form?.selling_price);
  if (price === null || !Number.isFinite(price)) {
    errors.selling_price = 'Harga jual wajib diisi berupa angka.';
  } else if (price < 0) {
    errors.selling_price = 'Harga jual tidak boleh bernilai negatif.';
  }

  const stock = parseDecimalInput(form?.stock);
  if (stock === null || !Number.isFinite(stock)) {
    errors.stock = 'Stok sediaan wajib diisi berupa angka.';
  } else if (stock < 0) {
    errors.stock = 'Stok sediaan tidak boleh bernilai negatif.';
  }

  const rawDate = typeof form?.expiration_date === 'string' ? form.expiration_date.trim() : '';
  if (rawDate !== '' && !isValidIsoDate(rawDate)) {
    errors.expiration_date = 'Format tanggal kadaluarsa tidak valid.';
  }

  return errors;
}

export function toStockOpnamePatchPayload(form) {
  const rawDate = typeof form?.expiration_date === 'string' ? form.expiration_date.trim() : '';
  return {
    expiration_date: rawDate || null,
    selling_price: parseDecimalInput(form?.selling_price),
    stock: parseDecimalInput(form?.stock)
  };
}

function extractFirstError(val) {
  if (Array.isArray(val)) return val[0] || '';
  return typeof val === 'string' ? val : '';
}

export function mapStockOpnameApiErrors(rawErrors) {
  if (!rawErrors || typeof rawErrors !== 'object') {
    return {};
  }
  const mapped = {};
  const expErr = extractFirstError(
    rawErrors.expiration_date ?? rawErrors.expirationDate ?? rawErrors.tgl_kadaluarsa
  );
  if (expErr) mapped.expiration_date = expErr;

  const priceErr = extractFirstError(
    rawErrors.selling_price ?? rawErrors.sellingPrice ?? rawErrors.harga_jual
  );
  if (priceErr) mapped.selling_price = priceErr;

  const stockErr = extractFirstError(rawErrors.stock ?? rawErrors.quantity ?? rawErrors.stok);
  if (stockErr) mapped.stock = stockErr;

  const warehouseErr = extractFirstError(rawErrors.warehouse_id ?? rawErrors.warehouseId);
  if (warehouseErr) mapped.warehouse_id = warehouseErr;

  return mapped;
}
