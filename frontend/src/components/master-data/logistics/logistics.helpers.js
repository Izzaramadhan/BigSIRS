export const EMPTY = '—'
export const NAME_MAX_LENGTH = 255
export const DESCRIPTION_MAX_LENGTH = 1000
export const OBJECT_CODE_MAX_LENGTH = 50

const TECHNICAL_ERROR_PATTERNS = [
  'sqlstate',
  'stack trace',
  'queryexception',
  'pdoexception',
  'connection refused',
  'base table',
  'unknown column',
  'syntax error',
]

export function normalizeText(value) {
  return String(value ?? '').trim()
}

export function trimNullable(value) {
  const normalized = normalizeText(value)
  return normalized || null
}

export function normalizeLegacySentinel(value) {
  const normalized = normalizeText(value)
  if (!normalized || normalized === '-' || normalized === '\\N') return ''
  return normalized
}

export function formatOptionalText(value, { treatLegacySentinels = false } = {}) {
  const normalized = treatLegacySentinels
    ? normalizeLegacySentinel(value)
    : normalizeText(value)
  return normalized || EMPTY
}

export function formatRupiah(value) {
  if (value === null || value === undefined || value === '') return 'Rp0'
  const num = Number(value)
  if (Number.isNaN(num)) return 'Rp0'
  return (
    'Rp' +
    new Intl.NumberFormat('id-ID', {
      minimumFractionDigits: 0,
      maximumFractionDigits: 2,
    }).format(num)
  )
}

export function getSafeLogisticsErrorMessage(error, fallback = 'Terjadi kesalahan.') {
  const rawMessage = typeof error === 'string' ? error : error?.message
  const text = String(rawMessage ?? '').trim()
  if (!text) return fallback

  const lower = text.toLowerCase()
  if (TECHNICAL_ERROR_PATTERNS.some((pattern) => lower.includes(pattern))) {
    return fallback
  }

  return text
}

export function createNameDescriptionHelpers({
  subject,
  nameMaxLength = NAME_MAX_LENGTH,
  descriptionMaxLength = DESCRIPTION_MAX_LENGTH,
  includeDescription = true,
}) {
  function createForm(item = null) {
    if (!includeDescription) {
      return { name: item?.name ?? '' }
    }
    return {
      name: item?.name ?? '',
      description: item?.description ?? '',
    }
  }

  function validateForm(form) {
    const errors = {}
    const name = normalizeText(form?.name)

    if (!name) {
      errors.name = `Nama ${subject} wajib diisi.`
    } else if (name.length > nameMaxLength) {
      errors.name = `Nama ${subject} maksimal ${nameMaxLength} karakter.`
    }

    if (includeDescription) {
      const description = normalizeText(form?.description)
      if (description.length > descriptionMaxLength) {
        errors.description = `Deskripsi maksimal ${descriptionMaxLength} karakter.`
      }
    }

    return errors
  }

  function toPayload(form) {
    if (!includeDescription) {
      return { name: normalizeText(form?.name) }
    }
    return {
      name: normalizeText(form?.name),
      description: trimNullable(form?.description),
    }
  }

  return { createForm, validateForm, toPayload }
}
