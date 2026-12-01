import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import { examinationService } from '@/services/examination/examination.service'
import { useExaminationWorkspace } from '../useExaminationWorkspace'

vi.mock('@/services/examination/examination.service', () => ({
  examinationService: {
    get: vi.fn(),
    updateStatus: vi.fn(),
    saveVitals: vi.fn(),
    saveClinical: vi.fn(),
    saveAllergies: vi.fn(),
    addDiagnosis: vi.fn(),
    deleteDiagnosis: vi.fn(),
    addProcedure: vi.fn(),
    deleteProcedure: vi.fn(),
    savePrescription: vi.fn(),
    saveLabOrder: vi.fn(),
    saveRadiologyOrder: vi.fn(),
  },
}))

function createDeferred() {
  let resolve
  let reject
  const promise = new Promise((res, rej) => {
    resolve = res
    reject = rej
  })
  return { promise, resolve, reject }
}

function makeVisitRecord(id, overrides = {}) {
  return {
    data: {
      id,
      visit_id: id,
      queue_number: `A-${id}`,
      medical_record_number: `0000${id}`,
      patient_name: `Pasien ${id}`,
      gender: 'P',
      polyclinic: 'Poli Umum',
      doctor: 'dr. Andhika',
      status: 'Sedang Diperiksa',
      allergy_note: '',
      vitals: null,
      soap: null,
      physical: null,
      diagnoses: [],
      procedures: [],
      orders: { pharmacy: [], lab: [], radiology: [] },
      visit_history: [],
      ...overrides,
    },
  }
}

