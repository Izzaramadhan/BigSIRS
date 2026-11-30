import { describe, expect, it } from 'vitest'
import { EMPTY } from '../logistics.helpers'
import {
  createMedicationRouteForm,
  formatRouteName,
  formatRouteObjectCode,
  formatRouteSummary,
  ROUTE_NAME_MAX_LENGTH,
  ROUTE_OBJECT_CODE_MAX_LENGTH,
  toMedicationRoutePayload,
  validateMedicationRouteForm,
} from '../medication-route.helpers'

describe('medication-route.helpers', () => {
  it('memformat nama rute dan membersihkan sentinel legacy pada object_code', () => {
    expect(formatRouteName({ name: '  ORAL  ' })).toBe('ORAL')
    expect(formatRouteName({})).toBe(EMPTY)

    expect(formatRouteObjectCode({ object_code: '  MDCTx000000002  ' })).toBe('MDCTx000000002')
    expect(formatRouteObjectCode({ object_code: '-' })).toBe(EMPTY)
    expect(formatRouteObjectCode({ object_code: '\\N' })).toBe(EMPTY)
    expect(formatRouteObjectCode({ object_code: null })).toBe(EMPTY)

    expect(formatRouteSummary({ name: '  TOPICAL  ' })).toBe('TOPICAL')
    expect(formatRouteSummary({})).toBe(EMPTY)
  })

  it('menginisialisasi form rute, memvalidasi batas field, dan menyusun payload bersih', () => {
    expect(createMedicationRouteForm()).toEqual({ name: '', object_code: '' })
    expect(
      createMedicationRouteForm({ id: 1, name: 'ORAL', object_code: '\\N' }),
    ).toEqual({
      name: 'ORAL',
      object_code: '',
    })
    expect(
      createMedicationRouteForm({ id: 2, name: 'IV', object_code: 'MDCTx03' }),
    ).toEqual({
      name: 'IV',
      object_code: 'MDCTx03',
    })

    expect(validateMedicationRouteForm({ name: '   ' })).toEqual({
      name: 'Nama jalur masuk obat wajib diisi.',
    })
    expect(
      validateMedicationRouteForm({ name: 'x'.repeat(ROUTE_NAME_MAX_LENGTH + 1) }).name,
    ).toContain(`maksimal ${ROUTE_NAME_MAX_LENGTH} karakter`)
    expect(
      validateMedicationRouteForm({
        name: 'ORAL',
        object_code: 'c'.repeat(ROUTE_OBJECT_CODE_MAX_LENGTH + 1),
      }).object_code,
    ).toContain(`maksimal ${ROUTE_OBJECT_CODE_MAX_LENGTH} karakter`)
    expect(validateMedicationRouteForm({ name: 'ORAL', object_code: 'MDCTx02' })).toEqual({})

    expect(toMedicationRoutePayload({ name: '  ORAL  ', object_code: '  ' })).toEqual({
      name: 'ORAL',
      object_code: null,
    })
    expect(
      toMedicationRoutePayload({ name: ' INTRAVENA ', object_code: ' MDCTx03 ' }),
    ).toEqual({
      name: 'INTRAVENA',
      object_code: 'MDCTx03',
    })
  })
})
