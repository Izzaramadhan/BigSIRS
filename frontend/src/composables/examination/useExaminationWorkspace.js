import { computed, ref } from 'vue'
import { useToast } from '@/composables/core/useToast'
import { examinationService } from '@/services/examination/examination.service'
import {
  buildClinicalSavePayload,
  classifyExaminationApiError,
  createEmptyPatientWorkspaceState,
  extractValidExaminationRecord,
  normalizePatientWorkspaceRecord,
} from './examination.helpers'
import {
  buildSurgeryReportPayload,
  normalizeSurgeryReportFromRecord,
} from '@/views/examination/components/patient/surgeryReport.helpers'

function makeIdempotencyKey(prefix, visitId) {
  return `${prefix}-${visitId}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
}

/**
 * Mengelola seluruh state workspace Pemeriksaan Pasien (`/pemeriksaan/:id`) serta mutasi ke backend API.
 */
export function useExaminationWorkspace() {
  const toast = useToast()

  const initialState = createEmptyPatientWorkspaceState()
  const patientSummary = ref(initialState.summary)
  const allergyNote = ref(initialState.allergyNote)
  const diagnoses = ref(initialState.diagnoses)
  const icd9List = ref(initialState.icd9List)
  const diagnosisForm = ref(initialState.diagnosisForm)
  const procedures = ref(initialState.procedures)
  const orders = ref(initialState.orders)
  const surgeries = ref(initialState.surgeries)
  const clinicalForm = ref(initialState.clinicalForm)
  const surgeryReportPersisted = ref(initialState.surgeryReportPersisted)
  const surgeryReportSavedFindings = ref(initialState.surgeryReportSavedFindings)

  const isLoadingPatient = ref(false)
  const loadPatientError = ref('')
  const surgeryReportError = ref('')

  const savingFlags = ref({
    allergy: false,
    clinical: false,
    diagnosis: false,
    procedure: false,
    resep: false,
    lab: false,
    radiology: false,
    surgeryReport: false,
    complete: false,
  })

  let latestLoadSeq = 0

  const hasAllergy = computed(() => Boolean(String(allergyNote.value || '').trim()))
  const canSaveSurgeryReport = computed(() => typeof examinationService?.saveSurgeryReport === 'function')

  const prescriptionHistory = computed(() =>
    (patientSummary.value.visit_history || [])
      .filter((v) => Array.isArray(v.prescriptions) && v.prescriptions.length > 0)
      .map((v) => ({
        id: v.id,
        date: v.visit_datetime || v.date || '—',
        unit: v.polyclinic || 'Poli Umum',
        doctor: v.doctor || '—',
        items: v.prescriptions.map((item) =>
          typeof item === 'object' ? item : { name: String(item), qty: 1, unit: 'Tablet', signa: '3 x 1' },
        ),
      })),
  )

  const labHistory = computed(() =>
    (patientSummary.value.visit_history || [])
      .filter((v) => Array.isArray(v.lab_orders) && v.lab_orders.length > 0)
      .map((v) => ({
        id: v.id,
        date: v.visit_datetime || v.date || '—',
        unit: v.polyclinic || 'Poli Umum',
        items: v.lab_orders.map((item) => (typeof item === 'object' ? item.name || item.item : String(item))),
      })),
  )

  const radiologyHistory = computed(() =>
    (patientSummary.value.visit_history || [])
      .filter((v) => Array.isArray(v.radiology_orders) && v.radiology_orders.length > 0)
      .map((v) => ({
        id: v.id,
        date: v.visit_datetime || v.date || '—',
        unit: v.polyclinic || 'Poli Umum',
        items: v.radiology_orders.map((item) => (typeof item === 'object' ? item.name || item.item : String(item))),
      })),
  )

  function applyWorkspaceState(nextState) {
    patientSummary.value = nextState.summary
    allergyNote.value = nextState.allergyNote
    diagnoses.value = nextState.diagnoses
    icd9List.value = nextState.icd9List
    diagnosisForm.value = nextState.diagnosisForm
    procedures.value = nextState.procedures
    orders.value = nextState.orders
    surgeries.value = nextState.surgeries
    clinicalForm.value = nextState.clinicalForm
    surgeryReportPersisted.value = nextState.surgeryReportPersisted
    surgeryReportSavedFindings.value = nextState.surgeryReportSavedFindings
    surgeryReportError.value = ''
  }

  function getActiveVisitId() {
    const id = patientSummary.value.visit_id || patientSummary.value.id
    if (!id || loadPatientError.value) {
      toast.error('Muat data kunjungan pasien yang valid terlebih dahulu sebelum menyimpan.')
      return null
    }
    return id
  }

  async function runGuardedMutation(flagKey, fallbackError, action) {
    const visitId = getActiveVisitId()
    if (!visitId || savingFlags.value[flagKey]) return null
    savingFlags.value = { ...savingFlags.value, [flagKey]: true }
    try {
      return await action(visitId)
    } catch (err) {
      toast.error(classifyExaminationApiError(err, fallbackError))
      return null
    } finally {
      savingFlags.value = { ...savingFlags.value, [flagKey]: false }
    }
  }

  async function loadPatientData(rawVisitId) {
    const rawId = String(rawVisitId || '').trim()
    if (!rawId) {
      applyWorkspaceState(createEmptyPatientWorkspaceState())
      loadPatientError.value = 'Parameter ID kunjungan tidak ditemukan di URL.'
      return
    }

    const seq = ++latestLoadSeq
    isLoadingPatient.value = true
    loadPatientError.value = ''

    try {
      const response = await examinationService.get(rawId)
      if (seq !== latestLoadSeq) return
      const record = extractValidExaminationRecord(response)
      applyWorkspaceState(normalizePatientWorkspaceRecord(record))
    } catch (err) {
      if (seq !== latestLoadSeq) return
      applyWorkspaceState(createEmptyPatientWorkspaceState())
      loadPatientError.value = classifyExaminationApiError(
        err,
        'Data kunjungan pasien tidak ditemukan di database.',
      )
      toast.error(loadPatientError.value)
    } finally {
      if (seq === latestLoadSeq) isLoadingPatient.value = false
    }
  }

  function handleUpdateClinical({ section, patch }) {
    if (section === 'summary') {
      patientSummary.value = { ...patientSummary.value, ...patch }
      if (patch.blood_type !== undefined) {
        clinicalForm.value = {
          ...clinicalForm.value,
          resume: { ...clinicalForm.value.resume, blood_type: patch.blood_type },
        }
      }
      return
    }
    clinicalForm.value = {
      ...clinicalForm.value,
      [section]: { ...clinicalForm.value[section], ...patch },
    }
  }

  const handleSaveAllergy = (note) =>
    runGuardedMutation('allergy', 'Gagal menyimpan catatan alergi ke server.', async (visitId) => {
      const res = await examinationService.saveAllergies(visitId, { allergy_note: note, notes: note })
      const data = res?.data ?? res ?? {}
      const updated = data?.allergy_note ?? data?.notes ?? note
      allergyNote.value = updated
      toast.success(updated ? 'Catatan alergi berhasil disimpan.' : 'Catatan alergi berhasil dikosongkan.')
    })

  const handleSaveClinical = (sectionLabel) =>
    runGuardedMutation('clinical', `Gagal menyimpan ${sectionLabel} ke server.`, async (visitId) => {
      await Promise.all([
        examinationService.saveVitals(visitId, clinicalForm.value.vitals),
        examinationService.saveClinical(
          visitId,
          buildClinicalSavePayload({ clinicalForm: clinicalForm.value, allergyNote: allergyNote.value }),
        ),
      ])
      if (clinicalForm.value.dokter.dpjp) {
        patientSummary.value = { ...patientSummary.value, doctor: clinicalForm.value.dokter.dpjp }
        clinicalForm.value = {
          ...clinicalForm.value,
          resume: { ...clinicalForm.value.resume, doctor: clinicalForm.value.dokter.dpjp },
        }
      }
      toast.success(`Data ${sectionLabel} berhasil disimpan ke server.`)
    })

  const handleAddDiagnosis = async (entry) => {
    const diagId = entry.diagnosis_id ?? entry.id_diagnosa ?? entry.id
    if (!diagId) {
      toast.error('Identifier diagnosis ICD-10 dari master data tidak ditemukan.')
      return
    }
    await runGuardedMutation('diagnosis', 'Gagal menyimpan diagnosis ke server.', async (visitId) => {
      const res = await examinationService.addDiagnosis(visitId, {
        diagnosis_id: diagId,
        type: entry.type === 'Utama' ? 'Primer' : 'Sekunder',
        case_type: entry.case_type || 'Kasus Baru',
        notes: entry.notes || entry.note || '',
      })
      const saved = res?.data ?? res ?? {}
      const nextEntry = {
        ...entry,
        id: saved.id ?? entry.id,
        code: saved.code || entry.code,
        name: saved.name || entry.name,
        type: saved.type === 'Primer' ? 'Utama' : saved.type || entry.type,
        case_type: saved.case_type || entry.case_type,
        note: saved.notes ?? entry.note ?? '',
        notes: saved.notes ?? entry.notes ?? '',
      }
      diagnoses.value = [...diagnoses.value, nextEntry]
      toast.success(`Diagnosis ${nextEntry.code} berhasil ditambahkan.`)
    })
  }

  async function handleRemoveDiagnosis(id) {
    const visitId = getActiveVisitId()
    if (!visitId) return
    try {
      await examinationService.deleteDiagnosis(visitId, id)
      diagnoses.value = diagnoses.value.filter((d) => d.id !== id)
      toast.success('Diagnosis berhasil dihapus.')
    } catch (err) {
      toast.error(classifyExaminationApiError(err, 'Gagal menghapus diagnosis dari server.'))
    }
  }

  const handleSaveDiagnosis = () =>
    runGuardedMutation('diagnosis', 'Gagal menyimpan catatan diagnosis ke server.', async (visitId) => {
      const nextAssessment = diagnosisForm.value.working_diagnosis || clinicalForm.value.soap.assessment
      clinicalForm.value = {
        ...clinicalForm.value,
        soap: { ...clinicalForm.value.soap, assessment: nextAssessment },
      }
      await examinationService.saveClinical(
        visitId,
        buildClinicalSavePayload({ clinicalForm: clinicalForm.value, allergyNote: allergyNote.value }),
      )
      toast.success('Data diagnosis dan catatan klinis berhasil disimpan.')
    })

  const handleAddProcedure = async (entry) => {
    const procId = entry.procedure_id ?? entry.id
    if (!procId) {
      toast.error('Identifier tindakan medis tidak ditemukan.')
      return
    }
    await runGuardedMutation('procedure', 'Gagal menyimpan tindakan ke server.', async (visitId) => {
      const res = await examinationService.addProcedure(visitId, {
        procedure_id: procId,
        qty: entry.qty || entry.quantity || 1,
        discount: entry.discount || 0,
        notes: entry.notes || '',
        idempotency_key: makeIdempotencyKey('proc', visitId),
      })
      const saved = res?.data ?? res ?? {}
      const tariff = Number(saved.price ?? entry.tariff ?? 0)
      const qty = Number(saved.qty ?? entry.quantity ?? 1)
      const nextProc = {
        ...entry,
        id: saved.id ?? entry.id,
        procedure_id: saved.procedure_id ?? procId,
        code: saved.code || entry.code,
        name: saved.name || entry.name,
        quantity: qty,
        tariff,
        subtotal: saved.subtotal ?? tariff * qty,
      }
      procedures.value = [...procedures.value, nextProc]
      toast.success(`Tindakan ${nextProc.name} berhasil disimpan.`)
    })
  }

  async function handleRemoveProcedure(id) {
    const visitId = getActiveVisitId()
    if (!visitId) return
    try {
      await examinationService.deleteProcedure(visitId, id)
      procedures.value = procedures.value.filter((p) => p.id !== id)
      toast.success('Tindakan berhasil dihapus.')
    } catch (err) {
      toast.error(classifyExaminationApiError(err, 'Gagal menghapus tindakan dari server.'))
    }
  }

  const handleSaveResep = () =>
    runGuardedMutation('resep', 'Gagal menyimpan order resep ke server.', async (visitId) => {
      const currentPharmacy = orders.value.pharmacy || []
      const pendingItems = currentPharmacy.filter((i) => !i.persisted && !i.prescription_id)
      if (pendingItems.length === 0) {
        toast.success('Daftar resep saat ini sudah tersinkron dengan server.')
        return
      }
      const res = await examinationService.savePrescription(visitId, {
        idempotency_key: makeIdempotencyKey('rx', visitId),
        items: pendingItems.map((i) => ({
          medicine_name: i.medicine_name || i.name || '',
          quantity: i.quantity || i.qty || 1,
          signa: i.signa || '',
          instruction: i.instruction || i.usage_rule || '',
          notes: i.notes || i.note || '',
        })),
      })
      const data = res?.data ?? res ?? {}
      const rxId = data?.id || Date.now()
      orders.value = {
        ...orders.value,
        pharmacy: currentPharmacy.map((i) =>
          i.persisted || i.prescription_id ? i : { ...i, persisted: true, prescription_id: rxId },
        ),
      }
      toast.success('Order resep berhasil dikirim ke instalasi farmasi.')
    })

  const handleSaveLabOrder = ({ entries }) =>
    runGuardedMutation('lab', 'Gagal menyimpan order laboratorium ke server.', async (visitId) => {
      const existingNames = new Set(
        (orders.value.lab || [])
          .filter((l) => l.persisted || l.order_id)
          .map((l) => String(l.name || l.item || '').trim().toLowerCase()),
      )
      const newEntries = (entries || []).filter(
        (i) => !existingNames.has(String(i.name || i.item || '').trim().toLowerCase()),
      )
      if (newEntries.length === 0) {
        toast.success('Order laboratorium saat ini sudah tersinkron di server.')
        return
      }
      const res = await examinationService.saveLabOrder(visitId, {
        idempotency_key: makeIdempotencyKey('lab', visitId),
        items: newEntries.map((i) => ({
          name: i.name || i.item || '',
          item_id: i.item_id || (Number.isInteger(Number(i.id)) ? Number(i.id) : 0),
          notes: i.notes || '',
        })),
      })
      const data = res?.data ?? res ?? {}
      const labOrderId = data?.id || Date.now()
      orders.value = {
        ...orders.value,
        lab: entries.map((e) => ({ ...e, persisted: true, order_id: e.order_id || labOrderId })),
      }
      toast.success(`${entries.length} pemeriksaan laboratorium berhasil disimpan.`)
    })

  const handleSaveRadiologyOrder = ({ section, entries }) =>
    runGuardedMutation('radiology', 'Gagal menyimpan order radiologi ke server.', async (visitId) => {
      const otherSectionEntries = (orders.value.radiology || []).filter((item) => (item.section || 'umum') !== section)
      const existingNames = new Set(
        (orders.value.radiology || [])
          .filter((r) => (r.section || 'umum') === section && (r.persisted || r.order_id))
          .map((r) => String(r.name || r.item || '').trim().toLowerCase()),
      )
      const newEntries = (entries || []).filter(
        (i) => !existingNames.has(String(i.name || i.item || '').trim().toLowerCase()),
      )
      if (newEntries.length === 0) {
        toast.success('Order radiologi saat ini sudah tersinkron di server.')
        return
      }
      const res = await examinationService.saveRadiologyOrder(visitId, {
        idempotency_key: makeIdempotencyKey(`rad-${section}`, visitId),
        items: newEntries.map((i) => ({
          name: i.name || i.item || '',
          item_id: i.item_id || (Number.isInteger(Number(i.id)) ? Number(i.id) : 0),
          notes: i.notes || i.note || '',
        })),
      })
      const data = res?.data ?? res ?? {}
      const radOrderId = data?.id || Date.now()
      orders.value = {
        ...orders.value,
        radiology: [
          ...otherSectionEntries,
          ...entries.map((e) => ({ ...e, persisted: true, order_id: e.order_id || radOrderId })),
        ],
      }
      toast.success(`${entries.length} pemeriksaan radiologi berhasil disimpan.`)
    })

  async function handleSaveSurgeryReport() {
    if (!canSaveSurgeryReport.value) {
      surgeryReportPersisted.value = false
      surgeryReportError.value =
        'API penyimpanan Laporan Operasi ke server belum tersedia. Catatan berstatus draf sementara.'
      toast.error(surgeryReportError.value)
      return
    }
    const visitId = getActiveVisitId()
    if (!visitId || savingFlags.value.surgeryReport) return
    const payload = buildSurgeryReportPayload(surgeries.value.report)
    savingFlags.value = { ...savingFlags.value, surgeryReport: true }
    surgeryReportError.value = ''
    try {
      const res = await examinationService.saveSurgeryReport(visitId, payload)
      const confirmed = normalizeSurgeryReportFromRecord({ surgery_report: res?.data ?? res ?? payload })
      surgeries.value = { ...surgeries.value, report: confirmed.report }
      surgeryReportPersisted.value = true
      surgeryReportSavedFindings.value = confirmed.report.findings
      toast.success('Laporan Operasi berhasil disimpan ke server.')
    } catch (err) {
      surgeryReportPersisted.value = false
      surgeryReportError.value = classifyExaminationApiError(err, 'Gagal menyimpan laporan operasi ke database.')
      toast.error(surgeryReportError.value)
    } finally {
      savingFlags.value = { ...savingFlags.value, surgeryReport: false }
    }
  }

  const handleCompleteExam = () =>
    runGuardedMutation('complete', 'Gagal memperbarui status selesai di server.', async (visitId) => {
      await examinationService.updateStatus(visitId, 'Selesai')
      patientSummary.value = { ...patientSummary.value, status: 'Selesai' }
      toast.success(`Pemeriksaan ${patientSummary.value.patient_name} selesai.`)
    })

  function handleAddOrder({ bucket, entry }) {
    if (bucket === 'surgery_requests') {
      surgeries.value = { ...surgeries.value, requests: [...surgeries.value.requests, entry] }
    } else {
      orders.value = { ...orders.value, [bucket]: [...(orders.value[bucket] || []), entry] }
    }
  }

  function handleUpdateOrderRow({ bucket, id, patch }) {
    orders.value = {
      ...orders.value,
      [bucket]: (orders.value[bucket] || []).map((row) => (row.id === id ? { ...row, ...patch } : row)),
    }
  }

  function handleRemoveOrder({ bucket, id }) {
    if (bucket === 'surgery_requests') {
      surgeries.value = { ...surgeries.value, requests: surgeries.value.requests.filter((i) => i.id !== id) }
    } else {
      orders.value = { ...orders.value, [bucket]: (orders.value[bucket] || []).filter((i) => i.id !== id) }
    }
  }

  return {
    patientSummary,
    allergyNote,
    diagnoses,
    icd9List,
    diagnosisForm,
    procedures,
    orders,
    surgeries,
    clinicalForm,
    surgeryReportPersisted,
    surgeryReportSavedFindings,
    isLoadingPatient,
    loadPatientError,
    surgeryReportError,
    savingFlags,
    hasAllergy,
    canSaveSurgeryReport,
    prescriptionHistory,
    labHistory,
    radiologyHistory,
    loadPatientData,
    handleUpdateClinical,
    handleSaveAllergy,
    handleSaveClinical,
    handleAddDiagnosis,
    handleRemoveDiagnosis,
    handleSaveDiagnosis,
    handleAddProcedure,
    handleRemoveProcedure,
    handleSaveResep,
    handleSaveLabOrder,
    handleSaveRadiologyOrder,
    handleSaveSurgeryReport,
    handleCompleteExam,
    handleAddOrder,
    handleUpdateOrderRow,
    handleRemoveOrder,
  }
}
