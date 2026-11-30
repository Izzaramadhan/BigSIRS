/*
 * Fungsi murni modul Faktur Pembelian: opsi paginasi, margin standar, format tampilan,
 * label aksesibel baris, perhitungan subtotal/diskon/PPN/total, validasi form,
 * pemetaan error 422, dan penyusunan payload create/update faktur.
 */

import { formatDateShort, parseDateSafe } from '@/utils/dateFormatters';

export const PER_PAGE_OPTIONS = [10, 25, 50, 100];

export const STANDARD_MARGINS = [
  { value: 0.28, label: '0.28 (28%) - Standar' },
  { value: 0.26, label: '0.26 (26%)' },
  { value: 0.21, label: '0.21 (21%)' },
  { value: 0.16, label: '0.16 (16%)' },
  { value: 0.09, label: '0.09 (9%)' },
  { value: 0.07, label: '0.07 (7%)' }
];

export const ITEM_ERROR_ALIASES = {
  medicineId: ['medicineId', 'medicine_id', 'item_id'],
  batchNumber: ['batchNumber', 'batch_number'],
  expiredDate: ['expiredDate', 'expired_date'],
  quantity: ['quantity'],
  price: ['price', 'unit_price', 'unitPrice'],
  discount: ['discount', 'discount_value', 'discountValue'],
  margin: ['margin']
};

export function getTodayDateISO() {
  const now = new Date();
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

export function formatNumberID(value) {
  if (value === undefined || value === null || Number.isNaN(Number(value))) {
    return '0';
  }
  return Math.round(Number(value)).toLocaleString('id-ID');
}

export function formatRupiah(value) {
  if (value === undefined || value === null || Number.isNaN(Number(value))) {
    return 'Rp 0';
  }
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0
  }).format(Number(value));
}

export function formatInvoiceDate(dateStr) {
  return formatDateShort(dateStr, '-');
}

export function formatInvoiceRowLabel(invoice) {
  if (!invoice) return '';
  const num = invoice.invoiceNumber || invoice.invoice_number || '';
  const sup = invoice.supplierName || invoice.supplier_name || '';
  if (num && sup) return `${num} (${sup})`;
  return num || sup || 'Faktur';
}

export function calculateItemDiscountAmount(item = {}, gross = 0) {
  const rawDisc = Number(item?.discount) || 0;
  if (rawDisc <= 0 || gross <= 0) return 0;

  if (item?.discountType === 'nominal') {
    return Math.min(rawDisc, gross);
  }
  if (rawDisc > 0 && rawDisc < 1) {
    return gross * rawDisc;
  }
  return gross * (Math.min(rawDisc, 100) / 100);
}

export function calculateInvoiceItemSubtotal(item = {}) {
  const qty = Number(item?.quantity) || 0;
  const price = Number(item?.price) || 0;
  const gross = qty * price;
  const discAmount = calculateItemDiscountAmount(item, gross);
  return Math.max(0, Math.round(gross - discAmount));
}

export function calculateInvoiceTotals(items = [], taxType = 'non_tax', status = 'Belum Lunas') {
  const safeItems = Array.isArray(items) ? items : [];
  let subtotalGross = 0;
  let totalDiscount = 0;

  safeItems.forEach((it) => {
    const qty = Number(it?.quantity) || 0;
    const price = Number(it?.price) || 0;
    const gross = qty * price;
    subtotalGross += gross;
    totalDiscount += Math.min(calculateItemDiscountAmount(it, gross), gross);
  });

  const dpp = Math.max(0, subtotalGross - totalDiscount);
  const ppnAmount = taxType === 'ppn_11' ? Math.round(dpp * 0.11) : 0;
  const totalAmount = Math.round(dpp + ppnAmount);
  const remainingBill = status === 'Lunas' ? 0 : totalAmount;

  return {
    subtotalGross: Math.round(subtotalGross),
    totalDiscount: Math.round(totalDiscount),
    dpp: Math.round(dpp),
    ppnAmount,
    totalAmount,
    remainingBill
  };
}

function isValidYmd(dateStr) {
  if (!dateStr || typeof dateStr !== 'string') return false;
  const trimmed = dateStr.trim();
  return /^\d{4}-\d{2}-\d{2}$/.test(trimmed) && Boolean(parseDateSafe(trimmed));
}

