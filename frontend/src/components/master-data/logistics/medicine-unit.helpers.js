import {
  createNameDescriptionHelpers,
  DESCRIPTION_MAX_LENGTH,
  EMPTY,
  formatOptionalText,
  NAME_MAX_LENGTH,
} from './logistics.helpers'

export const UNIT_NAME_MAX_LENGTH = NAME_MAX_LENGTH
export const UNIT_DESCRIPTION_MAX_LENGTH = DESCRIPTION_MAX_LENGTH

const { createForm, validateForm, toPayload } = createNameDescriptionHelpers({
  subject: 'satuan obat',
})

export const formatUnitName = (unit) => formatOptionalText(unit?.name)
export const formatUnitDescription = (unit) => formatOptionalText(unit?.description)
export const formatUnitSummary = (unit) => unit?.name?.trim() || EMPTY

export const createMedicineUnitForm = createForm
export const validateMedicineUnitForm = validateForm
export const toMedicineUnitPayload = toPayload
