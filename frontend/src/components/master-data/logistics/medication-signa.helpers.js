import {
  createNameDescriptionHelpers,
  EMPTY,
  formatOptionalText,
  NAME_MAX_LENGTH,
} from './logistics.helpers'

export const SIGNA_NAME_MAX_LENGTH = NAME_MAX_LENGTH

const { createForm, validateForm, toPayload } = createNameDescriptionHelpers({
  subject: 'signa obat',
  includeDescription: false,
})

export const formatSignaName = (signa) => formatOptionalText(signa?.name)
export const formatSignaSummary = (signa) => signa?.name?.trim() || EMPTY

export const createMedicationSignaForm = createForm
export const validateMedicationSignaForm = validateForm
export const toMedicationSignaPayload = toPayload