describe('useExaminationWorkspace — isolasi mutasi lintas kunjungan', () => {
  const toast = useToast()

  beforeEach(() => {
    vi.resetAllMocks()
    toast.clear()
    delete examinationService.saveSurgeryReport
    delete examinationService.saveBidanAssessment
    delete examinationService.saveHais
    delete examinationService.saveRacikanPrescription
  })

  afterEach(() => {
    toast.clear()
  })

  it('mengabaikan respons simpan alergi kunjungan A yang tiba setelah kunjungan B dibuka agar tidak ikut terkirim saat asesmen B disimpan', async () => {
    const saveAllergyA = createDeferred()
    const loadB = createDeferred()

    examinationService.get
      .mockResolvedValueOnce(makeVisitRecord(55, { patient_name: 'Pasien A', allergy_note: '' }))
      .mockReturnValueOnce(loadB.promise)
    examinationService.saveAllergies.mockReturnValueOnce(saveAllergyA.promise)
    examinationService.saveVitals.mockResolvedValueOnce({ data: {} })
    examinationService.saveClinical.mockResolvedValueOnce({ data: {} })

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(55)
    expect(ws.patientSummary.value.visit_id).toBe(55)

    // Mulai simpan alergi di kunjungan A sebelum selesai
    const pendingSaveA = ws.handleSaveAllergy('Alergi Penisilin Kunjungan A')
    expect(examinationService.saveAllergies).toHaveBeenCalledWith(55, {
      allergy_note: 'Alergi Penisilin Kunjungan A',
      notes: 'Alergi Penisilin Kunjungan A',
    })

    // Pindah ke kunjungan B saat mutasi A masih berjalan
    const pendingLoadB = ws.loadPatientData(77)
    expect(ws.isLoadingPatient.value).toBe(true)
    expect(ws.isSaveLocked.value).toBe(true)

    // Selesaikan pemuatan kunjungan B (tidak punya alergi)
    loadB.resolve(makeVisitRecord(77, { patient_name: 'Pasien B', allergy_note: '' }))
    await pendingLoadB
    expect(ws.patientSummary.value.visit_id).toBe(77)
    expect(ws.allergyNote.value).toBe('')
    expect(ws.isSaveLocked.value).toBe(false)

    // Respons simpan alergi kunjungan A tiba terlambat setelah B terbuka (baik dengan/tanpa visit_id)
    toast.clear()
    saveAllergyA.resolve({ data: { visit_id: 55, allergy_note: 'Alergi Penisilin Kunjungan A' } })
    await pendingSaveA
    await flushPromises()

    expect(ws.allergyNote.value).toBe('')
    expect(ws.hasAllergy.value).toBe(false)
    expect(toast.toasts.value).toHaveLength(0)

    // Simpan asesmen pada kunjungan B tidak boleh mengirim catatan alergi kunjungan A
    ws.handleUpdateClinical({ section: 'soap', patch: { assessment: 'ISPA Ringan B' } })
    await ws.handleSaveClinical('Asesmen Awal Dokter')

    expect(examinationService.saveClinical).toHaveBeenCalledWith(
      77,
      expect.objectContaining({
        assessment: 'ISPA Ringan B',
      }),
    )
    expect(examinationService.saveClinical.mock.calls[0][1]).not.toHaveProperty('allergy_note')
    expect(examinationService.saveClinical.mock.calls[0][1]).not.toHaveProperty('ket_riwayat_alergi_obat_makanan')
  })

  it('mengabaikan respons mutasi tanpa field visit_id bila berasal dari beban kunjungan sebelumnya, termasuk saat error terlambat', async () => {
    const saveAllergyA = createDeferred()
    const saveAllergyB = createDeferred()

    examinationService.get
      .mockResolvedValueOnce(makeVisitRecord(55))
      .mockResolvedValueOnce(makeVisitRecord(77, { allergy_note: 'Alergi Debu B' }))
    examinationService.saveAllergies
      .mockReturnValueOnce(saveAllergyA.promise)
      .mockReturnValueOnce(saveAllergyB.promise)

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(55)
    const pendingSaveA = ws.handleSaveAllergy('Alergi A')

    await ws.loadPatientData(77)
    expect(ws.savingFlags.value.allergy).toBe(false)
    expect(ws.allergyNote.value).toBe('Alergi Debu B')

    // Kunjungan B memulai simpannya sendiri sebelum error A tiba
    const pendingSaveB = ws.handleSaveAllergy('Alergi Seafood B')
    expect(ws.savingFlags.value.allergy).toBe(true)

    toast.clear()
    saveAllergyA.reject({ response: { status: 500, data: { message: 'Timeout A' } } })
    await pendingSaveA

    // Error dari kunjungan A tidak boleh memunculkan toast di B ataupun mematikan spinner B
    expect(toast.toasts.value).toHaveLength(0)
    expect(ws.savingFlags.value.allergy).toBe(true)

    // Simpan B selesai normal tanpa membawa visit_id di mock
    saveAllergyB.resolve({ data: { allergy_note: 'Alergi Seafood B' } })
    await pendingSaveB
    expect(ws.allergyNote.value).toBe('Alergi Seafood B')
    expect(ws.savingFlags.value.allergy).toBe(false)
    expect(toast.toasts.value[0].tone).toBe('success')
  })

  it('mengunci seluruh aksi simpan dan mengosongkan state lama selama kunjungan baru dimuat', async () => {
    const loadB = createDeferred()
    examinationService.saveSurgeryReport = vi.fn()
    examinationService.get
      .mockResolvedValueOnce(
        makeVisitRecord(55, {
          patient_name: 'Pasien Lama A',
          allergy_note: 'Alergi Sulfa',
          diagnoses: [{ id: 1, code: 'A09', name: 'Diare' }],
        }),
      )
      .mockReturnValueOnce(loadB.promise)

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(55)
    expect(ws.allergyNote.value).toBe('Alergi Sulfa')

    // Mulai muat kunjungan baru B
    const pendingLoadB = ws.loadPatientData(77)
    expect(ws.isLoadingPatient.value).toBe(true)
    expect(ws.isSaveLocked.value).toBe(true)
    expect(ws.patientSummary.value.visit_id).toBe('')
    expect(ws.allergyNote.value).toBe('')

    await ws.handleSaveAllergy('Baru')
    await ws.handleSaveClinical('Asesmen Awal Dokter')
    await ws.handleAddDiagnosis({ diagnosis_id: 10, code: 'J00', name: 'Common cold' })
    await ws.handleRemoveDiagnosis(1)
    await ws.handleSaveDiagnosis()
    await ws.handleAddProcedure({ procedure_id: 20, name: 'Nebulizer' })
    await ws.handleRemoveProcedure(2)
    await ws.handleSaveResep()
    await ws.handleSaveLabOrder({ entries: [{ name: 'Hb', item_id: 1 }] })
    await ws.handleSaveRadiologyOrder({ section: 'umum', entries: [{ name: 'Thorax', item_id: 2 }] })
    await ws.handleSaveSurgeryReport()
    await ws.handleCompleteExam()

    expect(examinationService.saveAllergies).not.toHaveBeenCalled()
    expect(examinationService.saveVitals).not.toHaveBeenCalled()
    expect(examinationService.saveClinical).not.toHaveBeenCalled()
    expect(examinationService.addDiagnosis).not.toHaveBeenCalled()
    expect(examinationService.deleteDiagnosis).not.toHaveBeenCalled()
    expect(examinationService.addProcedure).not.toHaveBeenCalled()
    expect(examinationService.deleteProcedure).not.toHaveBeenCalled()
    expect(examinationService.savePrescription).not.toHaveBeenCalled()
    expect(examinationService.saveLabOrder).not.toHaveBeenCalled()
    expect(examinationService.saveRadiologyOrder).not.toHaveBeenCalled()
    expect(examinationService.saveSurgeryReport).not.toHaveBeenCalled()
    expect(examinationService.updateStatus).not.toHaveBeenCalled()

    loadB.resolve(makeVisitRecord(77, { patient_name: 'Pasien Baru B', allergy_note: '' }))
    await pendingLoadB
    expect(ws.isLoadingPatient.value).toBe(false)
    expect(ws.isSaveLocked.value).toBe(false)
    expect(ws.patientSummary.value.visit_id).toBe(77)
  })

  it('mencegah mutasi terlambat lainnya (diagnosis, resep, selesai) menimpa kunjungan baru termasuk saat kembali ke ID yang sama', async () => {
    const addDiagA = createDeferred()
    const saveRxA = createDeferred()
    const completeA = createDeferred()

    examinationService.get
      .mockResolvedValueOnce(makeVisitRecord(55))
      .mockResolvedValueOnce(makeVisitRecord(55, { status: 'Sedang Diperiksa', diagnoses: [] }))
    examinationService.addDiagnosis.mockReturnValueOnce(addDiagA.promise)
    examinationService.savePrescription.mockReturnValueOnce(saveRxA.promise)
    examinationService.updateStatus.mockReturnValueOnce(completeA.promise)

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(55)

    const pendingDiag = ws.handleAddDiagnosis({ id: 'tmp-1', diagnosis_id: 10, code: 'A09', name: 'Diare' })
    ws.handleAddOrder({ bucket: 'pharmacy', entry: { id: 'rx-1', medicine_name: 'Amox', quantity: 1 } })
    const pendingRx = ws.handleSaveResep()
    const pendingComplete = ws.handleCompleteExam()

    // Muat ulang kunjungan dengan ID yang sama (generasi load baru = 2)
    await ws.loadPatientData(55)

    addDiagA.resolve({ data: { id: 901, code: 'A09', name: 'Diare' } })
    saveRxA.resolve({ data: { id: 777 } })
    completeA.resolve({ data: { status: 'Selesai' } })
    await Promise.all([pendingDiag, pendingRx, pendingComplete])

    expect(ws.diagnoses.value).toEqual([])
    expect(ws.orders.value.pharmacy).toEqual([])
    expect(ws.patientSummary.value.status).toBe('Sedang Diperiksa')
  })

  it('menolak klaim sukses untuk Bidan dan HAIs saat API khusus belum tersedia, lalu mengonfirmasi lewat API saat tersedia', async () => {
    examinationService.get.mockResolvedValue(makeVisitRecord(55))
    examinationService.saveVitals.mockResolvedValue({ data: {} })
    examinationService.saveClinical.mockResolvedValue({ data: {} })

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(55)
    expect(ws.canSaveBidan.value).toBe(false)
    expect(ws.canSaveHais.value).toBe(false)

    // Saat API Bidan & HAIs belum ada, tidak boleh memanggil saveClinical/saveVitals atau tampilkan toast sukses
    ws.handleUpdateClinical({ section: 'bidan', patch: { chief_complaint: 'Kontraksi ringan' } })
    await ws.handleSaveClinical('Asesmen Awal Bidan')
    expect(examinationService.saveVitals).not.toHaveBeenCalled()
    expect(examinationService.saveClinical).not.toHaveBeenCalled()
    expect(ws.bidanPersisted.value).toBe(false)
    expect(ws.bidanSaveError.value).toContain('draf sementara')
    expect(toast.toasts.value.at(-1).tone).toBe('danger')

    toast.clear()
    ws.handleUpdateClinical({ section: 'hais', patch: { logs: [{ id: 'H-1', value: 'Ada' }] } })
    await ws.handleSaveClinical('Monitor HAIs')
    expect(examinationService.saveVitals).not.toHaveBeenCalled()
    expect(examinationService.saveClinical).not.toHaveBeenCalled()
    expect(ws.haisPersisted.value).toBe(false)
    expect(ws.haisSaveError.value).toContain('draf sementara')
    expect(toast.toasts.value.at(-1).tone).toBe('danger')

    // Bila API khusus tersedia, simpan memakai payload asli dan konfirmasi server
    toast.clear()
    examinationService.saveBidanAssessment = vi.fn().mockResolvedValueOnce({
      data: { visit_id: 55, chief_complaint: 'Kontraksi ringan', persisted: true },
    })
    examinationService.saveHais = vi.fn().mockResolvedValueOnce({
      data: { visit_id: 55, logs: [{ id: 'H-1', value: 'Ada' }], persisted: true },
    })

    const wsWithApi = useExaminationWorkspace()
    await wsWithApi.loadPatientData(55)
    wsWithApi.handleUpdateClinical({ section: 'bidan', patch: { chief_complaint: 'Kontraksi ringan' } })
    await wsWithApi.handleSaveBidan()
    expect(examinationService.saveBidanAssessment).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ chief_complaint: 'Kontraksi ringan' }),
    )
    expect(wsWithApi.bidanPersisted.value).toBe(true)
    expect(toast.toasts.value.at(-1).tone).toBe('success')

    toast.clear()
    wsWithApi.handleUpdateClinical({ section: 'hais', patch: { logs: [{ id: 'H-1', value: 'Ada' }] } })
    await wsWithApi.handleSaveHais()
    expect(examinationService.saveHais).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ logs: [{ id: 'H-1', value: 'Ada' }] }),
    )
    expect(wsWithApi.haisPersisted.value).toBe(true)
    expect(toast.toasts.value.at(-1).tone).toBe('success')
  })

  it('tidak menyatakan resep tersinkron saat hanya ada racikan tanpa API racikan, serta mendukung simpan API saat tersedia', async () => {
    examinationService.get.mockResolvedValue(makeVisitRecord(55))
    examinationService.savePrescription.mockResolvedValueOnce({ data: { id: 888 } })

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(55)
    expect(ws.canSaveRacikan.value).toBe(false)

    // Hanya ada racikan -> tidak boleh tampilkan sukses tersinkron atau memanggil API non-racikan
    ws.handleAddOrder({
      bucket: 'racikan',
      entry: { id: 'RCK-1', name: 'Puyer Demam', qty: 10, ingredients: [{ name: 'Paracetamol', qty: 5 }] },
    })
    await ws.handleSaveResep()
    expect(examinationService.savePrescription).not.toHaveBeenCalled()
    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).message).not.toContain('tersinkron')
    expect(ws.racikanSaveError.value).toContain('draf sementara')

    // Tambah obat non-racikan -> non-racikan tersimpan, racikan tetap draf dengan pesan simpan sebagian (bukan sukses penuh)
    toast.clear()
    ws.handleAddOrder({
      bucket: 'pharmacy',
      entry: { id: 'RX-1', medicine_name: 'Cetirizine', quantity: 5, signa: '1 x 1' },
    })
    await ws.handleSaveResep()
    expect(examinationService.savePrescription).toHaveBeenCalledTimes(1)
    expect(ws.orders.value.pharmacy[0].persisted).toBe(true)
    expect(ws.orders.value.racikan[0].persisted).toBeFalsy()
    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).title).toBe('Simpan Sebagian')

    // Saat API racikan tersedia -> mengonfirmasi lewat saveRacikanPrescription
    toast.clear()
    examinationService.saveRacikanPrescription = vi.fn().mockResolvedValueOnce({
      data: { visit_id: 55, id: 999 },
    })
    const wsWithRacikanApi = useExaminationWorkspace()
    await wsWithRacikanApi.loadPatientData(55)
    wsWithRacikanApi.handleAddOrder({
      bucket: 'racikan',
      entry: { id: 'RCK-2', name: 'Puyer Batuk', qty: 6, ingredients: [{ name: 'Ambroxol', qty: 3 }] },
    })
    await wsWithRacikanApi.handleSaveResep()
    expect(examinationService.saveRacikanPrescription).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ items: [expect.objectContaining({ name: 'Puyer Batuk', qty: 6 })] }),
    )
    expect(wsWithRacikanApi.orders.value.racikan[0].persisted).toBe(true)
    expect(toast.toasts.value.at(-1).tone).toBe('success')
  })

  it('saveAllergies dan saveClinical yang berjalan bersamaan pada kunjungan yang sama tidak menimpa catatan alergi terbaru', async () => {
    const saveAllergy = createDeferred()
    const saveClinical = createDeferred()

    examinationService.get.mockResolvedValueOnce(
      makeVisitRecord(77, {
        patient_name: 'Pasien Sama',
        allergy_note: 'Catatan Alergi Lama',
      }),
    )
    examinationService.saveAllergies.mockReturnValueOnce(saveAllergy.promise)
    examinationService.saveVitals.mockResolvedValueOnce({ data: {} })
    examinationService.saveClinical
      .mockReturnValueOnce(saveClinical.promise)
      .mockResolvedValueOnce({ data: { visit_id: 77 } })

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(77)

    // Mulai simpan alergi dan simpan asesmen secara bersamaan pada kunjungan 77
    const pendingAllergy = ws.handleSaveAllergy('Alergi Penisilin Terbaru')
    ws.handleUpdateClinical({ section: 'soap', patch: { assessment: 'Obs Febris' } })
    const pendingClinical = ws.handleSaveClinical('Asesmen Awal Dokter')

    // Payload asesmen tidak pernah menyertakan field alergi
    expect(examinationService.saveClinical).toHaveBeenCalledWith(
      77,
      expect.objectContaining({ assessment: 'Obs Febris' }),
    )
    const clinicalPayload = examinationService.saveClinical.mock.calls[0][1]
    expect(clinicalPayload).not.toHaveProperty('allergy_note')
    expect(clinicalPayload).not.toHaveProperty('ket_riwayat_alergi_obat_makanan')
    expect(clinicalPayload).not.toHaveProperty('notes')

    // Simpan alergi selesai lebih dulu, lalu permintaan asesmen selesai belakangan
    saveAllergy.resolve({ data: { visit_id: 77, allergy_note: 'Alergi Penisilin Terbaru' } })
    await pendingAllergy
    expect(ws.allergyNote.value).toBe('Alergi Penisilin Terbaru')

    saveClinical.resolve({ data: { visit_id: 77 } })
    await pendingClinical
    expect(ws.allergyNote.value).toBe('Alergi Penisilin Terbaru')

    // Simpan diagnosis juga lewat saveClinical dan tidak boleh mengirim field alergi
    ws.diagnosisForm.value.working_diagnosis = 'Demam Berdarah'
    await ws.handleSaveDiagnosis()
    const diagnosisClinicalPayload = examinationService.saveClinical.mock.calls[1][1]
    expect(diagnosisClinicalPayload).not.toHaveProperty('allergy_note')
    expect(diagnosisClinicalPayload).not.toHaveProperty('ket_riwayat_alergi_obat_makanan')
    expect(diagnosisClinicalPayload).not.toHaveProperty('notes')
  })

  it('baris resep yang sudah dikirim bersifat baca saja, menolak mutasi/hapus, dan tidak memicu klaim tersinkron palsu', async () => {
    examinationService.get.mockResolvedValueOnce(
      makeVisitRecord(77, {
        orders: {
          pharmacy: [
            {
              id: 101,
              prescription_id: 777,
              medicine_name: 'Amoxicillin 500mg',
              quantity: 2,
              signa: '3 x 1',
            },
          ],
          lab: [],
          radiology: [],
        },
      }),
    )
    examinationService.savePrescription.mockResolvedValueOnce({ data: { id: 888 } })

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(77)

    // Ubah atau hapus baris resep yang sudah tersimpan harus diabaikan
    ws.handleUpdateOrderRow({ bucket: 'pharmacy', id: 101, patch: { qty: 3, quantity: 3 } })
    expect(ws.orders.value.pharmacy[0].qty).toBe(2)
    expect(ws.orders.value.pharmacy[0].quantity).toBe(2)

    ws.handleRemoveOrder({ bucket: 'pharmacy', id: 101 })
    expect(ws.orders.value.pharmacy).toHaveLength(1)

    // Menekan simpan saat tidak ada baris baru tidak boleh mengirim write atau menyatakan tersinkron sukses
    toast.clear()
    await ws.handleSaveResep()
    expect(examinationService.savePrescription).not.toHaveBeenCalled()
    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).message).not.toContain('tersinkron')

    // Tambah baris draf baru -> boleh diubah dan hanya baris baru yang dikirim ke server
    toast.clear()
    ws.handleAddOrder({
      bucket: 'pharmacy',
      entry: { id: 'RX-NEW', medicine_name: 'Paracetamol 500mg', qty: 5, quantity: 5, signa: '3 x 1' },
    })
    ws.handleUpdateOrderRow({ bucket: 'pharmacy', id: 'RX-NEW', patch: { qty: 6, quantity: 6 } })
    await ws.handleSaveResep()

    expect(examinationService.savePrescription).toHaveBeenCalledTimes(1)
    expect(examinationService.savePrescription).toHaveBeenCalledWith(
      77,
      expect.objectContaining({
        items: [expect.objectContaining({ medicine_name: 'Paracetamol 500mg', quantity: 6 })],
      }),
    )
    expect(ws.orders.value.pharmacy.every((row) => row.persisted === true)).toBe(true)

    // Setelah tersimpan, baris baru juga menjadi baca saja
    ws.handleUpdateOrderRow({ bucket: 'pharmacy', id: 'RX-NEW', patch: { qty: 9, quantity: 9 } })
    expect(ws.orders.value.pharmacy[1].qty).toBe(6)
  })

  it('order laboratorium dan radiologi yang sudah dikirim bersifat baca saja, menolak hapus lokal, dan tidak mengirim POST duplikat', async () => {
    examinationService.get.mockResolvedValueOnce(
      makeVisitRecord(77, {
        orders: {
          pharmacy: [],
          lab: [{ id: 201, order_id: 888, name: 'Hemoglobin' }],
          radiology: [{ id: 301, order_id: 999, name: 'Thorax PA', section: 'umum' }],
        },
      }),
    )
    examinationService.saveLabOrder.mockResolvedValueOnce({ data: { id: 889 } })
    examinationService.saveRadiologyOrder.mockResolvedValueOnce({ data: { id: 1000 } })

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(77)

    // Mencoba menghapus order lab / radiologi yang sudah tersimpan harus diabaikan
    ws.handleRemoveOrder({ bucket: 'lab', id: 201 })
    ws.handleRemoveOrder({ bucket: 'radiology', id: 301 })
    expect(ws.orders.value.lab).toHaveLength(1)
    expect(ws.orders.value.radiology).toHaveLength(1)

    // Memaksa simpan dengan item yang sudah tersimpan tidak boleh mengirim POST ulang atau klaim tersinkron palsu
    toast.clear()
    await ws.handleSaveLabOrder({ entries: [{ id: 'tmp-1', name: 'Hemoglobin', item_id: 41 }] })
    expect(examinationService.saveLabOrder).not.toHaveBeenCalled()
    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).message).not.toContain('tersinkron')

    toast.clear()
    await ws.handleSaveRadiologyOrder({
      section: 'umum',
      entries: [{ id: 'tmp-rad-1', name: 'Thorax PA', item_id: 50, section: 'umum' }],
    })
    expect(examinationService.saveRadiologyOrder).not.toHaveBeenCalled()
    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).message).not.toContain('tersinkron')

    // Menambahkan item baru tetap mengirim POST hanya untuk item baru dan mempertahankan item tersimpan sebelumnya
    toast.clear()
    await ws.handleSaveLabOrder({
      entries: [
        { id: 'tmp-1', name: 'Hemoglobin', item_id: 41 },
        { id: 'tmp-2', name: 'Ureum', item_id: 42 },
      ],
    })
    expect(examinationService.saveLabOrder).toHaveBeenCalledTimes(1)
    expect(examinationService.saveLabOrder).toHaveBeenCalledWith(
      77,
      expect.objectContaining({
        items: [expect.objectContaining({ name: 'Ureum', item_id: 42 })],
      }),
    )
    expect(ws.orders.value.lab).toHaveLength(2)
    expect(ws.orders.value.lab.every((row) => row.persisted === true)).toBe(true)

    await ws.handleSaveRadiologyOrder({
      section: 'umum',
      entries: [
        { id: 'tmp-rad-1', name: 'Thorax PA', item_id: 50, section: 'umum' },
        { id: 'tmp-rad-2', name: 'USG Abdomen', item_id: 51, section: 'umum' },
      ],
    })
    expect(examinationService.saveRadiologyOrder).toHaveBeenCalledTimes(1)
    expect(examinationService.saveRadiologyOrder).toHaveBeenCalledWith(
      77,
      expect.objectContaining({
        items: [expect.objectContaining({ name: 'USG Abdomen', item_id: 51 })],
      }),
    )
    expect(ws.orders.value.radiology).toHaveLength(2)
    expect(ws.orders.value.radiology.every((row) => row.persisted === true)).toBe(true)

    // Item baru yang baru saja disimpan juga langsung terkunci terhadap hapus lokal
    ws.handleRemoveOrder({ bucket: 'lab', id: 'tmp-2' })
    ws.handleRemoveOrder({ bucket: 'radiology', id: 'tmp-rad-2' })
    expect(ws.orders.value.lab).toHaveLength(2)
    expect(ws.orders.value.radiology).toHaveLength(2)
  })

  it('memakai idempotency_key yang sama saat percobaan ulang dan memeriksa status server bila hasil simpan terputus', async () => {
    // 1. Retry dengan kegagalan sebelum commit (GET mengembalikan kosong) -> memakai kembali kunci persis sama untuk Lab, Radiologi, dan Resep
    examinationService.get
      .mockResolvedValueOnce(makeVisitRecord(77))
      .mockResolvedValue(makeVisitRecord(77))
    examinationService.saveLabOrder
      .mockRejectedValueOnce(new Error('Network Error'))
      .mockResolvedValueOnce({ data: { id: 888 } })
      .mockResolvedValueOnce({ data: { id: 889 } })
    examinationService.saveRadiologyOrder
      .mockRejectedValueOnce({ response: { status: 504, data: { message: 'Gateway Timeout' } } })
      .mockResolvedValueOnce({ data: { id: 999 } })
    examinationService.savePrescription
      .mockRejectedValueOnce(new Error('Network Error'))
      .mockResolvedValueOnce({ data: { id: 777 } })

    const ws = useExaminationWorkspace()
    await ws.loadPatientData(77)

    // Percobaan 1 & 2 Lab untuk item sama (meski transient client id berbeda) -> kunci harus identik
    await ws.handleSaveLabOrder({ entries: [{ id: 'LAB-CLICK-1', item_id: 41, name: 'Hemoglobin' }] })
    await ws.handleSaveLabOrder({ entries: [{ id: 'LAB-CLICK-2', item_id: 41, name: 'Hemoglobin' }] })
    expect(examinationService.saveLabOrder).toHaveBeenCalledTimes(2)
    const labKey1 = examinationService.saveLabOrder.mock.calls[0][1].idempotency_key
    const labKey2 = examinationService.saveLabOrder.mock.calls[1][1].idempotency_key
    expect(labKey1).toBeTruthy()
    expect(labKey2).toBe(labKey1)

    // Order berbeda berikutnya setelah berhasil harus mendapat kunci baru
    await ws.handleSaveLabOrder({ entries: [{ id: 'LAB-CLICK-3', item_id: 42, name: 'Ureum' }] })
    const labKey3 = examinationService.saveLabOrder.mock.calls[2][1].idempotency_key
    expect(labKey3).not.toBe(labKey1)

    // Percobaan 1 & 2 Radiologi untuk item sama -> kunci harus identik
    await ws.handleSaveRadiologyOrder({
      section: 'umum',
      entries: [{ id: 'RAD-CLICK-1', item_id: 50, name: 'Thorax PA', section: 'umum' }],
    })
    await ws.handleSaveRadiologyOrder({
      section: 'umum',
      entries: [{ id: 'RAD-CLICK-2', item_id: 50, name: 'Thorax PA', section: 'umum' }],
    })
    expect(examinationService.saveRadiologyOrder).toHaveBeenCalledTimes(2)
    expect(examinationService.saveRadiologyOrder.mock.calls[1][1].idempotency_key).toBe(
      examinationService.saveRadiologyOrder.mock.calls[0][1].idempotency_key,
    )

    // Percobaan 1 & 2 Resep untuk item sama -> kunci harus identik
    ws.handleAddOrder({
      bucket: 'pharmacy',
      entry: { id: 'RX-RETRY-1', medicine_name: 'Amoxicillin', quantity: 10, signa: '3 x 1' },
    })
    await ws.handleSaveResep()
    await ws.handleSaveResep()
    expect(examinationService.savePrescription).toHaveBeenCalledTimes(2)
    expect(examinationService.savePrescription.mock.calls[1][1].idempotency_key).toBe(
      examinationService.savePrescription.mock.calls[0][1].idempotency_key,
    )

    // 2. Respons terputus SETELAH server menyimpan, + pengecekan awal juga sempat terputus: retry wajib cek server dulu dan TIDAK kirim POST ke-2
    const wsDrop = useExaminationWorkspace()
    examinationService.get
      .mockResolvedValueOnce(makeVisitRecord(88))
      .mockRejectedValueOnce(new Error('Status endpoint timeout'))
      .mockResolvedValueOnce(
        makeVisitRecord(88, {
          lab_orders: [{ id: 901, order_id: 8801, name: 'Hemoglobin' }],
        }),
      )
    examinationService.saveLabOrder.mockReset()
    examinationService.saveLabOrder.mockRejectedValueOnce(new Error('Network Error'))

    await wsDrop.loadPatientData(88)
    await wsDrop.handleSaveLabOrder({ entries: [{ id: 'LAB-A', item_id: 41, name: 'Hemoglobin' }] })
    expect(wsDrop.orders.value.lab).toHaveLength(0)

    // Pengguna klik simpan ulang (sekaligus menambah LED) -> cek server dulu, kunci Hemoglobin sebagai tersimpan, POST hanya LED!
    examinationService.saveLabOrder.mockResolvedValueOnce({ data: { id: 8802 } })
    toast.clear()
    await wsDrop.handleSaveLabOrder({
      entries: [
        { id: 'LAB-B1', item_id: 41, name: 'Hemoglobin' },
        { id: 'LAB-B2', item_id: 42, name: 'Ureum' },
      ],
    })
    expect(examinationService.saveLabOrder).toHaveBeenCalledTimes(2)
    expect(examinationService.saveLabOrder).toHaveBeenLastCalledWith(
      88,
      expect.objectContaining({
        items: [expect.objectContaining({ name: 'Ureum', item_id: 42 })],
      }),
    )
    expect(wsDrop.orders.value.lab.map((l) => l.name)).toEqual(['Hemoglobin', 'Ureum'])
    expect(wsDrop.orders.value.lab.every((l) => l.persisted === true)).toBe(true)
  })
})
