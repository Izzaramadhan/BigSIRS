import {
  EMPTY,
  formatOptionalText,
  formatRupiah,
  NAME_MAX_LENGTH,
  normalizeText,
  trimNullable,
} from './logistics.helpers'

export const PACKAGE_NAME_MAX_LENGTH = NAME_MAX_LENGTH

export { formatRupiah }

export const formatPackageName = (pkg) => formatOptionalText(pkg?.name)
export const formatPackageSummary = (pkg) => pkg?.name?.trim() || EMPTY
export const formatPackagePrice = (pkg) => formatRupiah(pkg?.price)

export function getPackageMedicineNames(pkg) {
  if (!pkg || !Array.isArray(pkg.items)) return []
  return pkg.items.map((item) => item.medicine?.name || item.medicine_name || '').filter(Boolean)
}

export function resolveMedicinePrice(medicine, { preferSnapshot = false } = {}) {
  const candidates = preferSnapshot
    ? [
        medicine?.unit_price,
        medicine?.medicine?.selling_price_per_unit,
        medicine?.medicine?.unit_price,
        medicine?.medicine?.price,
      ]
    : [medicine?.selling_price_per_unit, medicine?.unit_price, medicine?.price]

  for (const candidate of candidates) {
    if (
      candidate !== null &&
      candidate !== undefined &&
      candidate !== '' &&
      !Number.isNaN(Number(candidate))
    ) {
      return { hasValidPrice: true, value: Number(candidate) }
    }
  }

  return { hasValidPrice: false, value: null }
}

export function normalizePackageItems(items) {
  if (!Array.isArray(items)) return []
  return items.map((item) => {
    const qty = Math.max(1, Math.floor(Number(item.quantity) || 1))
    const resolved = resolveMedicinePrice(item, { preferSnapshot: true })
    const unitPrice = resolved.hasValidPrice ? resolved.value : 0
    const subtotal =
      item.subtotal !== null && item.subtotal !== undefined
        ? Number(item.subtotal)
        : Number((qty * unitPrice).toFixed(2))

    return {
      medicine_id: item.medicine_id,
      medicine_name: item.medicine?.name || item.medicine_name || `Obat #${item.medicine_id}`,
      medicine_unit: item.medicine?.unit?.name || item.medicine_unit || '',
      quantity: qty,
      unit_price: unitPrice,
      subtotal,
      has_no_price: !resolved.hasValidPrice && unitPrice === 0,
    }
  })
}

export function createPackageItemFromMedicine(medicine) {
  const resolved = resolveMedicinePrice(medicine, { preferSnapshot: false })
  const unitPrice = resolved.hasValidPrice ? resolved.value : null
  const qty = 1

  return {
    medicine_id: medicine.id,
    medicine_name: medicine.name,
    medicine_unit: medicine.unit?.name || '',
    quantity: qty,
    unit_price: unitPrice,
    subtotal: unitPrice !== null ? Number((qty * unitPrice).toFixed(2)) : 0,
    has_no_price: !resolved.hasValidPrice,
  }
}

export function recalculatePackageItem(item) {
  const qty = Math.max(1, Math.floor(Number(item.quantity) || 1))
  item.quantity = qty

  if (item.unit_price !== null && item.unit_price !== '' && !Number.isNaN(Number(item.unit_price))) {
    const price = Math.max(0, Number(item.unit_price))
    item.unit_price = price
    item.subtotal = Number((qty * price).toFixed(2))
    item.has_no_price = false
  } else {
    item.subtotal = 0
  }
}

export function calculatePackageTotal(items) {
  const sum = (items || []).reduce((total, item) => total + (Number(item.subtotal) || 0), 0)
  return Number(sum.toFixed(2))
}

export function createMedicinePackageForm(pkg = null) {
  return {
    name: pkg?.name ?? '',
    price: pkg?.price !== null && pkg?.price !== undefined ? Number(pkg.price) || 0 : 0,
    quantity: pkg?.quantity !== null && pkg?.quantity !== undefined ? Number(pkg.quantity) || 0 : 0,
    description: pkg?.description ?? '',
    items: normalizePackageItems(pkg?.items),
  }
}

export function validateMedicinePackageForm(form) {
  const errors = {}
  const name = normalizeText(form?.name)

  if (!name) {
    errors.name = 'Nama paket obat wajib diisi.'
  } else if (name.length > PACKAGE_NAME_MAX_LENGTH) {
    errors.name = `Nama paket obat maksimal ${PACKAGE_NAME_MAX_LENGTH} karakter.`
  }

  const items = Array.isArray(form?.items) ? form.items : []
  if (items.length === 0) {
    errors.items = 'Paket obat harus memiliki minimal satu item obat.'
  }

  items.forEach((item, index) => {
    if (!item.quantity || Number(item.quantity) <= 0) {
      errors[`items.${index}.quantity`] = 'Jumlah obat harus lebih dari 0.'
    }
    if (
      item.unit_price === null ||
      item.unit_price === undefined ||
      item.unit_price === '' ||
      Number.isNaN(Number(item.unit_price))
    ) {
      errors[`items.${index}.unit_price`] = 'Harga satuan obat belum tersedia atau wajib diisi.'
    } else if (Number(item.unit_price) < 0) {
      errors[`items.${index}.unit_price`] = 'Harga satuan tidak boleh negatif.'
    }
  })

  if (form?.price === null || form?.price === undefined || Number(form.price) < 0) {
    errors.price = 'Harga paket tidak boleh negatif.'
  }

  return errors
}

export function toMedicinePackagePayload(form) {
  return {
    name: normalizeText(form?.name),
    price: Number(form?.price) || 0,
    quantity:
      form?.quantity !== null && form?.quantity !== undefined && form?.quantity !== ''
        ? Number(form.quantity)
        : 0,
    description: trimNullable(form?.description),
    items: (form?.items || []).map((item) => ({
      medicine_id: item.medicine_id,
      quantity: Number(item.quantity) || 1,
      unit_price: Number(item.unit_price) || 0,
      subtotal: Number(item.subtotal) || 0,
    })),
  }
}
