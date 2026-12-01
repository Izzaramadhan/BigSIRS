import { describe, expect, it } from 'vitest'
import {
  ADMISSION_CASE_TYPE_OPTIONS,
  buildAdmissionCreatePayload,
  buildAdmissionEditPayload,
  buildAdmissionListParams,
  classifyAdmissionApiError,
  createEmptyAdmissionCreateForm,
  extractAdmissionFormErrors,
  extractUnpaidBillingInfo,
  extractValidAdmissionRecord,
  filterRawatJalanPolyclinics,
  formatApiDateTimeToDisplay,
  formatBirthDateUppercaseIndo,
  formatTracerDateTime,
  interpretDoctorLookupResult,
  isBpjsGuarantor,
  isDatangSendiriReferral,
  normalizeAdmissionRecord,
  normalizeAdmissionToEditForm,
  resolveDefaultGuarantorId,
  sortAdmissionListRows,
  sortPatientSearchRows,
  splitAdmissionDateTimeToApi,
  validateAdmissionCreateForm,
  validateAdmissionEditForm,
  validateAdmissionModalForm,
} from '../admission.helpers'

describe('admission.helpers', () => {
  it('membangun parameter daftar dan memvalidasi detail admisi', () => {
    expect(buildAdmissionListParams({ page: 2, perPage: 25, guarantor: '3' })).toEqual({
      page: 2,
      per_page: 25,
      guarantor: '3',
      guarantor_id: 3,
    })

    expect(extractValidAdmissionRecord({ data: { id: 88, patient_id: 10 } })).toEqual({
      id: 88,
      patient_id: 10,
    })
    expect(() => extractValidAdmissionRecord({ data: [] })).toThrow(
      'Data admisi tidak ditemukan di server.',
    )
    expect(() => extractValidAdmissionRecord(null)).toThrow('Data admisi tidak ditemukan di server.')
  })

  it('memformat tanggal, label tracer, dan tanggal lahir huruf kapital', () => {
    expect(formatApiDateTimeToDisplay('2026-11-18 09:25:00')).toBe('18-11-2026 09:25:00')
    expect(splitAdmissionDateTimeToApi('18-11-2026 09:25:00')).toEqual({
      admission_date: '2026-11-18',
      admission_time: '09:25:00',
    })
    expect(formatTracerDateTime('2026-11-18', '09:25 WIB')).toBe('18 Nov 2026 09:25:00')
    expect(formatBirthDateUppercaseIndo('2007-01-01')).toBe('01 JANUARI 2007')
    expect(formatBirthDateUppercaseIndo('')).toBe('—')
  })

  it('menormalisasi baris admisi dan mengurutkan daftar admisi serta hasil pencarian pasien', () => {
    const rows = [
      normalizeAdmissionRecord(
        {
          id: 1,
          patient: { id: 10, name: 'Zaki', medical_record_number: 'RM-002' },
          polyclinic: { id: 2, name: 'Poli Umum' },
          guarantor: { id: 3, name: 'BPJS' },
          admission_date: '2026-11-18',
          admission_time: '10:00:00',
        },
        ['1'],
      ),
      normalizeAdmissionRecord(
        {
          id: 2,
          patient_name: 'Ani',
          medical_record_number: 'RM-001',
          polyclinic: 'Poli Anak',
          guarantor_type: 'UMUM',
          admission_date: '2026-11-18',
          admission_time: '08:00:00',
        },
        [],
      ),
    ]

    expect(rows[0].general_consent).toBe('Sudah diprint')
    expect(rows[1].general_consent).toBe('Belum diprint')
    expect(sortAdmissionListRows(rows, 'nama', 'asc').map((r) => r.patient_name)).toEqual([
      'Ani',
      'Zaki',
    ])

    const sortedSearch = sortPatientSearchRows(
      [{ name: 'Zebra' }, { name: 'Ayu' }],
      'name',
      'asc',
    )
    expect(sortedSearch.map((p) => p.name)).toEqual(['Ayu', 'Zebra'])
  })

  it('menafsirkan kondisi dokter, rujukan, penjamin, dan tagihan belum lunas', () => {
    const condA = []
    condA.meta = { has_assigned_doctors: false, total_assigned_doctors: 0 }
    expect(interpretDoctorLookupResult(condA).state).toBe('condition_a')

    const condB = []
    condB.meta = { has_assigned_doctors: true, available_on_schedule: 0 }
    expect(interpretDoctorLookupResult(condB).state).toBe('condition_b')

    expect(interpretDoctorLookupResult([{ id: 1, name: 'dr. Budi' }]).state).toBe('ready')
    expect(isDatangSendiriReferral({ name: 'Datang Sendiri' })).toBe(true)
    expect(isDatangSendiriReferral({ name: 'Rujukan Puskesmas' })).toBe(false)
    expect(isBpjsGuarantor({ code: 'JKN', name: 'BPJS Kesehatan' })).toBe(true)
    expect(
      filterRawatJalanPolyclinics([
        { id: 1, name: 'Poli Umum', is_active: true, service_type: { name: 'Rawat Jalan' } },
        { id: 2, name: 'IGD', is_active: true, service_type: { name: 'Gawat Darurat' } },
        { id: 3, name: 'Poli Nonaktif', is_active: false },
      ]).map((p) => p.id),
    ).toEqual([1])

    expect(
      extractUnpaidBillingInfo({
        has_unpaid_bills: true,
        unpaid_billing_message: 'Tagihan belum lunas.',
      }),
    ).toEqual({ blocked: true, message: 'Tagihan belum lunas.' })
  })

  it('memvalidasi dan membangun payload Create, Edit, Modal serta memetakan 422', () => {
    expect(ADMISSION_CASE_TYPE_OPTIONS).toHaveLength(3)

    const createForm = createEmptyAdmissionCreateForm({
      id: 50,
      emergency_contact: { name: 'Hartono', relationship: 'Ayah', phone: '0812', address: 'Jogja' },
    })
    expect(validateAdmissionCreateForm(createForm).valid).toBe(false)

    createForm.polyclinic_id = 10
    createForm.doctor_id = 101
    createForm.guarantor_id = resolveDefaultGuarantorId({}, [
      { id: '2', numericId: 2, name: 'UMUM', is_self_pay: true },
    ])
    createForm.admission_datetime = '18-11-2026 09:00:00'
    expect(validateAdmissionCreateForm(createForm).valid).toBe(true)

    const payload = buildAdmissionCreatePayload({
      form: createForm,
      patient: { id: 50 },
      idempotencyKey: 'adm_123_abc',
    })
    expect(payload.patient_id).toBe(50)
    expect(payload.polyclinic_id).toBe(10)
    expect(payload.doctor_id).toBe(101)
    expect(payload.idempotency_key).toBe('adm_123_abc')
    expect(payload.admission_date).toBe('2026-11-18')

    const editForm = normalizeAdmissionToEditForm({
      id: 77,
      visit_id: 88,
      patient_id: 50,
      polyclinic_id: 10,
      doctor_id: 101,
      guarantor_id: 2,
      admission_date: '2026-11-18',
      admission_time: '09:15:00',
    })
    expect(editForm.polyclinic_id).toBe('10')
    expect(validateAdmissionEditForm(editForm).valid).toBe(true)
    expect(buildAdmissionEditPayload(editForm).guarantor_id).toBe(2)

    expect(validateAdmissionModalForm({ polyclinic: '', doctor: '', guarantor_id: '' }).valid).toBe(
      false,
    )

    const mapped = extractAdmissionFormErrors({
      response: {
        status: 422,
        data: {
          message: 'Validasi gagal pada isian formulir.',
          errors: {
            doctor_id: ['Dokter tidak tersedia pada jadwal ini.'],
            insurance_number: ['Nomor asuransi tidak valid.'],
            'emergency_contact.phone': ['No. HP wajib valid.'],
          },
        },
      },
    })
    expect(mapped.isValidation).toBe(true)
    expect(mapped.fieldErrors.doctor).toBe('Dokter tidak tersedia pada jadwal ini.')
    expect(mapped.fieldErrors.doctor_id).toBe('Dokter tidak tersedia pada jadwal ini.')
    expect(mapped.fieldErrors.insurance_number).toBe('Nomor asuransi tidak valid.')
    expect(mapped.fieldErrors.family_phone).toBe('No. HP wajib valid.')
    expect(classifyAdmissionApiError(new Error('Network'))).toContain('Tidak dapat terhubung ke server')
  })
})
