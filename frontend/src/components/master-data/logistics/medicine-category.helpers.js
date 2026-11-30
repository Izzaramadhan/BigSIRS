import {
  createNameDescriptionHelpers,
  DESCRIPTION_MAX_LENGTH,
  EMPTY,
  formatOptionalText,
  NAME_MAX_LENGTH,
} from './logistics.helpers'

export const CATEGORY_NAME_MAX_LENGTH = NAME_MAX_LENGTH
export const CATEGORY_DESCRIPTION_MAX_LENGTH = DESCRIPTION_MAX_LENGTH

const { createForm, validateForm, toPayload } = createNameDescriptionHelpers({
  subject: 'kategori obat',
})

export const formatCategoryName = (category) => formatOptionalText(category?.name)
export const formatCategoryDescription = (category) => formatOptionalText(category?.description)
export const formatCategorySummary = (category) => category?.name?.trim() || EMPTY

export const createMedicineCategoryForm = createForm
export const validateMedicineCategoryForm = validateForm
export const toMedicineCategoryPayload = toPayload
