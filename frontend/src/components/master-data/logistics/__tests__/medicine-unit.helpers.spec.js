import { describe, expect, it } from 'vitest'
import { EMPTY } from '../logistics.helpers'
import {
  createMedicineUnitForm,
  formatUnitDescription,
  formatUnitName,
  formatUnitSummary,
  toMedicineUnitPayload,
  UNIT_DESCRIPTION_MAX_LENGTH,
  UNIT_NAME_MAX_LENGTH,
  validateMedicineUnitForm,
} from '../medicine-unit.helpers'

describe('medicine-unit.helpers', () => {
  it('memformat nama, deskripsi, dan ringkasan satuan obat dengan fallback tanda —', () => {
    expect(formatUnitName({ name: '  Tablet  ' })).toBe('Tablet')
    expect(formatUnitName({})).toBe(EMPTY)
    expect(formatUnitDescription({ description: ' Sediaan padat ' })).toBe('Sediaan padat')
    expect(formatUnitDescription({ description: null })).toBe(EMPTY)
    expect(formatUnitSummary({ name: '  Kapsul  ' })).toBe('Kapsul')
    expect(formatUnitSummary(null)).toBe(EMPTY)
  })

  it('menginisialisasi form, memvalidasi, dan menyusun payload satuan obat secara murni', () => {
    expect(createMedicineUnitForm()).toEqual({ name: '', description: '' })
    expect(
      createMedicineUnitForm({ id: 2, name: 'Botol', description: 'Kemasan cair' }),
    ).toEqual({
      name: 'Botol',
      description: 'Kemasan cair',
    })

    expect(validateMedicineUnitForm({ name: '' })).toEqual({
      name: 'Nama satuan obat wajib diisi.',
    })
    expect(
      validateMedicineUnitForm({ name: 'x'.repeat(UNIT_NAME_MAX_LENGTH + 1) }).name,
    ).toContain(`maksimal ${UNIT_NAME_MAX_LENGTH} karakter`)
    expect(
      validateMedicineUnitForm({
        name: 'Tablet',
        description: 'z'.repeat(UNIT_DESCRIPTION_MAX_LENGTH + 1),
      }).description,
    ).toContain(`maksimal ${UNIT_DESCRIPTION_MAX_LENGTH} karakter`)
    expect(validateMedicineUnitForm({ name: 'Tablet', description: '' })).toEqual({})

    expect(toMedicineUnitPayload({ name: '  Tablet  ', description: '' })).toEqual({
      name: 'Tablet',
      description: null,
    })
    expect(toMedicineUnitPayload({ name: ' Vial ', description: ' Injeksi ' })).toEqual({
      name: 'Vial',
      description: 'Injeksi',
    })
  })
})
