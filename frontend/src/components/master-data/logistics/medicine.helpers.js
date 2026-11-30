/*
 * Fungsi murni modul Obat: format tampilan, inisialisasi form, validasi,
 * penyusunan payload, helper opsi generik, dan sanitasi pesan error.
 */

export const EMPTY = '—'
export const MEDICINE_CODE_MAX_LENGTH = 255
export const MEDICINE_NAME_MAX_LENGTH = 255
export const MEDICINE_KFA_CODE_MAX_LENGTH = 255
export const MEDICINE_FUNCTION_MAX_LENGTH = 255
export const MEDICINE_DESCRIPTION_MAX_LENGTH = 1000
export const GENERIC_NAME_MAX_LENGTH = 255

const TECHNICAL_ERROR_PATTERN = /sqlstate|syntax error|stack trace|pdoexception|queryexception/i

function trimmedOrEmpty(value) {
  return String(value ?? '').trim()
}

function trimmedOrNull(value) {
  const normalized = trimmedOrEmpty(value)
  return normalized || null
}

function toRelationIdString(directId, relation) {
  const id = directId ?? relation?.id
  return id === null || id === undefined || id === '' ? '' : String(id)
}

function toNullableIdNumber(value) {
  if (value === null || value === undefined || value === '') return null
  const num = Number(value)
  return Number.isFinite(num) ? num : null
}

export function formatMedicineCode(medicine) {
  return trimmedOrNull(medicine?.code) || EMPTY
}

export function formatMedicineName(medicine) {
  return trimmedOrNull(medicine?.name) || EMPTY
}

export function formatMedicineRelation(medicine, relationKey) {
  return trimmedOrNull(medicine?.[relationKey]?.name) || EMPTY
}

export function formatMedicineKfaCode(medicine) {
  return trimmedOrNull(medicine?.kfa_code) || EMPTY
}

export function formatMedicineDescription(medicine) {
  return trimmedOrNull(medicine?.description) || EMPTY
}

/** Ringkasan nama & kode obat untuk label aksesibilitas dan dialog konfirmasi hapus. */
export function formatMedicineSummary(medicine) {
  const code = trimmedOrEmpty(medicine?.code)
  const name = trimmedOrEmpty(medicine?.name)
  if (code && name) return `${name} (${code})`
  return name || code || 'obat'
}

export function createMedicineForm(medicine = null) {
  return {
    code: medicine?.code ?? '',
    name: medicine?.name ?? '',
    kfa_code: medicine?.kfa_code ?? '',
    function: medicine?.function ?? '',
    medicine_unit_id: toRelationIdString(medicine?.medicine_unit_id, medicine?.unit),
    medicine_category_id: toRelationIdString(medicine?.medicine_category_id, medicine?.category),
    medicine_classification_id: toRelationIdString(
      medicine?.medicine_classification_id,
      medicine?.classification,
    ),
    medicine_route_id: toRelationIdString(medicine?.medicine_route_id, medicine?.route),
    generic_medicine_id: toRelationIdString(medicine?.generic_medicine_id, medicine?.generic),
    description: medicine?.description ?? '',
  }
}

/** @returns {Record<string, string>} kosong jika valid */
export function validateMedicineForm(form) {
  const errors = {}
  const name = trimmedOrEmpty(form?.name)
  const code = trimmedOrEmpty(form?.code)
  const kfaCode = trimmedOrEmpty(form?.kfa_code)
  const fn = trimmedOrEmpty(form?.function)
  const description = trimmedOrEmpty(form?.description)

  if (!name) {
    errors.name = 'Nama obat wajib diisi.'
  } else if (name.length > MEDICINE_NAME_MAX_LENGTH) {
    errors.name = `Nama obat maksimal ${MEDICINE_NAME_MAX_LENGTH} karakter.`
  }

  if (code.length > MEDICINE_CODE_MAX_LENGTH) {
    errors.code = `Kode obat maksimal ${MEDICINE_CODE_MAX_LENGTH} karakter.`
  }
  if (kfaCode.length > MEDICINE_KFA_CODE_MAX_LENGTH) {
    errors.kfa_code = `Kode KFA maksimal ${MEDICINE_KFA_CODE_MAX_LENGTH} karakter.`
  }
  if (fn.length > MEDICINE_FUNCTION_MAX_LENGTH) {
    errors.function = `Fungsi obat maksimal ${MEDICINE_FUNCTION_MAX_LENGTH} karakter.`
  }
  if (description.length > MEDICINE_DESCRIPTION_MAX_LENGTH) {
    errors.description = `Deskripsi maksimal ${MEDICINE_DESCRIPTION_MAX_LENGTH} karakter.`
  }

  return errors
}

export function toMedicinePayload(form) {
  return {
    code: trimmedOrNull(form?.code),
    name: trimmedOrEmpty(form?.name),
    kfa_code: trimmedOrNull(form?.kfa_code),
    function: trimmedOrNull(form?.function),
    medicine_unit_id: toNullableIdNumber(form?.medicine_unit_id),
    medicine_category_id: toNullableIdNumber(form?.medicine_category_id),
    medicine_classification_id: toNullableIdNumber(form?.medicine_classification_id),
    medicine_route_id: toNullableIdNumber(form?.medicine_route_id),
    generic_medicine_id: toNullableIdNumber(form?.generic_medicine_id),
    description: trimmedOrNull(form?.description),
  }
}

export function normalizeGenericName(name) {
  return trimmedOrEmpty(name).replace(/\s+/g, ' ')
}

export function validateGenericName(name) {
  const normalized = normalizeGenericName(name)
  if (!normalized) return 'Nama generik wajib diisi.'
  if (normalized.length > GENERIC_NAME_MAX_LENGTH) {
    return `Nama generik maksimal ${GENERIC_NAME_MAX_LENGTH} karakter.`
  }
  return ''
}

/** Memastikan opsi generik yang sudah terpilih tetap tersedia pada daftar dropdown. */
export function mergeGenericOptions(list = [], targetGeneric = null, targetId = null) {
  const options = Array.isArray(list) ? [...list] : []
  const resolvedId = targetGeneric?.id ?? targetId
  if (!resolvedId || !targetGeneric?.name) return options
  const exists = options.some((item) => String(item.id) === String(resolvedId))
  if (!exists) options.unshift(targetGeneric)
  return options
}

export function getSafeMedicineErrorMessage(normalizedError, fallbackMessage) {
  const status = normalizedError?.status
  const message = normalizedError?.message?.trim()

  if (!message) return fallbackMessage
  if (typeof status === 'number' && status >= 500) return fallbackMessage
  if (TECHNICAL_ERROR_PATTERN.test(message)) return fallbackMessage

  return message
}
