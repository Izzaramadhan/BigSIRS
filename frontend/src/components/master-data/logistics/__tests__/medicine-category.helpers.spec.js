import { describe, expect, it } from 'vitest'
import { EMPTY } from '../logistics.helpers'
import {
  CATEGORY_DESCRIPTION_MAX_LENGTH,
  CATEGORY_NAME_MAX_LENGTH,
  createMedicineCategoryForm,
  formatCategoryDescription,
  formatCategoryName,
  formatCategorySummary,
  toMedicineCategoryPayload,
  validateMedicineCategoryForm,
} from '../medicine-category.helpers'

describe('medicine-category.helpers', () => {
  it('memformat nama, deskripsi, dan ringkasan kategori obat dengan fallback tanda —', () => {
    expect(formatCategoryName({ name: '  Analgesik  ' })).toBe('Analgesik')
    expect(formatCategoryName(null)).toBe(EMPTY)
    expect(formatCategoryDescription({ description: ' Pereda nyeri ' })).toBe('Pereda nyeri')
    expect(formatCategoryDescription({ description: '' })).toBe(EMPTY)
    expect(formatCategorySummary({ name: '  Antibiotik  ' })).toBe('Antibiotik')
    expect(formatCategorySummary({})).toBe(EMPTY)
  })

  it('menginisialisasi form, memvalidasi, dan menyusun payload kategori obat tanpa mutasi Vue', () => {
    expect(createMedicineCategoryForm()).toEqual({ name: '', description: '' })
    expect(
      createMedicineCategoryForm({ id: 1, name: 'Vitamin', description: 'Suplemen' }),
    ).toEqual({
      name: 'Vitamin',
      description: 'Suplemen',
    })

    expect(validateMedicineCategoryForm({ name: '   ' })).toEqual({
      name: 'Nama kategori obat wajib diisi.',
    })
    expect(
      validateMedicineCategoryForm({ name: 'x'.repeat(CATEGORY_NAME_MAX_LENGTH + 1) }).name,
    ).toContain(`maksimal ${CATEGORY_NAME_MAX_LENGTH} karakter`)
    expect(
      validateMedicineCategoryForm({
        name: 'Vitamin',
        description: 'y'.repeat(CATEGORY_DESCRIPTION_MAX_LENGTH + 1),
      }).description,
    ).toContain(`maksimal ${CATEGORY_DESCRIPTION_MAX_LENGTH} karakter`)
    expect(validateMedicineCategoryForm({ name: 'Analgesik', description: 'Pereda nyeri' })).toEqual(
      {},
    )

    expect(toMedicineCategoryPayload({ name: '  Analgesik ', description: '   ' })).toEqual({
      name: 'Analgesik',
      description: null,
    })
    expect(
      toMedicineCategoryPayload({ name: ' Analgesik ', description: '  Obat nyeri  ' }),
    ).toEqual({
      name: 'Analgesik',
      description: 'Obat nyeri',
    })
  })
})
