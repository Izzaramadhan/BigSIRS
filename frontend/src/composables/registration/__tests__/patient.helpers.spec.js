import { describe, it, expect } from 'vitest'
import {
  buildPatientListParams,
  buildPatientPayload,
  buildPatientSearchParams,
  classifyPatientApiError,
  computeAgeYearsMonths,
  createEmptyPatientForm,
  extractPatientFormErrors,
  extractValidPatientDetail,
  formatBirthDateWithExactAge,
  formatGuarantorLabel,
  formatQueueNumber,
  formatWilayahRegionLabel,
  getGuarantorBadgeTone,
  mapPatientListRow,
  normalizePatientSearchKeyword,
  normalizePatientToForm,
  normalizeWilayahItem,
  sortPatientListRows,
  validatePatientForm,
  validatePatientSearchCriteria,
} from '../patient.helpers'

describe('patient.helpers', () => {
  it('memformat nomor antrean dan tanggal umur secara akurat', () => {
    expect(formatQueueNumber(1)).toBe('P001')
    expect(formatQueueNumber(25)).toBe('P025')
    expect(computeAgeYearsMonths('2000-01-10', new Date(2026, 2, 15))).toBe('26 Thn 2 Bln')
    expect(formatBirthDateWithExactAge('2000-01-10', new Date(2026, 2, 15))).toBe(
      '10-01-2000 (26 Th 2 Bl 5 hr)',
    )
  })

  it('memvalidasi kata kunci pencarian pasien dan menormalisasi spasi', () => {
    expect(normalizePatientSearchKeyword('  aYu   lestari  ')).toBe('aYu lestari')
    expect(validatePatientSearchCriteria({ keyword: '', birthDate: '' }).valid).toBe(false)
    expect(validatePatientSearchCriteria({ keyword: 'A', birthDate: '' }).valid).toBe(false)
    expect(validatePatientSearchCriteria({ keyword: 'Ay', birthDate: '' }).valid).toBe(true)
    expect(validatePatientSearchCriteria({ keyword: '', birthDate: '1995-01-01' }).valid).toBe(true)

    expect(
      buildPatientSearchParams({ page: 2, keyword: '  aYu   lestari  ', birthDate: '' }),
    ).toEqual({ page: 2, per_page: 20, q: 'aYu lestari' })

    expect(buildPatientListParams({ page: 1, perPage: 10, guarantor: '3' })).toEqual({
      page: 1,
      per_page: 10,
      guarantor: '3',
      guarantor_id: 3,
    })
  })

  it('memetakan dan mengurutkan baris daftar pasien serta label penjamin', () => {
    expect(formatGuarantorLabel('Pasien Umum / Mandiri')).toBe('UMUM')
    expect(getGuarantorBadgeTone('UMUM')).toBe('neutral')
    expect(getGuarantorBadgeTone('BPJS Kesehatan')).toBe('primary')
    expect(getGuarantorBadgeTone('Asuransi Mandiri Inhealth')).toBe('success')

    const rows = [
      mapPatientListRow(
        { id: 1, name: 'Zebra', medical_record_number: '0002', guarantor: { name: 'UMUM' } },
        ['1'],
      ),
      mapPatientListRow(
        { id: 2, name: 'Bambang', medical_record_number: '0001', guarantor: { name: 'BPJS' } },
        [],
      ),
    ]
    expect(rows[0].general_consent).toBe('Sudah diprint')
    expect(rows[1].general_consent).toBe('Belum diprint')

    const sorted = sortPatientListRows(rows, 'nama', 'asc')
    expect(sorted.map((r) => r.patient_name)).toEqual(['Bambang', 'Zebra'])
  })

  it('menormalisasi wilayah dan payload pendaftaran pasien baru', () => {
    const w = normalizeWilayahItem({
      id: '3404070001',
      code: '3404070001',
      name: 'Condongcatur',
      district_id: '3404070',
      district_name: 'Depok',
      regency_id: '3404',
      regency_name: 'Sleman',
      province_id: '34',
      province_name: 'D.I. Yogyakarta',
    })
    expect(w.kodepos).toBe('70001')
    expect(formatWilayahRegionLabel(w)).toBe('Condongcatur — Kec. Depok — Sleman — D.I. Yogyakarta')

    const form = createEmptyPatientForm('create')
    form.nik = '3404011205900001'
    form.name = '  Budi Santoso  '
    form.birth_place = 'Sleman'
    form.birth_date = '1990-05-12'
    form.address = 'Jl. Kaliurang KM 5'
    form.region = 'Condongcatur — Kec. Depok'
    form.village_id = '3404070001'
    form.district_id = '3404070'
    form.regency_id = '3404'
    form.province_id = '34'
    form.phone = '08123456789'
    form.guarantor_id = '2'
    form.guarantor = 'UMUM'

    expect(validatePatientForm(form, { mode: 'create', today: '2026-12-01' }).valid).toBe(true)

    const payload = buildPatientPayload(form, {
      mode: 'create',
      selectedGuarantor: { numericId: 2, name: 'UMUM' },
      isSelfPaySelected: true,
    })
    expect(payload.name).toBe('Budi Santoso')
    expect(payload.guarantor_id).toBe(2)
    expect(payload.insurance_number).toBeNull()
  })

  it('memvalidasi field wajib dan memetakan error 422 termasuk variasi key Nama Lengkap', () => {
    const emptyForm = createEmptyPatientForm('create')
    const validation = validatePatientForm(emptyForm, { mode: 'create' })
    expect(validation.valid).toBe(false)
    expect(validation.errors.name).toBe('Nama lengkap wajib diisi.')
    expect(validation.errors.nik).toContain('16 digit')

    const apiErr422 = {
      response: {
        status: 422,
        data: {
          message: 'The given data was invalid.',
          errors: {
            nama_lengkap: ['Nama lengkap maksimal 50 karakter.'],
            province_id: ['Provinsi yang dipilih tidak valid.'],
            'emergency_contact.phone': ['No. HP keluarga tidak valid.'],
          },
        },
      },
    }
    const mapped = extractPatientFormErrors(apiErr422)
    expect(mapped.isValidation).toBe(true)
    expect(mapped.fieldErrors.name).toBe('Nama lengkap maksimal 50 karakter.')
    expect(mapped.fieldErrors.region).toBe('Provinsi yang dipilih tidak valid.')
    expect(mapped.fieldErrors.province_id).toBe('Provinsi yang dipilih tidak valid.')
    expect(mapped.fieldErrors.emergency_contact_phone).toBe('No. HP keluarga tidak valid.')

    expect(classifyPatientApiError(new Error('Network'))).toContain('Tidak dapat terhubung ke server')
  })

  it('memetakan data pasien ke form edit dan menolak detail pasien invalid', () => {
    const editForm = normalizePatientToForm({
      id: 777,
      name: 'AYU',
      birth_date: '1991-10-06',
      gender: 'P',
      blood_type: 'o',
      religion: 'katholik',
      marital_status: 'cerai hidup',
      allergies: { status: 'ada', notes: 'Udang' },
      fast_track: true,
      guarantor: { id: 3, name: 'BPJS' },
    })
    expect(editForm.has_allergy).toBe('ada')
    expect(editForm.allergy_notes).toBe('Udang')
    expect(editForm.is_fast_track).toBe('ya')
    expect(editForm.blood_type).toBe('O')
    expect(editForm.marital_status).toBe('CERAI HIDUP')
    expect(editForm.guarantor_id).toBe(3)

    expect(extractValidPatientDetail({ data: { id: 777, name: 'AYU' } })).toEqual({
      id: 777,
      name: 'AYU',
    })
    expect(() => extractValidPatientDetail({ data: [] })).toThrow(
      'Data pasien tidak ditemukan di server.',
    )
    expect(() => extractValidPatientDetail({})).toThrow('Data pasien tidak ditemukan di server.')
  })
})
