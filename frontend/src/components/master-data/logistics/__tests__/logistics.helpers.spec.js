import { describe, expect, it } from 'vitest'
import {
  createNameDescriptionHelpers,
  DESCRIPTION_MAX_LENGTH,
  EMPTY,
  formatOptionalText,
  formatRupiah,
  getSafeLogisticsErrorMessage,
  NAME_MAX_LENGTH,
  normalizeLegacySentinel,
  normalizeText,
  trimNullable,
} from '../logistics.helpers'

describe('logistics.helpers', () => {
  it('menormalisasi teks, nilai kosong, dan sentinel legacy', () => {
    expect(normalizeText('  Paracetamol  ')).toBe('Paracetamol')
    expect(normalizeText(null)).toBe('')

    expect(trimNullable('  Tablet  ')).toBe('Tablet')
    expect(trimNullable('   ')).toBeNull()

    expect(normalizeLegacySentinel('-')).toBe('')
    expect(normalizeLegacySentinel('\\N')).toBe('')
    expect(normalizeLegacySentinel(' MDCTx01 ')).toBe('MDCTx01')

    expect(formatOptionalText('  Analgesik  ')).toBe('Analgesik')
    expect(formatOptionalText('   ')).toBe(EMPTY)
    expect(formatOptionalText('-', { treatLegacySentinels: true })).toBe(EMPTY)
    expect(formatOptionalText('\\N', { treatLegacySentinels: true })).toBe(EMPTY)
    expect(formatOptionalText('-', { treatLegacySentinels: false })).toBe('-')
  })

  it('memformat nilai Rupiah secara aman untuk angka, desimal, dan input kosong', () => {
    expect(formatRupiah(35000)).toBe('Rp35.000')
    expect(formatRupiah(2251.7)).toBe('Rp2.251,7')
    expect(formatRupiah(0)).toBe('Rp0')
    expect(formatRupiah(null)).toBe('Rp0')
    expect(formatRupiah('')).toBe('Rp0')
    expect(formatRupiah('abc')).toBe('Rp0')
  })

  it('menyaring pesan error teknis dan mempertahankan pesan domain/validasi yang aman', () => {
    expect(
      getSafeLogisticsErrorMessage(
        { message: 'SQLSTATE[23000]: Integrity constraint violation' },
        'Gagal menyimpan.',
      ),
    ).toBe('Gagal menyimpan.')
    expect(
      getSafeLogisticsErrorMessage('Connection refused on host', 'Gagal terhubung.'),
    ).toBe('Gagal terhubung.')
    expect(getSafeLogisticsErrorMessage('', 'Fallback')).toBe('Fallback')
    expect(
      getSafeLogisticsErrorMessage(
        { message: 'Kategori obat tidak dapat dihapus.' },
        'Fallback',
      ),
    ).toBe('Kategori obat tidak dapat dihapus.')
  })

  it('membangun helper form nama-deskripsi dan nama-saja lewat createNameDescriptionHelpers', () => {
    const withDesc = createNameDescriptionHelpers({ subject: 'kategori obat' })
    expect(withDesc.createForm()).toEqual({ name: '', description: '' })
    expect(withDesc.validateForm({ name: '' })).toEqual({
      name: 'Nama kategori obat wajib diisi.',
    })
    expect(
      withDesc.validateForm({ name: 'a'.repeat(NAME_MAX_LENGTH + 1) }).name,
    ).toContain(`maksimal ${NAME_MAX_LENGTH} karakter`)
    expect(
      withDesc.validateForm({
        name: 'Valid',
        description: 'd'.repeat(DESCRIPTION_MAX_LENGTH + 1),
      }).description,
    ).toContain(`maksimal ${DESCRIPTION_MAX_LENGTH} karakter`)
    expect(withDesc.toPayload({ name: '  Obat  ', description: '   ' })).toEqual({
      name: 'Obat',
      description: null,
    })

    const nameOnly = createNameDescriptionHelpers({
      subject: 'signa obat',
      includeDescription: false,
    })
    expect(nameOnly.createForm({ name: '3 x 1' })).toEqual({ name: '3 x 1' })
    expect(nameOnly.toPayload({ name: '  3 x 1  ' })).toEqual({ name: '3 x 1' })
  })
})