export function validateInvoiceForm(formData = {}) {
  const errors = {};
  const invoiceDate = String(formData.invoiceDate || '').trim();
  const invoiceNumber = String(formData.invoiceNumber || '').trim();
  const dueDate = String(formData.dueDate || '').trim();
  const status = formData.status || 'Belum Lunas';
  const items = Array.isArray(formData.items) ? formData.items : [];

  if (!invoiceDate) {
    errors.invoiceDate = 'Tanggal faktur wajib diisi.';
  } else if (!isValidYmd(invoiceDate)) {
    errors.invoiceDate = 'Format tanggal faktur tidak valid.';
  }

  if (!invoiceNumber) {
    errors.invoiceNumber = 'Nomor faktur wajib diisi.';
  }

  if (!formData.supplierId) {
    errors.supplierId = 'Supplier wajib dipilih.';
  }

  if (status === 'Belum Lunas') {
    if (!dueDate) {
      errors.dueDate = 'Tanggal jatuh tempo wajib diisi.';
    } else if (!isValidYmd(dueDate)) {
      errors.dueDate = 'Format tanggal jatuh tempo tidak valid.';
    } else if (invoiceDate && isValidYmd(invoiceDate) && dueDate < invoiceDate) {
      errors.dueDate = 'Tanggal jatuh tempo tidak boleh lebih awal dari tanggal faktur.';
    }
  }

  if (items.length === 0) {
    errors.items = 'Minimal harus menambahkan satu obat/sediaan.';
  } else {
    items.forEach((it, idx) => {
      if (!it.medicineId && !it.medicineName) {
        errors[`items.${idx}.medicineId`] = 'Obat wajib dipilih.';
        errors.items = 'Pastikan semua obat telah dipilih dengan benar.';
      }
      if (Number(it.quantity) <= 0 || Number.isNaN(Number(it.quantity))) {
        errors[`items.${idx}.quantity`] = 'Kuantitas harus lebih besar dari 0.';
        errors.items = 'Pastikan kuantitas obat valid (minimal 1).';
      }
      if (Number(it.price) < 0 || Number.isNaN(Number(it.price))) {
        errors[`items.${idx}.price`] = 'Harga beli tidak boleh negatif.';
      }
      if (Number(it.discount) < 0 || Number.isNaN(Number(it.discount))) {
        errors[`items.${idx}.discount`] = 'Diskon tidak boleh negatif.';
      }
      const exp = String(it.expiredDate || '').trim();
      if (exp && (!isValidYmd(exp) || (invoiceDate && isValidYmd(invoiceDate) && exp < invoiceDate))) {
        errors[`items.${idx}.expiredDate`] = 'Kedaluwarsa tidak boleh sebelum tanggal faktur.';
      }
    });
  }

  return errors;
}

export function buildInvoicePayload(formData = {}) {
  const status = formData.status || 'Belum Lunas';
  const isPaid = status === 'Lunas';
  const items = Array.isArray(formData.items) ? formData.items : [];
  const totals = calculateInvoiceTotals(items, formData.taxType || 'non_tax', status);

  return {
    invoiceNumber: String(formData.invoiceNumber || '').trim(),
    invoiceDate: String(formData.invoiceDate || '').trim(),
    status,
    dueDate: isPaid ? null : (String(formData.dueDate || '').trim() || null),
    supplierId: Number(formData.supplierId),
    taxType: formData.taxType || 'non_tax',
    taxRate: formData.taxType === 'ppn_11' ? 11 : 0,
    notes: formData.notes ? String(formData.notes).trim() : '',
    totalAmount: totals.totalAmount,
    items: items.map((it) => ({
      medicineId: it.medicineId,
      medicineName: it.medicineName,
      batchNumber: it.batchNumber ? String(it.batchNumber).trim() : '',
      expiredDate: it.expiredDate || null,
      quantity: Number(it.quantity),
      unit: it.unit || 'Box',
      isRepack: Boolean(it.isRepack),
      price: Number(it.price),
      discountType: it.discountType || 'percentage',
      discount: Number(it.discount) || 0,
      margin: it.margin != null ? Number(it.margin) : 0.28,
      subtotal: calculateInvoiceItemSubtotal(it)
    }))
  };
}

export function mapInvoiceApiErrors(rawErrors = {}) {
  const mapped = {};
  if (!rawErrors || typeof rawErrors !== 'object') return mapped;

  const firstMsg = (val) => (Array.isArray(val) ? val[0] : val);

  Object.entries(rawErrors).forEach(([key, val]) => {
    const msg = firstMsg(val);
    if (!msg) return;
    mapped[key] = String(msg);
  });

  if (mapped.invoice_number && !mapped.invoiceNumber) {
    mapped.invoiceNumber = mapped.invoice_number;
  }
  if (mapped.invoice_date && !mapped.invoiceDate) {
    mapped.invoiceDate = mapped.invoice_date;
  }
  if (mapped.due_date && !mapped.dueDate) {
    mapped.dueDate = mapped.due_date;
  }
  if (mapped.supplier_id && !mapped.supplierId) {
    mapped.supplierId = mapped.supplier_id;
  }

  return mapped;
}

export function getInvoiceItemError(errors = {}, index, field) {
  if (!errors || typeof errors !== 'object') return '';
  const snakeField = field.replace(/[A-Z]/g, (letter) => `_${letter.toLowerCase()}`);
  const keys = ITEM_ERROR_ALIASES[field] || [field, snakeField];
  for (const key of keys) {
    const message = errors[`items.${index}.${key}`];
    if (message) return String(message);
  }
  return '';
}
