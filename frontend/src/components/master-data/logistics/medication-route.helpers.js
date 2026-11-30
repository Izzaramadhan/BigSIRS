import {
  EMPTY,
  formatOptionalText,
  NAME_MAX_LENGTH,
  normalizeLegacySentinel,
  normalizeText,
  OBJECT_CODE_MAX_LENGTH,
  trimNullable,
} from './logistics.helpers'

export const ROUTE_NAME_MAX_LENGTH = NAME_MAX_LENGTH
export const ROUTE_OBJECT_CODE_MAX_LENGTH = OBJECT_CODE_MAX_LENGTH

export const formatRouteName = (route) => formatOptionalText(route?.name)
export const formatRouteObjectCode = (route) =>
  formatOptionalText(route?.object_code, { treatLegacySentinels: true })
export const formatRouteSummary = (route) => route?.name?.trim() || EMPTY

export function createMedicationRouteForm(route = null) {
  return {
    name: route?.name ?? '',
    object_code: normalizeLegacySentinel(route?.object_code),
  }
}

export function validateMedicationRouteForm(form) {
  const errors = {}
  const name = normalizeText(form?.name)
  const objectCode = normalizeText(form?.object_code)

  if (!name) {
    errors.name = 'Nama jalur masuk obat wajib diisi.'
  } else if (name.length > ROUTE_NAME_MAX_LENGTH) {
    errors.name = `Nama jalur masuk obat maksimal ${ROUTE_NAME_MAX_LENGTH} karakter.`
  }

  if (objectCode.length > ROUTE_OBJECT_CODE_MAX_LENGTH) {
    errors.object_code = `Objek maksimal ${ROUTE_OBJECT_CODE_MAX_LENGTH} karakter.`
  }

  return errors
}

export function toMedicationRoutePayload(form) {
  return {
    name: normalizeText(form?.name),
    object_code: trimNullable(form?.object_code),
  }
}
