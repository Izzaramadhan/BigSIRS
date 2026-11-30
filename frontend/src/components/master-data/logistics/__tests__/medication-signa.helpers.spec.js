import { describe, expect, it } from 'vitest'
import { EMPTY } from '../logistics.helpers'
import {
  createMedicationSignaForm,
  formatSignaName,
  formatSignaSummary,
  SIGNA_NAME_MAX_LENGTH,
  toMedicationSignaPayload,
  validateMedicationSignaForm,
} from '../medication-signa.helpers'

describe('medication-signa.helpers', () => {
  it('memformat nama dan ringkasan signa obat dengan fallback tanda —', () => {
    expect(formatSignaName({ name: '  3 x 1 sehari  ' })).toBe('3 x 1 sehari')
    expect(formatSignaName({})).toBe(EMPTY)
    expect(formatSignaSummary({ name: '  2 x 1 tablet  ' })).toBe('2 x 1 tablet')
    expect(formatSignaSummary(null)).toBe(EMPTY)
  })

  it('menginisialisasi form signa, memvalidasi nama wajib & panjang maks, dan menyusun payload', () => {
    expect(createMedicationSignaForm()).toEqual({ name: '' })
    expect(createMedicationSignaForm({ id: 3, name: '3 x 1 sehari' })).toEqual({
      name: '3 x 1 sehari',
    })

    expect(validateMedicationSignaForm({ name: '  ' })).toEqual({
      name: 'Nama signa obat wajib diisi.',
    })
    expect(
      validateMedicationSignaForm({ name: 's'.repeat(SIGNA_NAME_MAX_LENGTH + 1) }).name,
    ).toContain(`maksimal ${SIGNA_NAME_MAX_LENGTH} karakter`)
    expect(validateMedicationSignaForm({ name: '1 x 1 sebelum tidur' })).toEqual({})

    expect(toMedicationSignaPayload({ name: '  3 x 1 sesudah makan  ' })).toEqual({
      name: '3 x 1 sesudah makan',
    })
  })
})
