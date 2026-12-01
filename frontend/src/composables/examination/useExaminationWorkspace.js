import { computed, ref } from 'vue'
import { useToast } from '@/composables/core/useToast'
import { examinationService } from '@/services/examination/examination.service'
import {
  buildClinicalSavePayload,
  buildOrderIdempotencySignature,
  classifyExaminationApiError,
  createEmptyPatientWorkspaceState,
  extractValidExaminationRecord,
  isPersistedOrderRow,
  isUnknownSaveOutcomeError,
  matchesVisitResponse,
  normalizeBidanFromRecord,
  normalizeHaisFromRecord,
  normalizePatientWorkspaceRecord,
  partitionOrderSaveEntries,
  partitionResepSaveState,
  reconcileOrdersFromServerSnapshot,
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
  const bidanPersisted = ref(initialState.bidanPersisted)
  const haisPersisted = ref(initialState.haisPersisted)

  const isLoadingPatient = ref(false)
  const loadPatientError = ref('')
  const surgeryReportError = ref('')
  const bidanSaveError = ref('')
  const haisSaveError = ref('')
  const racikanSaveError = ref('')
  const activeVisitId = ref('')
  const loadGeneration = ref(0)

  const savingFlags = ref({
    allergy: false,
    clinical: false,
    bidan: false,
    hais: false,
    diagnosis: false,
    procedure: false,
    resep: false,
    lab: false,
    radiology: false,
    surgeryReport: false,
    complete: false,
  })

  let latestLoadSeq = 0
  let nextMutationToken = 0
  const activeMutationTokens = {}
  const pendingIdempotencyAttempts = new Map()

  const hasAllergy = computed(() => Boolean(String(allergyNote.value || '').trim()))
  const canSaveSurgeryReport = computed(() => typeof examinationService?.saveSurgeryReport === 'function')
  const canSaveBidan = computed(() => typeof examinationService?.saveBidanAssessment === 'function')
  const canSaveHais = computed(() => typeof examinationService?.saveHais === 'function')
  const canSaveRacikan = computed(() => typeof examinationService?.saveRacikanPrescription === 'function')
  const isSaveLocked = computed(
    () => isLoadingPatient.value || Boolean(loadPatientError.value) || !activeVisitId.value,
  )
  const workspaceVisitKey = computed(() =>
    activeVisitId.value ? `${activeVisitId.value}-${loadGeneration.value}` : `loading-${loadGeneration.value}`,
  )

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

  function resetSavingFlags() {
    Object.keys(activeMutationTokens).forEach((key) => {
      delete activeMutationTokens[key]
    })
    savingFlags.value = {
      allergy: false,
      clinical: false,
      bidan: false,
      hais: false,
      diagnosis: false,
      procedure: false,
      resep: false,
      lab: false,
      radiology: false,
      surgeryReport: false,
      complete: false,
    }
  }

  function applyWorkspaceState(nextState, { reset = false } = {}) {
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
    bidanPersisted.value = Boolean(nextState.bidanPersisted)
    bidanSaveError.value = ''
    haisPersisted.value = Boolean(nextState.haisPersisted)
    haisSaveError.value = ''
    racikanSaveError.value = ''

    if (reset) {
      pendingIdempotencyAttempts.clear()
    }

    const resolvedVisitId = reset ? '' : nextState.summary.visit_id || nextState.summary.id || ''
    activeVisitId.value = resolvedVisitId
  }

  function getIdempotentAttempt(scope, visitId, items) {
    const mapKey = `${scope}:${visitId}`
    const signature = buildOrderIdempotencySignature(scope, items)
    const existing = pendingIdempotencyAttempts.get(mapKey)
    if (existing && existing.signature === signature) {
      return { mapKey, attempt: existing }
    }
    const fresh = {
      key: makeIdempotencyKey(scope, visitId),
      signature,
      unknownOutcome: false,
      items: [...items],
    }
    pendingIdempotencyAttempts.set(mapKey, fresh)
    return { mapKey, attempt: fresh }
  }

  function readBucketOrders(state, bucket) {
    if (bucket === 'procedure') return state.procedures
    return state.orders[bucket]
  }

  function applyBucketOrders(bucket, nextItems) {
    if (bucket === 'procedure') {
      procedures.value = nextItems
      return
    }
    orders.value = {
      ...orders.value,
      [bucket]: nextItems,
    }
  }

  async function reconcilePendingBucketWithServer({ visitId, stillCurrent, bucket, pendingItems }) {
    try {
      const response = await examinationService.get(visitId)
      if (!stillCurrent(response)) {
        return { status: 'stale', confirmedAny: false, allPendingConfirmed: false }
      }
      const record = extractValidExaminationRecord(response)
      const serverState = normalizePatientWorkspaceRecord(record)
      const reconciliation = reconcileOrdersFromServerSnapshot({
        bucket,
        currentOrders: bucket === 'procedure' ? procedures.value : orders.value[bucket],
        serverOrders: readBucketOrders(serverState, bucket),
        pendingItems,
      })
      if (reconciliation.confirmedAny) {
        applyBucketOrders(bucket, reconciliation.nextOrders)
      }
      return {
        status: 'checked',
        confirmedAny: reconciliation.confirmedAny,
        allPendingConfirmed: reconciliation.allPendingConfirmed,
      }
    } catch {
      return { status: 'unreachable', confirmedAny: false, allPendingConfirmed: false }
    }
  }

  async function resolveUnverifiedAttemptBeforeRetry({
    scope,
    bucket,
    visitId,
    stillCurrent,
    alreadyConfirmedMessage,
  }) {
    const mapKey = `${scope}:${visitId}`
    const existingAttempt = pendingIdempotencyAttempts.get(mapKey)
    if (!existingAttempt?.unknownOutcome) {
      return { blocked: false, reconciled: false }
    }
    const check = await reconcilePendingBucketWithServer({
      visitId,
      stillCurrent,
      bucket,
      pendingItems: existingAttempt.items || [],
    })
    if (check.status === 'stale') {
      return { blocked: true, reconciled: false }
    }
    if (check.status === 'unreachable') {
      toast.error(
        'Status simpan sebelumnya di server belum dapat dipastikan karena koneksi terputus. Periksa koneksi lalu coba lagi.',
      )
      return { blocked: true, reconciled: false }
    }
    existingAttempt.unknownOutcome = false
    if (check.confirmedAny) {
      pendingIdempotencyAttempts.delete(mapKey)
      if (alreadyConfirmedMessage) {
        toast.success(alreadyConfirmedMessage)
      }
      return { blocked: false, reconciled: true }
    }
    return { blocked: false, reconciled: false }
  }

  async function runIdempotentOrderPost({
    scope,
    bucket,
    visitId,
    stillCurrent,
    pendingItems,
    fallbackError,
    alreadyConfirmedMessage,
    sendRequest,
  }) {
    const { mapKey, attempt } = getIdempotentAttempt(scope, visitId, pendingItems)
    try {
      const res = await sendRequest(attempt.key)
      if (!stillCurrent(res)) return { status: 'stale' }
      pendingIdempotencyAttempts.delete(mapKey)
      return { status: 'saved', res }
    } catch (err) {
      if (!stillCurrent()) return { status: 'stale' }
      if (!isUnknownSaveOutcomeError(err)) {
        pendingIdempotencyAttempts.delete(mapKey)
        throw err
      }
      attempt.unknownOutcome = true
      const check = await reconcilePendingBucketWithServer({
        visitId,
        stillCurrent,
        bucket,
        pendingItems,
      })
      if (check.status === 'stale') return { status: 'stale' }
      if (check.status === 'checked') {
        attempt.unknownOutcome = false
        if (check.confirmedAny) {
          pendingIdempotencyAttempts.delete(mapKey)
          toast.success(alreadyConfirmedMessage)
          return { status: 'reconciled' }
        }
        toast.error(classifyExaminationApiError(err, fallbackError))
        return { status: 'failed' }
      }
      toast.error(
        `${classifyExaminationApiError(err, fallbackError)} Status simpan belum diketahui; coba lagi akan memakai kunci yang sama dan memeriksa server terlebih dahulu.`,
      )
      return { status: 'failed' }
    }
  }

  function captureVisitOrigin() {
    if (isLoadingPatient.value) {
      toast.error('Data kunjungan sedang dimuat. Aksi simpan dikunci hingga pemuatan selesai.')
      return null
    }
    const id = activeVisitId.value
    if (!id || loadPatientError.value) {
      toast.error('Muat data kunjungan pasien yang valid terlebih dahulu sebelum menyimpan.')
      return null
    }
    return { seq: latestLoadSeq, visitId: id }
  }

  function isOriginCurrent(origin, response) {
    if (
      !origin ||
      isLoadingPatient.value ||
      Boolean(loadPatientError.value) ||
      origin.seq !== latestLoadSeq ||
      String(activeVisitId.value) !== String(origin.visitId)
    ) {
      return false
    }
    return response === undefined ? true : matchesVisitResponse(response, origin.visitId)
  }

  async function runGuardedMutation(flagKey, fallbackError, action, { onError } = {}) {
    const origin = captureVisitOrigin()
    if (!origin || savingFlags.value[flagKey]) return null
    const token = ++nextMutationToken
    activeMutationTokens[flagKey] = token
    savingFlags.value = { ...savingFlags.value, [flagKey]: true }
    const stillCurrent = (response) => isOriginCurrent(origin, response)
    try {
      return await action(origin.visitId, stillCurrent, origin)
    } catch (err) {
      if (isOriginCurrent(origin)) {
        const message = classifyExaminationApiError(err, fallbackError)
        onError?.(message, err)
        toast.error(message)
      }
      return null
    } finally {
      const ownsToken = activeMutationTokens[flagKey] === token
      if (ownsToken) {
        delete activeMutationTokens[flagKey]
        if (origin.seq === latestLoadSeq) {
          savingFlags.value = { ...savingFlags.value, [flagKey]: false }
        }
      }
    }
  }

  async function runDraftCapableMutation({
    canSave,
    persistedRef,
    errorRef,
    draftMessage,
    flagKey,
    fallbackError,
    successMessage,
    callApi,
    onConfirmed,
  }) {
    if (isLoadingPatient.value) {
      toast.error('Data kunjungan sedang dimuat. Aksi simpan dikunci hingga pemuatan selesai.')
      return null
    }
    if (!canSave) {
      if (!loadPatientError.value && activeVisitId.value) {
        persistedRef.value = false
        errorRef.value = draftMessage
        toast.error(draftMessage)
      }
      return null
    }
    return runGuardedMutation(
      flagKey,
      fallbackError,
      async (visitId, stillCurrent) => {
        errorRef.value = ''
        const res = await callApi(visitId)
        if (!stillCurrent(res)) return null
        onConfirmed(res)
        persistedRef.value = true
        toast.success(successMessage)
        return res
      },
      {
        onError: (msg) => {
          persistedRef.value = false
          errorRef.value = msg
        },
      },
    )
  }

  async function loadPatientData(rawVisitId) {
    const rawId = String(rawVisitId || '').trim()
    const seq = ++latestLoadSeq
    loadGeneration.value = seq
    applyWorkspaceState(createEmptyPatientWorkspaceState(), { reset: true })
    resetSavingFlags()

    if (!rawId) {
      isLoadingPatient.value = false
      loadPatientError.value = 'Parameter ID kunjungan tidak ditemukan di URL.'
      return
    }

    isLoadingPatient.value = true
    loadPatientError.value = ''

    try {
      const response = await examinationService.get(rawId)
      if (seq !== latestLoadSeq) return
      const record = extractValidExaminationRecord(response)
      applyWorkspaceState(normalizePatientWorkspaceRecord(record))
    } catch (err) {
      if (seq !== latestLoadSeq) return
      applyWorkspaceState(createEmptyPatientWorkspaceState(), { reset: true })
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
    if (isSaveLocked.value) return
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
    if (section === 'bidan') {
      bidanPersisted.value = false
      bidanSaveError.value = ''
    } else if (section === 'hais') {
      haisPersisted.value = false
      haisSaveError.value = ''
    }
    clinicalForm.value = {
      ...clinicalForm.value,
      [section]: { ...clinicalForm.value[section], ...patch },
    }
  }

  const handleSaveAllergy = (note) =>
    runGuardedMutation('allergy', 'Gagal menyimpan catatan alergi ke server.', async (visitId, stillCurrent) => {
      const res = await examinationService.saveAllergies(visitId, { allergy_note: note, notes: note })
      if (!stillCurrent(res)) return
      const data = res?.data ?? res ?? {}
      const updated = data?.allergy_note ?? data?.notes ?? note
      allergyNote.value = updated
      toast.success(updated ? 'Catatan alergi berhasil disimpan.' : 'Catatan alergi berhasil dikosongkan.')
    })

  const handleSaveBidan = () => {
    const bidanPayload = { ...clinicalForm.value.bidan }
    return runDraftCapableMutation({
      canSave: canSaveBidan.value,
      persistedRef: bidanPersisted,
      errorRef: bidanSaveError,
      draftMessage: 'API penyimpanan Asesmen Awal Bidan ke server belum tersedia. Catatan berstatus draf sementara.',
      flagKey: 'bidan',
      fallbackError: 'Gagal menyimpan Asesmen Awal Bidan ke server.',
      successMessage: 'Asesmen Awal Bidan berhasil disimpan ke server.',
      callApi: (visitId) => examinationService.saveBidanAssessment(visitId, bidanPayload),
      onConfirmed: (res) => {
        const normalized = normalizeBidanFromRecord({ bidan: res?.data ?? res ?? bidanPayload })
        clinicalForm.value = { ...clinicalForm.value, bidan: normalized.bidan }
      },
    })
  }

  const handleSaveHais = () => {
    const haisPayload = { ...clinicalForm.value.hais }
    return runDraftCapableMutation({
      canSave: canSaveHais.value,
      persistedRef: haisPersisted,
      errorRef: haisSaveError,
      draftMessage: 'API penyimpanan Monitor HAIs ke server belum tersedia. Catatan berstatus draf sementara.',
      flagKey: 'hais',
      fallbackError: 'Gagal menyimpan Monitor HAIs ke server.',
      successMessage: 'Data Monitor HAIs berhasil disimpan ke server.',
      callApi: (visitId) => examinationService.saveHais(visitId, haisPayload),
      onConfirmed: (res) => {
        const normalized = normalizeHaisFromRecord({ hais: res?.data ?? res ?? haisPayload })
        clinicalForm.value = { ...clinicalForm.value, hais: normalized.hais }
      },
    })
  }

  const handleSaveClinical = (sectionLabel) => {
    if (sectionLabel === 'Asesmen Awal Bidan') return handleSaveBidan()
    if (sectionLabel === 'Monitor HAIs') return handleSaveHais()
    return runGuardedMutation('clinical', `Gagal menyimpan ${sectionLabel} ke server.`, async (visitId, stillCurrent) => {
      const vitalsSnapshot = { ...clinicalForm.value.vitals }
      const clinicalSnapshot = buildClinicalSavePayload({
        clinicalForm: clinicalForm.value,
      })
      const dpjpSnapshot = clinicalForm.value.dokter.dpjp

      await Promise.all([
        examinationService.saveVitals(visitId, vitalsSnapshot),
        examinationService.saveClinical(visitId, clinicalSnapshot),
      ])
      if (!stillCurrent()) return
      if (dpjpSnapshot) {
        patientSummary.value = { ...patientSummary.value, doctor: dpjpSnapshot }
        clinicalForm.value = {
          ...clinicalForm.value,
          resume: { ...clinicalForm.value.resume, doctor: dpjpSnapshot },
        }
      }
      toast.success(`Data ${sectionLabel} berhasil disimpan ke server.`)
    })
  }

  const handleAddDiagnosis = async (entry) => {
    const diagId = entry.diagnosis_id ?? entry.id_diagnosa ?? entry.id
    if (!diagId) {
      toast.error('Identifier diagnosis ICD-10 dari master data tidak ditemukan.')
      return
    }
    await runGuardedMutation('diagnosis', 'Gagal menyimpan diagnosis ke server.', async (visitId, stillCurrent) => {
      const res = await examinationService.addDiagnosis(visitId, {
        diagnosis_id: diagId,
        type: entry.type === 'Utama' ? 'Primer' : 'Sekunder',
        case_type: entry.case_type || 'Kasus Baru',
        notes: entry.notes || entry.note || '',
      })
      if (!stillCurrent(res)) return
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

  const handleRemoveDiagnosis = (id) =>
    runGuardedMutation('diagnosis', 'Gagal menghapus diagnosis dari server.', async (visitId, stillCurrent) => {
      const res = await examinationService.deleteDiagnosis(visitId, id)
      if (!stillCurrent(res)) return
      diagnoses.value = diagnoses.value.filter((d) => d.id !== id)
      toast.success('Diagnosis berhasil dihapus.')
    })

  const handleSaveDiagnosis = () =>
    runGuardedMutation('diagnosis', 'Gagal menyimpan catatan diagnosis ke server.', async (visitId, stillCurrent) => {
      const nextAssessment = diagnosisForm.value.working_diagnosis || clinicalForm.value.soap.assessment
      const nextClinicalForm = {
        ...clinicalForm.value,
        soap: { ...clinicalForm.value.soap, assessment: nextAssessment },
      }
      clinicalForm.value = nextClinicalForm
      const clinicalSnapshot = buildClinicalSavePayload({
        clinicalForm: nextClinicalForm,
      })
      const res = await examinationService.saveClinical(visitId, clinicalSnapshot)
      if (!stillCurrent(res)) return
      toast.success('Data diagnosis dan catatan klinis berhasil disimpan.')
    })

  const handleAddProcedure = async (entry) => {
    const procId = entry.procedure_id ?? entry.id
    if (!procId) {
      toast.error('Identifier tindakan medis tidak ditemukan.')
      return
    }
    await runGuardedMutation('procedure', 'Gagal menyimpan tindakan ke server.', async (visitId, stillCurrent) => {
      const preCheck = await resolveUnverifiedAttemptBeforeRetry({
        scope: 'proc',
        bucket: 'procedure',
        visitId,
        stillCurrent,
        alreadyConfirmedMessage: `Tindakan ${entry.name || ''} sudah tercatat tersimpan di server.`,
      })
      if (preCheck.blocked || preCheck.reconciled) return

      const outcome = await runIdempotentOrderPost({
        scope: 'proc',
        bucket: 'procedure',
        visitId,
        stillCurrent,
        pendingItems: [entry],
        fallbackError: 'Gagal menyimpan tindakan ke server.',
        alreadyConfirmedMessage: `Koneksi terputus saat menyimpan, namun tindakan ${entry.name || ''} sudah tersimpan di server.`,
        sendRequest: (idempotencyKey) =>
          examinationService.addProcedure(visitId, {
            procedure_id: procId,
            qty: entry.qty || entry.quantity || 1,
            discount: entry.discount || 0,
            notes: entry.notes || '',
            idempotency_key: idempotencyKey,
          }),
      })
      if (outcome.status !== 'saved') return

      const saved = outcome.res?.data ?? outcome.res ?? {}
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

  const handleRemoveProcedure = (id) =>
    runGuardedMutation('procedure', 'Gagal menghapus tindakan dari server.', async (visitId, stillCurrent) => {
      const res = await examinationService.deleteProcedure(visitId, id)
      if (!stillCurrent(res)) return
      procedures.value = procedures.value.filter((p) => p.id !== id)
      toast.success('Tindakan berhasil dihapus.')
    })

  const handleSaveResep = () =>
    runGuardedMutation('resep', 'Gagal menyimpan order resep ke server.', async (visitId, stillCurrent) => {
      const preRx = await resolveUnverifiedAttemptBeforeRetry({
        scope: 'rx',
        bucket: 'pharmacy',
        visitId,
        stillCurrent,
        alreadyConfirmedMessage: 'Order resep non-racikan sudah tercatat tersimpan di server.',
      })
      if (preRx.blocked) return

      const preRck = canSaveRacikan.value
        ? await resolveUnverifiedAttemptBeforeRetry({
            scope: 'rck',
            bucket: 'racikan',
            visitId,
            stillCurrent,
            alreadyConfirmedMessage: 'Order resep racikan sudah tercatat tersimpan di server.',
          })
        : { blocked: false, reconciled: false }
      if (preRck.blocked) return

      const {
        currentPharmacy,
        currentRacikan,
        pendingPharmacy,
        pendingRacikan,
        hasPersistedAny,
        onlyDraftRacikan,
      } = partitionResepSaveState({
        pharmacy: orders.value.pharmacy,
        racikan: orders.value.racikan,
        canSaveRacikan: canSaveRacikan.value,
      })

      racikanSaveError.value = ''

      if (pendingPharmacy.length === 0 && pendingRacikan.length === 0) {
        if (preRx.reconciled || preRck.reconciled) return
        if (hasPersistedAny) {
          toast.error(
            'Tidak ada baris resep baru untuk dikirim. Baris resep yang sudah dikirim bersifat baca saja.',
            'Baca Saja',
          )
        } else {
          toast.error('Tambahkan minimal satu item resep sebelum menyimpan.')
        }
        return
      }

      if (onlyDraftRacikan) {
        racikanSaveError.value =
          'API penyimpanan resep racikan ke server belum tersedia. Daftar racikan masih berstatus draf sementara.'
        toast.error(racikanSaveError.value)
        return
      }

      let updatedPharmacy = currentPharmacy
      let savedAny = false
      let reconciledAny = preRx.reconciled || preRck.reconciled
      if (pendingPharmacy.length > 0) {
        const rxOutcome = await runIdempotentOrderPost({
          scope: 'rx',
          bucket: 'pharmacy',
          visitId,
          stillCurrent,
          pendingItems: pendingPharmacy,
          fallbackError: 'Gagal menyimpan order resep ke server.',
          alreadyConfirmedMessage:
            'Koneksi terputus saat menyimpan, namun order resep sudah tersimpan di server.',
          sendRequest: (idempotencyKey) =>
            examinationService.savePrescription(visitId, {
              idempotency_key: idempotencyKey,
              items: pendingPharmacy.map((i) => ({
                medicine_name: i.medicine_name || i.name || '',
                quantity: i.quantity || i.qty || 1,
                signa: i.signa || '',
                instruction: i.instruction || i.usage_rule || '',
                notes: i.notes || i.note || '',
              })),
            }),
        })
        if (rxOutcome.status === 'stale' || rxOutcome.status === 'failed') return
        if (rxOutcome.status === 'saved') {
          savedAny = true
          const data = rxOutcome.res?.data ?? rxOutcome.res ?? {}
          const rxId = data?.id || Date.now()
          updatedPharmacy = currentPharmacy.map((i) =>
            i.persisted || i.prescription_id ? i : { ...i, persisted: true, prescription_id: rxId },
          )
          orders.value = {
            ...orders.value,
            pharmacy: updatedPharmacy,
          }
        } else if (rxOutcome.status === 'reconciled') {
          reconciledAny = true
          updatedPharmacy = orders.value.pharmacy
        }
      }

      if (pendingRacikan.length > 0 && canSaveRacikan.value) {
        const rckOutcome = await runIdempotentOrderPost({
          scope: 'rck',
          bucket: 'racikan',
          visitId,
          stillCurrent,
          pendingItems: pendingRacikan,
          fallbackError: 'Gagal menyimpan order resep racikan ke server.',
          alreadyConfirmedMessage:
            'Koneksi terputus saat menyimpan, namun order resep racikan sudah tersimpan di server.',
          sendRequest: (idempotencyKey) =>
            examinationService.saveRacikanPrescription(visitId, {
              idempotency_key: idempotencyKey,
              items: pendingRacikan.map((r) => ({ ...r })),
            }),
        })
        if (rckOutcome.status === 'stale' || rckOutcome.status === 'failed') return
        if (rckOutcome.status === 'saved') {
          savedAny = true
          const rckData = rckOutcome.res?.data ?? rckOutcome.res ?? {}
          const rckId = rckData?.id || Date.now()
          orders.value = {
            ...orders.value,
            pharmacy: updatedPharmacy,
            racikan: currentRacikan.map((r) =>
              r.persisted || r.racikan_id ? r : { ...r, persisted: true, racikan_id: rckId },
            ),
          }
        } else if (rckOutcome.status === 'reconciled') {
          reconciledAny = true
        }
      } else if (pendingRacikan.length > 0) {
        racikanSaveError.value =
          'API penyimpanan resep racikan ke server belum tersedia. Item non-racikan tersimpan, sedangkan daftar racikan masih berstatus draf sementara.'
        toast.error(racikanSaveError.value, 'Simpan Sebagian')
        return
      }

      if (savedAny || !reconciledAny) {
        toast.success('Order resep berhasil dikirim ke instalasi farmasi.')
      }
    })

  const handleSaveLabOrder = ({ entries }) =>
    runGuardedMutation('lab', 'Gagal menyimpan order laboratorium ke server.', async (visitId, stillCurrent) => {
      const preCheck = await resolveUnverifiedAttemptBeforeRetry({
        scope: 'lab',
        bucket: 'lab',
        visitId,
        stillCurrent,
        alreadyConfirmedMessage: 'Order laboratorium sudah tercatat tersimpan di server.',
      })
      if (preCheck.blocked) return

      const { existingPersisted, newEntries } = partitionOrderSaveEntries(orders.value.lab, entries, 'lab')
      if (newEntries.length === 0) {
        if (preCheck.reconciled) return
        if (existingPersisted.length > 0) {
          toast.error(
            'Tidak ada pemeriksaan laboratorium baru untuk dikirim. Order yang sudah dikirim bersifat baca saja.',
            'Baca Saja',
          )
        } else {
          toast.error('Pilih minimal 1 pemeriksaan laboratorium sebelum menyimpan.')
        }
        return
      }

      const outcome = await runIdempotentOrderPost({
        scope: 'lab',
        bucket: 'lab',
        visitId,
        stillCurrent,
        pendingItems: newEntries,
        fallbackError: 'Gagal menyimpan order laboratorium ke server.',
        alreadyConfirmedMessage:
          'Koneksi terputus saat menyimpan, namun order laboratorium sudah tersimpan di server.',
        sendRequest: (idempotencyKey) =>
          examinationService.saveLabOrder(visitId, {
            idempotency_key: idempotencyKey,
            items: newEntries.map((i) => ({
              name: i.name || i.item || '',
              item_id: i.item_id || (Number.isInteger(Number(i.id)) ? Number(i.id) : 0),
              notes: i.notes || '',
            })),
          }),
      })
      if (outcome.status !== 'saved') return

      const data = outcome.res?.data ?? outcome.res ?? {}
      const labOrderId = data?.id || Date.now()
      const savedNewEntries = newEntries.map((e) => ({
        ...e,
        persisted: true,
        order_id: e.order_id || labOrderId,
      }))
      orders.value = {
        ...orders.value,
        lab: [...existingPersisted, ...savedNewEntries],
      }
      toast.success(`${savedNewEntries.length} pemeriksaan laboratorium berhasil disimpan.`)
    })

  const handleSaveRadiologyOrder = ({ section, entries }) =>
    runGuardedMutation('radiology', 'Gagal menyimpan order radiologi ke server.', async (visitId, stillCurrent) => {
      const scope = `rad-${section}`
      const preCheck = await resolveUnverifiedAttemptBeforeRetry({
        scope,
        bucket: 'radiology',
        visitId,
        stillCurrent,
        alreadyConfirmedMessage: 'Order radiologi sudah tercatat tersimpan di server.',
      })
      if (preCheck.blocked) return

      const currentRadiology = orders.value.radiology || []
      const { existingPersisted, newEntries } = partitionOrderSaveEntries(currentRadiology, entries, 'radiology')
      const otherSectionDrafts = currentRadiology.filter(
        (item) => (item.section || 'umum') !== section && !isPersistedOrderRow(item, 'radiology'),
      )
      if (newEntries.length === 0) {
        if (preCheck.reconciled) return
        if (existingPersisted.length > 0) {
          toast.error(
            'Tidak ada pemeriksaan radiologi baru untuk dikirim. Order yang sudah dikirim bersifat baca saja.',
            'Baca Saja',
          )
        } else {
          toast.error('Pilih minimal 1 pemeriksaan radiologi sebelum menyimpan.')
        }
        return
      }

      const outcome = await runIdempotentOrderPost({
        scope,
        bucket: 'radiology',
        visitId,
        stillCurrent,
        pendingItems: newEntries,
        fallbackError: 'Gagal menyimpan order radiologi ke server.',
        alreadyConfirmedMessage:
          'Koneksi terputus saat menyimpan, namun order radiologi sudah tersimpan di server.',
        sendRequest: (idempotencyKey) =>
          examinationService.saveRadiologyOrder(visitId, {
            idempotency_key: idempotencyKey,
            items: newEntries.map((i) => ({
              name: i.name || i.item || '',
              item_id: i.item_id || (Number.isInteger(Number(i.id)) ? Number(i.id) : 0),
              notes: i.notes || i.note || '',
            })),
          }),
      })
      if (outcome.status !== 'saved') return

      const data = outcome.res?.data ?? outcome.res ?? {}
      const radOrderId = data?.id || Date.now()
      const savedNewEntries = newEntries.map((e) => ({
        ...e,
        persisted: true,
        order_id: e.order_id || radOrderId,
      }))
      orders.value = {
        ...orders.value,
        radiology: [...existingPersisted, ...otherSectionDrafts, ...savedNewEntries],
      }
      toast.success(`${savedNewEntries.length} pemeriksaan radiologi berhasil disimpan.`)
    })

  function handleSaveSurgeryReport() {
    const payload = buildSurgeryReportPayload(surgeries.value.report)
    return runDraftCapableMutation({
      canSave: canSaveSurgeryReport.value,
      persistedRef: surgeryReportPersisted,
      errorRef: surgeryReportError,
      draftMessage:
        'API penyimpanan Laporan Operasi ke server belum tersedia. Catatan berstatus draf sementara.',
      flagKey: 'surgeryReport',
      fallbackError: 'Gagal menyimpan laporan operasi ke database.',
      successMessage: 'Laporan Operasi berhasil disimpan ke server.',
      callApi: (visitId) => examinationService.saveSurgeryReport(visitId, payload),
      onConfirmed: (res) => {
        const confirmed = normalizeSurgeryReportFromRecord({ surgery_report: res?.data ?? res ?? payload })
        surgeries.value = { ...surgeries.value, report: confirmed.report }
        surgeryReportSavedFindings.value = confirmed.report.findings
      },
    })
  }

  const handleCompleteExam = () =>
    runGuardedMutation('complete', 'Gagal memperbarui status selesai di server.', async (visitId, stillCurrent) => {
      const patientName = patientSummary.value.patient_name
      const res = await examinationService.updateStatus(visitId, 'Selesai')
      if (!stillCurrent(res)) return
      patientSummary.value = { ...patientSummary.value, status: 'Selesai' }
      toast.success(`Pemeriksaan ${patientName} selesai.`)
    })

  function handleAddOrder({ bucket, entry }) {
    if (isSaveLocked.value) return
    if (bucket === 'racikan') racikanSaveError.value = ''
    if (bucket === 'surgery_requests') {
      surgeries.value = { ...surgeries.value, requests: [...surgeries.value.requests, entry] }
    } else {
      orders.value = { ...orders.value, [bucket]: [...(orders.value[bucket] || []), entry] }
    }
  }

  const READ_ONLY_ORDER_BUCKETS = new Set(['pharmacy', 'racikan', 'lab', 'radiology'])

  function canMutateOrderRow(bucket, id) {
    const targetRow = (orders.value[bucket] || []).find((row) => row.id === id)
    if (!targetRow) return false
    return !(READ_ONLY_ORDER_BUCKETS.has(bucket) && isPersistedOrderRow(targetRow, bucket))
  }

  function handleUpdateOrderRow({ bucket, id, patch }) {
    if (isSaveLocked.value || !canMutateOrderRow(bucket, id)) return
    orders.value = {
      ...orders.value,
      [bucket]: (orders.value[bucket] || []).map((row) => (row.id === id ? { ...row, ...patch } : row)),
    }
  }

  function handleRemoveOrder({ bucket, id }) {
    if (isSaveLocked.value) return
    if (bucket === 'racikan') racikanSaveError.value = ''
    if (bucket === 'surgery_requests') {
      surgeries.value = { ...surgeries.value, requests: surgeries.value.requests.filter((i) => i.id !== id) }
      return
    }
    if (!canMutateOrderRow(bucket, id)) return
    orders.value = { ...orders.value, [bucket]: (orders.value[bucket] || []).filter((i) => i.id !== id) }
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
    bidanPersisted,
    haisPersisted,
    isLoadingPatient,
    loadPatientError,
    surgeryReportError,
    bidanSaveError,
    haisSaveError,
    racikanSaveError,
    savingFlags,
    hasAllergy,
    canSaveSurgeryReport,
    canSaveBidan,
    canSaveHais,
    canSaveRacikan,
    isSaveLocked,
    workspaceVisitKey,
    prescriptionHistory,
    labHistory,
    radiologyHistory,
    loadPatientData,
    handleUpdateClinical,
    handleSaveAllergy,
    handleSaveClinical,
    handleSaveBidan,
    handleSaveHais,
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
