import { describe, expect, it } from 'vitest'
import {
  buildClinicalSavePayload,
  buildExaminationListParams,
  buildOrderIdempotencySignature,
  classifyExaminationApiError,
  createEmptyClinicalForm,
  extractAllergyNoteFromRecord,
  extractValidExaminationRecord,
  formatCurrencyIDR,
  isPersistedOrderRow,
  isUnknownSaveOutcomeError,
  matchesVisitResponse,
  normalizeBidanFromRecord,
  normalizeDoctorsCatalog,
  normalizeEmployeesRoles,
  normalizeExaminationListItem,
  normalizeHaisFromRecord,
  normalizeLaboratoryCatalog,
  normalizePatientWorkspaceRecord,
  normalizeRadiologyCatalog,
  normalizeSurgeryCatalog,
  partitionOrderSaveEntries,
  partitionResepSaveState,
  reconcileOrdersFromServerSnapshot,
  resolveOrderCatalogCode,
  verifiedPriceOrNull,
} from '../examination.helpers'

describe('examination.helpers', () => {
  it('verifiedPriceOrNull rejects null, empty, and NaN while keeping numeric zero or positive', () => {
    expect(verifiedPriceOrNull(null)).toBeNull()
    expect(verifiedPriceOrNull(undefined)).toBeNull()
    expect(verifiedPriceOrNull('')).toBeNull()
    expect(verifiedPriceOrNull('abc')).toBeNull()
    expect(verifiedPriceOrNull(-10)).toBeNull()
    expect(verifiedPriceOrNull(0)).toBe(0)
    expect(verifiedPriceOrNull('25000')).toBe(25000)
    expect(formatCurrencyIDR(null)).toBe('—')
  })

  it('builds list query params omitting default "Semua ..." filter values', () => {
    expect(
      buildExaminationListParams({
        page: 2,
        perPage: 25,
        search: '  Budi   Santoso ',
        sortColumn: 'waktu',
        sortDirection: 'desc',
        filters: {
          customStartDate: '2026-12-01',
          customEndDate: '2026-12-01',
          polyclinic: 'Semua Poliklinik',
          doctor: 'Semua Dokter Pemeriksa',
          status: 'Sedang Diperiksa',
        },
      }),
    ).toEqual({
      page: 2,
      per_page: 25,
      q: 'Budi Santoso',
      date_from: '2026-12-01',
      date_to: '2026-12-01',
      status: 'Sedang Diperiksa',
      sort_by: 'waktu_mulai_periksa',
      sort_direction: 'desc',
    })
  })

  it('normalizes examination list row without inventing fake mock strings', () => {
    const row = normalizeExaminationListItem({
      id: 11,
      queue_number: 'A-011',
      patient: { name: 'Siti Aminah', medical_record_number: '000011', gender: 'P' },
      polyclinic_info: { name: 'Poli Gigi' },
      doctor_info: { name: 'drg. Rina' },
      status: 'Menunggu',
    })

    expect(row.patient_name).toBe('Siti Aminah')
    expect(row.medical_record_number).toBe('000011')
    expect(row.polyclinic).toBe('Poli Gigi')
    expect(row.doctor).toBe('drg. Rina')
    expect(row.status).toBe('Menunggu')
  })

  it('extractValidExaminationRecord rejects missing or id-less payloads', () => {
    expect(() => extractValidExaminationRecord(null)).toThrow('tidak ditemukan')
    expect(() => extractValidExaminationRecord({})).toThrow('tidak ditemukan')
    expect(() => extractValidExaminationRecord([])).toThrow('tidak ditemukan')
    expect(extractValidExaminationRecord({ data: { id: 7, status: 'Menunggu' } })).toEqual({
      id: 7,
      status: 'Menunggu',
    })
  })

  it('classifies network, 404, and 422 errors cleanly', () => {
    expect(classifyExaminationApiError(new Error('Network Error'))).toContain('Koneksi ke server backend gagal')
    expect(
      classifyExaminationApiError({
        response: { status: 404, data: { message: 'Kunjungan hilang' } },
      }),
    ).toBe('Kunjungan hilang')
    expect(
      classifyExaminationApiError({
        response: {
          status: 422,
          data: { message: 'Validation failed', errors: { doctor: ['Dokter wajib dipilih'] } },
        },
      }),
    ).toBe('Dokter wajib dipilih')
  })

  it('createEmptyClinicalForm uses blank strings instead of hardcoded mock vitals', () => {
    const empty = createEmptyClinicalForm()
    expect(empty.vitals.systole).toBe('')
    expect(empty.vitals.diastole).toBe('')
    expect(empty.vitals.blood_pressure).toBe('')
    expect(empty.vitals.heart_rate).toBe('')
    expect(empty.nursing.general_condition).toBe('')
    expect(empty.resume.blood_type).toBe('')
  })

  it('hydrates full patient workspace state from ExaminationResource API payload without mock fallbacks', () => {
    const state = normalizePatientWorkspaceRecord({
      id: 19,
      patient_name: 'Ahmad Yani',
      medical_record_number: 'RM-019',
      doctor: 'dr. Andhika',
      allergy_note: 'Alergi Amoksisilin',
      vitals: { blood_pressure: '130/85', heart_rate: '84', temperature: '36.8' },
      soap: {
        subjective: 'Nyeri tenggorokan',
        objective: 'Faring hiperemis',
        assessment: 'Faringitis akut',
        plan: 'Edukasi minum hangat',
      },
      physical: { head: 'Normocephal', chest: 'Vesikuler', other: 'Tonsil T2/T2' },
      diagnoses: [
        { id: 101, code: 'J02.9', name: 'Acute pharyngitis', type: 'Primer', notes: 'Akut' },
      ],
      procedures: [
        { id: 201, procedure_id: 5, code: 'PRC-5', name: 'Tindakan Poliklinik', price: 75000, qty: 2 },
      ],
      orders: {
        pharmacy: [{ prescription_id: 301, medicine_name: 'Paracetamol', quantity: 10, price: 2500 }],
        lab: [{ order_id: 401, name: 'Darah Lengkap', price: null }],
        radiology: [{ order_id: 501, name: 'Thorax PA Koas', price: 120000 }],
      },
      visit_history: [{ id: 8, date: '2026-10-01', polyclinic: 'Poli Umum', diagnosis: 'ISPA' }],
    })

    expect(state.allergyNote).toBe('Alergi Amoksisilin')
    expect(state.clinicalForm.vitals.systole).toBe('130')
    expect(state.clinicalForm.vitals.diastole).toBe('85')
    expect(state.clinicalForm.physical.head_neck).toBe('Normocephal')
    expect(state.clinicalForm.physical.thorax).toBe('Vesikuler')
    expect(state.clinicalForm.physical.localis).toBe('Tonsil T2/T2')
    expect(state.clinicalForm.nursing.physical_exam_note).toBe('Tonsil T2/T2')
    expect(state.diagnoses[0].type).toBe('Utama')
    expect(state.diagnoses[0].notes).toBe('Akut')
    expect(state.procedures[0].subtotal).toBe(150000)
    expect(state.orders.pharmacy[0].persisted).toBe(true)
    expect(state.orders.lab[0].price).toBeNull()
    expect(state.orders.radiology[0].section).toBe('koas')
    expect(state.surgeryReportPersisted).toBe(false)
    expect(state.summary.visit_history).toHaveLength(1)
    expect(extractAllergyNoteFromRecord({ allergies: [{ allergen: 'Debu', reaction: 'Bersin' }] })).toBe(
      'Debu (Bersin)',
    )
  })

  it('normalizes doctors, employees, laboratory, radiology, and surgery catalogs from backend payloads', () => {
    expect(normalizeDoctorsCatalog({ data: [{ name: 'dr. A' }, { nama: 'dr. B' }] })).toEqual([
      'dr. A',
      'dr. B',
    ])

    const roles = normalizeEmployeesRoles({
      data: [
        { person: { nama: 'Bd. Siti, A.Md.Keb' }, position: { name: 'Bidan' } },
        { person: { nama: 'Ns. Agus, S.Kep' }, position: { name: 'Perawat' } },
        { person: { nama: 'Rina Analis, A.Md.AK' }, position: { name: 'Analis Lab' } },
      ],
    })
    expect(roles.midwives).toEqual(['Bd. Siti, A.Md.Keb'])
    expect(roles.paramedics).toEqual(['Ns. Agus, S.Kep'])
    expect(roles.labStaff).toEqual(['Rina Analis, A.Md.AK'])

    const labCats = normalizeLaboratoryCatalog(
      { data: [{ id: 1, name: 'Hematologi', price: 80000, items: [{ id: 10, name: 'Hemoglobin', price: 30000 }] }] },
      { data: [{ id: 10, name: 'Hemoglobin' }, { id: 11, name: 'Kolesterol Total', price: 50000 }] },
    )
    expect(labCats).toHaveLength(2)
    expect(labCats[0].items[0].name).toBe('Hemoglobin')
    expect(labCats[1].items[0].name).toBe('Kolesterol Total')

    const rad = normalizeRadiologyCatalog({
      data: [
        { id: 1, name: 'Thorax PA', price: 150000, group: { name: 'Foto Polos' } },
        { id: 2, name: 'Periapikal Koas', price: 70000, group: { name: 'Radiologi Koas' } },
      ],
    })
    expect(rad.umum[0].items[0].name).toBe('Thorax PA')
    expect(rad.koas[0].items[0].name).toBe('Periapikal Koas')

    const surgery = normalizeSurgeryCatalog({
      specializationsRes: { data: [{ name: 'Bedah Umum' }] },
      roomsRes: { data: [{ id: 3, name: 'OK 1', room_class: { name: 'Kelas I' } }] },
      bedsRes: { data: [{ id: 7, room_id: 3, bed_number: 'Bed 1A' }] },
    })
    expect(surgery.specialties).toEqual(['Bedah Umum'])
    expect(surgery.classes).toEqual(['Kelas I'])
    expect(surgery.roomsByClass['Kelas I'][0].beds).toEqual(['Bed 1A'])
  })

  it('builds clinical save payload safely and never includes allergy fields', () => {
    const form = createEmptyClinicalForm()
    form.dokter.chief_complaint = 'Demam'
    form.soap.subjective = 'Demam 3 hari'
    form.physical.thorax = 'Simetris'
    const payload = buildClinicalSavePayload({
      clinicalForm: form,
      allergyNote: 'Alergi Udang',
      visitId: 77,
    })
    expect(payload).toMatchObject({
      chief_complaint: 'Demam',
      subjective: 'Demam 3 hari',
      physical_chest: 'Simetris',
    })
    expect(payload).not.toHaveProperty('allergy_note')
    expect(payload).not.toHaveProperty('ket_riwayat_alergi_obat_makanan')
    expect(payload).not.toHaveProperty('notes')
  })

  it('matchesVisitResponse verifies visit_id or id_visit when present in API responses', () => {
    expect(matchesVisitResponse({ data: { visit_id: 55 } }, 55)).toBe(true)
    expect(matchesVisitResponse({ data: { visit_id: 55 } }, 77)).toBe(false)
    expect(matchesVisitResponse({ id_visit: '77' }, 77)).toBe(true)
    expect(matchesVisitResponse({ data: { allergy_note: 'Debu' } }, 77)).toBe(true)
    expect(matchesVisitResponse({ data: { visit_id: 55 } }, '')).toBe(false)
  })

  it('normalizes bidan & hais draft states and partitions racikan-only prescriptions safely', () => {
    expect(normalizeBidanFromRecord({}).isPersisted).toBe(false)
    expect(normalizeBidanFromRecord({ bidan: { chief_complaint: 'Mules', persisted: true } }).isPersisted).toBe(true)
    expect(normalizeHaisFromRecord({}).isPersisted).toBe(false)
    expect(normalizeHaisFromRecord({ hais: { logs: [{ id: 1, value: 'Tidak ada' }] } }).isPersisted).toBe(true)

    const racikanOnlyDraft = partitionResepSaveState({
      pharmacy: [],
      racikan: [{ id: 'RCK-1', name: 'Puyer Demam' }],
      canSaveRacikan: false,
    })
    expect(racikanOnlyDraft.onlyDraftRacikan).toBe(true)
    expect(racikanOnlyDraft.pendingRacikan).toHaveLength(1)

    const racikanWithApi = partitionResepSaveState({
      pharmacy: [],
      racikan: [{ id: 'RCK-1', name: 'Puyer Demam' }],
      canSaveRacikan: true,
    })
    expect(racikanWithApi.onlyDraftRacikan).toBe(false)

    const mixedDraft = partitionResepSaveState({
      pharmacy: [{ id: 'RX-1', name: 'Paracetamol' }],
      racikan: [{ id: 'RCK-1', name: 'Puyer Demam' }],
      canSaveRacikan: false,
    })
    expect(mixedDraft.onlyDraftRacikan).toBe(false)
    expect(mixedDraft.pendingPharmacy).toHaveLength(1)
    expect(mixedDraft.allSubmittedReadOnly).toBe(false)

    const allPersisted = partitionResepSaveState({
      pharmacy: [{ id: 101, prescription_id: 777, persisted: true, name: 'Amoxicillin' }],
      racikan: [],
      canSaveRacikan: false,
    })
    expect(allPersisted.allSubmittedReadOnly).toBe(true)
    expect(allPersisted.pendingPharmacy).toHaveLength(0)

    expect(isPersistedOrderRow({ id: 'RX-1', qty: 2 }, 'pharmacy')).toBe(false)
    expect(isPersistedOrderRow({ id: 101, prescription_id: 777 }, 'pharmacy')).toBe(true)
    expect(isPersistedOrderRow({ id: 'RCK-1', persisted: true }, 'racikan')).toBe(true)
    expect(isPersistedOrderRow({ id: 201, order_id: 888 }, 'lab')).toBe(true)
    expect(isPersistedOrderRow({ id: 301, order_id: 999 }, 'radiology')).toBe(true)

    const catalogMap = new Map([
      ['LAB-HB', { item_id: 41, code: 'LAB-HB', name: 'Hemoglobin' }],
      ['LAB-UR', { item_id: 42, code: 'LAB-UR', name: 'Ureum' }],
    ])
    expect(resolveOrderCatalogCode({ order_id: 41, name: 'Ureum' }, catalogMap)).toBe('LAB-UR')
    expect(resolveOrderCatalogCode({ order_id: 41, item_id: 42 }, catalogMap)).toBe('LAB-UR')
    expect(resolveOrderCatalogCode({ order_id: 41, name: 'Item Tak Dikenal' }, catalogMap)).toBeNull()

    const partitioned = partitionOrderSaveEntries(
      [{ id: 201, order_id: 888, name: 'Hemoglobin' }],
      [
        { id: 'draft-1', name: 'Hemoglobin', item_id: 41 },
        { id: 'draft-2', name: 'Ureum', item_id: 42 },
      ],
      'lab',
    )
    expect(partitioned.existingPersisted).toHaveLength(1)
    expect(partitioned.newEntries).toHaveLength(1)
    expect(partitioned.newEntries[0].name).toBe('Ureum')
  })

  it('classifies unknown save outcome errors, builds deterministic idempotency signatures, and reconciles server snapshots cleanly', () => {
    expect(isUnknownSaveOutcomeError(new Error('Network Error'))).toBe(true)
    expect(isUnknownSaveOutcomeError({ response: { status: 408 } })).toBe(true)
    expect(isUnknownSaveOutcomeError({ response: { status: 504 } })).toBe(true)
    expect(isUnknownSaveOutcomeError({ response: { status: 422 } })).toBe(false)
    expect(isUnknownSaveOutcomeError({ response: { status: 409 } })).toBe(false)

    // Identical Lab content produces identical signature even if client temp id changes on retry
    const sigLab1 = buildOrderIdempotencySignature('lab', [{ id: 'LAB-1', item_id: 41, name: 'Hemoglobin' }])
    const sigLab2 = buildOrderIdempotencySignature('lab', [{ id: 'LAB-999', item_id: 41, name: 'hemoglobin' }])
    const sigLabDiff = buildOrderIdempotencySignature('lab', [{ id: 'LAB-999', item_id: 42, name: 'Ureum' }])
    expect(sigLab1).toBe(sigLab2)
    expect(sigLab1).not.toBe(sigLabDiff)

    // Multiset reconciliation distinguishes already-saved prescription row vs newly added identical drug row
    const notYetSaved = reconcileOrdersFromServerSnapshot({
      bucket: 'pharmacy',
      currentOrders: [
        { id: 101, prescription_id: 777, persisted: true, medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1' },
        { id: 'RX-NEW', medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1' },
      ],
      serverOrders: [
        { id: 101, prescription_id: 777, persisted: true, medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1' },
      ],
      pendingItems: [{ id: 'RX-NEW', medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1' }],
    })
    expect(notYetSaved.confirmedAny).toBe(false)
    expect(notYetSaved.allPendingConfirmed).toBe(false)

    const committedOnServer = reconcileOrdersFromServerSnapshot({
      bucket: 'pharmacy',
      currentOrders: [
        { id: 101, prescription_id: 777, persisted: true, medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1' },
        { id: 'RX-NEW', medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1', warehouse: 'Gudang Farmasi' },
      ],
      serverOrders: [
        { id: 101, prescription_id: 777, persisted: true, medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1' },
        { id: 102, prescription_id: 778, persisted: true, medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1' },
      ],
      pendingItems: [{ id: 'RX-NEW', medicine_name: 'Paracetamol', quantity: 10, signa: '3 x 1' }],
    })
    expect(committedOnServer.confirmedAny).toBe(true)
    expect(committedOnServer.allPendingConfirmed).toBe(true)
    expect(committedOnServer.nextOrders).toHaveLength(2)

    // Radiology reconciliation preserves original section hint even when server response omits section
    const radReconciled = reconcileOrdersFromServerSnapshot({
      bucket: 'radiology',
      currentOrders: [],
      serverOrders: [{ id: 301, order_id: 999, name: 'Thorax PA', section: 'umum', persisted: true }],
      pendingItems: [{ id: 'RAD-1', code: 'RAD-THX', name: 'Thorax PA', section: 'koas' }],
    })
    expect(radReconciled.confirmedAny).toBe(true)
    expect(radReconciled.nextOrders[0]).toMatchObject({ code: 'RAD-THX', section: 'koas', persisted: true })
  })
})
