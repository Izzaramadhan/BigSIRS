import { describe, expect, it } from 'vitest'
import {
  createMedicineForm,
  EMPTY,
  formatMedicineCode,
  formatMedicineDescription,
  formatMedicineKfaCode,
  formatMedicineName,
  formatMedicineRelation,
  formatMedicineSummary,
  getSafeMedicineErrorMessage,
  MEDICINE_NAME_MAX_LENGTH,
  mergeGenericOptions,
  normalizeGenericName,
  toMedicinePayload,
  validateGenericName,
  validateMedicineForm,
} from '../medicine.helpers'

describe('medicine.helpers', () => {
  it('memformat kolom obat dan nilai kosong dengan tanda —', () => {
    const med = {
      code: ' OBT-01 ',
      name: ' Paracetamol ',
      kfa_code: ' 93001 ',
      description: ' Penurun demam ',
      unit: { name: 'Tablet' },
      category: { name: 'Analgesik' },
    }
    expect(formatMedicineCode(med)).toBe('OBT-01')
    expect(formatMedicineName(med)).toBe('Paracetamol')
    expect(formatMedicineKfaCode(med)).toBe('93001')
    expect(formatMedicineDescription(med)).toBe('Penurun demam')
    expect(formatMedicineRelation(med, 'unit')).toBe('Tablet')
    expect(formatMedicineRelation(med, 'route')).toBe(EMPTY)
    expect(formatMedicineSummary(med)).toBe('Paracetamol (OBT-01)')

    expect(formatMedicineCode(null)).toBe(EMPTY)
    expect(formatMedicineName({})).toBe(EMPTY)
    expect(formatMedicineKfaCode({})).toBe(EMPTY)
    expect(formatMedicineDescription({})).toBe(EMPTY)
    expect(formatMedicineSummary({})).toBe('obat')
  })

  it('menginisialisasi form dan menyusun payload null-safe dengan ID numerik', () => {
    expect(createMedicineForm()).toEqual({
      code: '',
      name: '',
      kfa_code: '',
      function: '',
      medicine_unit_id: '',
      medicine_category_id: '',
      medicine_classification_id: '',
      medicine_route_id: '',
      generic_medicine_id: '',
      description: '',
    })

    const editForm = createMedicineForm({
      code: 'OBT001',
      name: 'Amoxicillin',
      unit: { id: 4, name: 'Kapsul' },
      medicine_category_id: 2,
    })
    expect(editForm.medicine_unit_id).toBe('4')
    expect(editForm.medicine_category_id).toBe('2')

    expect(
      toMedicinePayload({
        ...editForm,
        code: '  ',
        name: '  Amoxicillin 500mg  ',
        medicine_unit_id: '4',
      }),
    ).toEqual({
      code: null,
      name: 'Amoxicillin 500mg',
      kfa_code: null,
      function: null,
      medicine_unit_id: 4,
      medicine_category_id: 2,
      medicine_classification_id: null,
      medicine_route_id: null,
      generic_medicine_id: null,
      description: null,
    })
  })

  it('memvalidasi nama wajib, batas panjang, dan normalisasi nama generik', () => {
    expect(validateMedicineForm({ name: '   ' })).toEqual({ name: 'Nama obat wajib diisi.' })
    expect(validateMedicineForm({ name: 'x'.repeat(MEDICINE_NAME_MAX_LENGTH + 1) }).name).toContain(
      `maksimal ${MEDICINE_NAME_MAX_LENGTH} karakter`,
    )
    expect(validateMedicineForm({ name: 'Ibuprofen' })).toEqual({})

    expect(normalizeGenericName('  Asam   Mefenamat  ')).toBe('Asam Mefenamat')
    expect(validateGenericName('   ')).toBe('Nama generik wajib diisi.')
    expect(validateGenericName('a'.repeat(256))).toContain('maksimal 255 karakter')
    expect(validateGenericName('Paracetamol')).toBe('')
  })

  it('menjaga opsi generik tersimpan dan menyembunyikan detail error teknis', () => {
    const merged = mergeGenericOptions(
      [{ id: 1, name: 'Paracetamol' }],
      { id: 9, name: 'Ranitidine' },
      9,
    )
    expect(merged.map((x) => x.id)).toEqual([9, 1])
    expect(mergeGenericOptions([{ id: 1, name: 'Paracetamol' }], { id: 1, name: 'Paracetamol' }, 1)).toHaveLength(1)

    expect(
      getSafeMedicineErrorMessage({ status: 500, message: 'SQLSTATE[42S02]: error' }, 'Fallback'),
    ).toBe('Fallback')
    expect(getSafeMedicineErrorMessage({ status: 422, message: 'Kode sudah terdaftar.' }, 'Fallback')).toBe(
      'Kode sudah terdaftar.',
    )
  })
})
