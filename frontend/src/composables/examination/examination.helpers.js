import { INDO_MONTHS_LONG, INDO_MONTHS_SHORT } from '@/utils/dateFormatters'
import { normalizeApiError } from '@/utils/http-error'
import { extractLookupArray } from '@/composables/logistics/logisticsCrud.helpers'
import {
  formatAdmissionDateShort,
  formatBirthDateDMY,
  formatGuarantorLabel,
  getGuarantorBadgeTone,
} from '@/composables/registration/patient.helpers'
import {
  createEmptySurgeryReport,
  normalizeSurgeryReportFromRecord,
} from '@/views/examination/components/patient/surgeryReport.helpers'

export {
  formatAdmissionDateShort,
  formatBirthDateDMY,
  formatGuarantorLabel,
  getGuarantorBadgeTone,
}

export const EXAMINATION_PER_PAGE_OPTIONS = [10, 25, 50, 100]

export const DEFAULT_WAREHOUSE_OPTIONS = ['Gudang Utama', 'Depo Farmasi Rawat Jalan', 'Depo IGD']
export const DEFAULT_SIGNA_OPTIONS = ['3 x 1', '2 x 1', '1 x 1', '3 x 1/2', 'Prn']
export const DEFAULT_USAGE_RULE_OPTIONS = [
  'Sesudah makan',
  'Sebelum makan',
  'Saat makan',
  'Pagi hari',
  'Malam sebelum tidur',
  'Pemakaian luar',
]

export const RESUME_DISPOSITION_OPTIONS = [
  { value: 'Pulang / Kontrol Poliklinik', label: 'Pulang / Kontrol Poliklinik' },
  { value: 'Rujuk Balik ke FKTP', label: 'Rujuk Balik ke FKTP / Puskesmas' },
  { value: 'Rawat Inap (Admisi Ranap)', label: 'Anjuran Rawat Inap' },
  { value: 'Rujuk RS Rujukan Lanjutan', label: 'Rujuk RS Rujukan Lanjutan' },
  { value: 'Pulang Atas Permintaan Sendiri', label: 'Pulang Atas Permintaan Sendiri' },
]

export function formatCurrencyIDR(val) {
  if (val === null || val === undefined || val === '') return '—'
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
  }).format(Number(val) || 0)
}

export function verifiedPriceOrNull(val) {
  if (val === null || val === undefined || val === '') return null
  const num = Number(val)
  return Number.isFinite(num) && num >= 0 ? num : null
}

export function formatTimeWithSeconds(timeStr) {
  if (!timeStr) return '00:00:00'
  const clean = String(timeStr).replace(/\s*WIB/i, '').trim()
  if (/^\d{2}:\d{2}$/.test(clean)) return `${clean}:00`
  return clean || '00:00:00'
}

export function formatTTL(place, date) {
  const p = place && String(place).trim() !== '' && place !== '-' ? String(place).trim() : ''
  const d = date && date !== '-' ? formatBirthDateDMY(date) : ''
  if (p && d && d !== '-' && d !== '—') return `${p}, ${d}`
  if (p) return p
  if (d && d !== '-' && d !== '—') return d
  return '—'
}

export function formatLongIndoDate(isoDate) {
  if (!isoDate) return '—'
  const parts = String(isoDate).split('-')
  if (parts.length !== 3 || parts[0].length !== 4) return String(isoDate)
  const day = Number(parts[2])
  const monthIdx = Number(parts[1]) - 1
  return `${day} ${INDO_MONTHS_LONG[monthIdx] || parts[1]} ${parts[0]}`
}

export function formatShortIndoDate(isoDate) {
  if (!isoDate) return '—'
  const parts = String(isoDate).split('-')
  if (parts.length !== 3 || parts[0].length !== 4) return String(isoDate)
  const day = String(Number(parts[2])).padStart(2, '0')
  const monthIdx = Number(parts[1]) - 1
  return `${day} ${INDO_MONTHS_SHORT[monthIdx] || parts[1]} ${parts[0]}`
}

export function buildExaminationListParams({
  page = 1,
  perPage = 10,
  search = '',
  sortColumn = '',
  sortDirection = 'asc',
  filters = {},
} = {}) {
  const params = {
    page,
    per_page: perPage,
  }

  const cleanSearch = String(search || '')
    .trim()
    .replace(/\s+/g, ' ')
  if (cleanSearch) params.q = cleanSearch

  if (filters.customStartDate) params.date_from = filters.customStartDate
  if (filters.customEndDate) params.date_to = filters.customEndDate
  if (filters.polyclinic && filters.polyclinic !== 'Semua Poliklinik' && filters.polyclinic !== 'all') {
    params.polyclinic = filters.polyclinic
  }
  if (filters.doctor && filters.doctor !== 'Semua Dokter Pemeriksa' && filters.doctor !== 'all') {
    params.doctor = filters.doctor
  }
  if (filters.status && filters.status !== 'Semua Status' && filters.status !== 'all') {
    params.status = filters.status
  }
  if (filters.guarantor && filters.guarantor !== 'Semua Penjamin' && filters.guarantor !== 'all') {
    params.guarantor = filters.guarantor
  }

  if (sortColumn) {
    params.sort_direction = sortDirection === 'desc' ? 'desc' : 'asc'
    if (sortColumn === 'antrian') params.sort_by = 'id'
    else if (sortColumn === 'waktu') params.sort_by = 'waktu_mulai_periksa'
    else if (sortColumn === 'klinik') params.sort_by = 'id_poliklinik'
    else params.sort_by = sortColumn
  }

  return params
}

export function normalizeExaminationListItem(item = {}) {
  return {
    ...item,
    id: item.id,
    visit_id: item.visit_id || item.id,
    admission_id: item.admission_id || null,
    patient_id: item.patient_id || item.patient?.id || null,
    queue_number: item.queue_number || '—',
    admission_date: item.admission_date || item.visit_date || '',
    admission_time: item.admission_time || item.visit_time || '',
    patient_name: item.patient_name || item.patient?.name || '—',
    medical_record_number:
      item.medical_record_number || item.patient?.medical_record_number || item.no_rm || '—',
    gender: item.gender || item.patient?.gender || '',
    birth_date: item.birth_date || item.patient?.birth_date || '',
    polyclinic: item.polyclinic || item.polyclinic_info?.name || '—',
    doctor: item.doctor || item.doctor_info?.name || '—',
    guarantor_type: item.guarantor_type || item.guarantor || 'UMUM',
    status: item.status || 'Menunggu',
    room: item.room || 'Ruang 1',
  }
}

export function extractValidExaminationRecord(
  response,
  fallbackMessage = 'Data kunjungan pemeriksaan tidak ditemukan di server.',
) {
  const item =
    response?.data && typeof response.data === 'object' && !Array.isArray(response.data)
      ? response.data
      : response

  if (!item || typeof item !== 'object' || Array.isArray(item) || !item.id) {
    throw new Error(fallbackMessage)
  }

  return item
}

export function classifyExaminationApiError(
  error,
  fallbackMessage = 'Terjadi kesalahan saat memanggil server.',
) {
  const status = error?.response?.status
  if (!error?.response) {
    if (error?.message && error.message.includes('kunjungan')) return error.message
    return 'Koneksi ke server backend gagal. Periksa jaringan lalu coba lagi.'
  }
  if (status === 401 || status === 403) {
    return (
      error.response?.data?.message ||
      'Sesi tidak sah atau Anda tidak memiliki akses untuk kunjungan ini.'
    )
  }
  if (status === 404) {
    return error.response?.data?.message || 'Data kunjungan pasien tidak ditemukan di server.'
  }

  const normalized = normalizeApiError(error, fallbackMessage)
  if (normalized.isValidation) {
    const firstErr = Object.values(normalized.fieldErrors)[0]
    return firstErr || normalized.message || 'Data yang dikirim tidak valid.'
  }
  return normalized.message || error.message || fallbackMessage
}

export function createEmptyClinicalForm() {
  const today = new Date().toISOString().split('T')[0]
  const time = new Date().toTimeString().slice(0, 5)
  return {
    vitals: {
      systole: '',
      diastole: '',
      blood_pressure: '',
      heart_rate: '',
      temperature: '',
      respiratory_rate: '',
      spo2: '',
      weight: '',
      height: '',
      waist_circumference: '',
      gcs: 'E4V5M6 (Compos Mentis)',
    },
    dokter: {
      date: today,
      time,
      chief_complaint: '',
      ppa_instruction: '',
      dpjp: '',
    },
    soap: {
      subjective: '',
      objective: '',
      assessment: '',
      plan: '',
    },
    physical: {
      general: '',
      head_neck: '',
      thorax: '',
      abdomen: '',
      extremities: '',
      localis: '',
    },
    bidan: {
      date: today,
      time,
      chief_complaint: '',
      info_auto: false,
      info_allo: false,
      info_name: '',
      info_relation: '',
      menarche: '',
      cycle: '',
      cycle_regular: false,
      cycle_irregular: false,
      duration: '',
      volume: '',
      menstrual_complaint_none: false,
      menstrual_complaint_yes: false,
      menstrual_complaint_note: '',
      married_yes: false,
      married_no: false,
      marriage_rows: [],
      early_nausea: false,
      early_vomit: false,
      early_bleeding: false,
      early_other: false,
      early_note: '',
      late_dizzy: false,
      late_headache: false,
      late_bleeding: false,
      late_other: false,
      late_note: '',
      g: '',
      p: '',
      a: '',
      hidup: '',
      past_pregnancies: [],
      kb_none: false,
      kb_yes: false,
      kb_method: '',
      kb_duration: '',
      kb_duration_unit: 'Hari',
      gynecology_none: false,
      gynecology_yes: false,
      gynecology_note: '',
      currently_pregnant: false,
      currently_not_pregnant: false,
      hpht: today,
      hpl: '',
      pregnancy_order: '',
      anc_none: false,
      anc_yes: false,
      anc_obgyn: false,
      anc_gp: false,
      anc_midwife: false,
      gestational_weeks: '',
      gestational_days: '',
      tfu: '',
      tbj: '',
      djj: '',
      djj_rhythm: 'Teratur',
      his: '',
      lie_longitudinal: false,
      lie_transverse: false,
      lie_oblique: false,
      pres_head: false,
      pres_breech: false,
      pres_other: false,
      pres_note: '',
      pos_puki: false,
      pos_puka: false,
      scar_none: false,
      scar_yes: false,
      scar_note: '',
      dra: '',
      vaginal_exam: '',
      vaginal_discharge: '',
      bleeding_amount: '',
      perineum_intact: false,
      perineum_rupture: false,
      perineum_hecting: false,
      midwife: '',
    },
    nursing: {
      chief_complaint: '',
      smoking: '',
      general_condition: '',
      physical_exam_note: '',
      advice: '',
      external_file_name: '',
    },
    hais: {
      logs: [],
      modules: {
        infus: [],
        kateter: [],
        tirah_baring: [],
        cvp: [],
        ett: [],
        operasi: [],
      },
    },
    resume: {
      blood_type: '',
      disposition: '',
      doctor: '',
      paramedic: '',
      next_control_date: '',
      discharge_advice: '',
    },
  }
}

export function createEmptyPatientWorkspaceState() {
  return {
    summary: {
      id: '',
      visit_id: '',
      admission_id: '',
      patient_id: '',
      queue_number: '—',
      medical_record_number: '—',
      patient_name: '—',
      gender: '',
      birth_place: '',
      birth_date: '',
      address: '—',
      guarantor: '—',
      guarantor_type: '—',
      polyclinic: '—',
      doctor: '—',
      status: '—',
      admission_date: '',
      blood_type: '',
      initial_diagnosis: '—',
      billing_status: 'belum bayar',
      visit_history: [],
    },
    allergyNote: '',
    diagnoses: [],
    icd9List: [],
    diagnosisForm: {
      working_diagnosis: '',
      final_diagnosis: '',
      procedure_narrative: '',
    },
    procedures: [],
    orders: {
      pharmacy: [],
      racikan: [],
      lab: [],
      radiology: [],
      consult: [],
    },
    surgeries: {
      requests: [],
      report: createEmptySurgeryReport(),
    },
    surgeryReportPersisted: false,
    surgeryReportSavedFindings: '',
    bidanPersisted: false,
    haisPersisted: false,
    clinicalForm: createEmptyClinicalForm(),
  }
}

export function normalizeBidanFromRecord(record = {}) {
  const emptyBidan = createEmptyClinicalForm().bidan
  const raw = record?.bidan ?? record?.clinical_examination?.bidan ?? null
  if (!raw || typeof raw !== 'object') {
    return { bidan: emptyBidan, isPersisted: false }
  }
  const hasContent = Object.entries(raw).some(([k, v]) => {
    if (k === 'persisted') return false
    if (Array.isArray(v)) return v.length > 0
    if (typeof v === 'boolean') return v
    return v !== undefined && v !== null && String(v).trim() !== '' && v !== 'Teratur'
  })
  return {
    bidan: {
      ...emptyBidan,
      ...raw,
    },
    isPersisted: Boolean(raw.persisted ?? hasContent),
  }
}

export function normalizeHaisFromRecord(record = {}) {
  const emptyHais = createEmptyClinicalForm().hais
  const raw = record?.hais ?? record?.clinical_examination?.hais ?? null
  if (!raw || typeof raw !== 'object') {
    return { hais: emptyHais, isPersisted: false }
  }
  const logs = Array.isArray(raw.logs) ? [...raw.logs] : []
  const rawModules = raw.modules && typeof raw.modules === 'object' ? raw.modules : {}
  const modules = {
    infus: Array.isArray(rawModules.infus) ? [...rawModules.infus] : [],
    kateter: Array.isArray(rawModules.kateter) ? [...rawModules.kateter] : [],
    tirah_baring: Array.isArray(rawModules.tirah_baring) ? [...rawModules.tirah_baring] : [],
    cvp: Array.isArray(rawModules.cvp) ? [...rawModules.cvp] : [],
    ett: Array.isArray(rawModules.ett) ? [...rawModules.ett] : [],
    operasi: Array.isArray(rawModules.operasi) ? [...rawModules.operasi] : [],
  }
  const hasContent = logs.length > 0 || Object.values(modules).some((arr) => arr.length > 0)
  return {
    hais: { logs, modules },
    isPersisted: Boolean(raw.persisted ?? hasContent),
  }
}

export function isPersistedOrderRow(row, bucket = 'pharmacy') {
  if (!row || typeof row !== 'object') return false
  if (bucket === 'racikan') {
    return Boolean(row.persisted || row.racikan_id)
  }
  if (bucket === 'pharmacy') {
    return Boolean(row.persisted || row.prescription_id)
  }
  return Boolean(row.persisted || row.order_id)
}

export function resolveOrderCatalogCode(entry, catalogFlatMap) {
  if (!entry || !(catalogFlatMap instanceof Map)) return null
  if (entry.code && catalogFlatMap.has(entry.code)) return entry.code
  const entryName = String(entry.item || entry.name || '')
    .trim()
    .toLowerCase()
  for (const [key, meta] of catalogFlatMap.entries()) {
    if (entryName && String(meta.name || '').trim().toLowerCase() === entryName) return key
  }
  if (entry.item_id) {
    for (const [key, meta] of catalogFlatMap.entries()) {
      if (Number(meta.item_id) === Number(entry.item_id)) return key
    }
  }
  return null
}

export function partitionOrderSaveEntries(existingOrders = [], entriesSnapshot = [], bucket = 'lab') {
  const existing = Array.isArray(existingOrders) ? existingOrders : []
  const snapshot = Array.isArray(entriesSnapshot) ? entriesSnapshot : []
  const existingPersisted = existing.filter((item) => isPersistedOrderRow(item, bucket))
  const persistedKeys = new Set(
    existingPersisted
      .map((item) => String(item?.name || item?.item || '').trim().toLowerCase())
      .filter(Boolean),
  )
  const newEntries = snapshot.filter((entry) => {
    if (isPersistedOrderRow(entry, bucket)) return false
    const key = String(entry?.name || entry?.item || '').trim().toLowerCase()
    return Boolean(key) && !persistedKeys.has(key)
  })
  return {
    existingPersisted,
    newEntries,
  }
}

export function isUnknownSaveOutcomeError(err) {
  if (!err) return true
  const status = Number(err?.response?.status)
  if (Number.isFinite(status) && status > 0) {
    return status === 408 || status >= 500
  }
  return true
}

function normalizeOrderMatchKey(item, bucket) {
  if (!item || typeof item !== 'object') return ''
  if (bucket === 'pharmacy') {
    const name = String(item.medicine_name || item.name || '').trim().toLowerCase()
    const qty = Number(item.quantity ?? item.qty ?? 1) || 1
    const signa = String(item.signa || '').trim().toLowerCase()
    return `${name}|${qty}|${signa}`
  }
  if (bucket === 'procedure') {
    const procId = item.procedure_id ?? ''
    const name = String(item.name || '').trim().toLowerCase()
    return procId ? `id:${procId}|${name}` : name
  }
  return String(item.name || item.item || '').trim().toLowerCase()
}

export function buildOrderIdempotencySignature(scope, items = []) {
  const list = Array.isArray(items) ? items : []
  const parts = list
    .map((item) => {
      if (scope === 'rx') {
        return [
          String(item?.id ?? ''),
          normalizeOrderMatchKey(item, 'pharmacy'),
          String(item?.instruction || item?.usage_rule || '').trim().toLowerCase(),
          String(item?.notes || item?.note || '').trim().toLowerCase(),
        ].join('|')
      }
      if (scope === 'rck') {
        return [
          String(item?.id ?? ''),
          String(item?.name || '').trim().toLowerCase(),
          String(item?.qty ?? 1),
          String(item?.signa || '').trim().toLowerCase(),
        ].join('|')
      }
      if (scope === 'proc') {
        return [
          String(item?.id ?? ''),
          String(item?.procedure_id ?? ''),
          String(item?.qty ?? item?.quantity ?? 1),
          String(item?.discount ?? 0),
          String(item?.notes || '').trim().toLowerCase(),
        ].join('|')
      }
      return [
        String(item?.item_id ?? 0),
        String(item?.name || item?.item || '').trim().toLowerCase(),
        String(item?.notes || item?.note || '').trim().toLowerCase(),
      ].join('|')
    })
    .sort()

  return `${scope}::${parts.join(';;')}`
}

export function reconcileOrdersFromServerSnapshot({
  bucket,
  currentOrders = [],
  serverOrders = [],
  pendingItems = [],
} = {}) {
  const current = Array.isArray(currentOrders) ? currentOrders : []
  const server = Array.isArray(serverOrders) ? serverOrders : []
  const pending = Array.isArray(pendingItems) ? pendingItems : []

  const countByKey = (list) => {
    const map = new Map()
    list.forEach((item) => {
      const key = normalizeOrderMatchKey(item, bucket)
      if (!key) return
      map.set(key, (map.get(key) || 0) + 1)
    })
    return map
  }

  const prevPersisted =
    bucket === 'procedure'
      ? current
      : current.filter((item) => isPersistedOrderRow(item, bucket))
  const prevCounts = countByKey(prevPersisted)
  const serverCounts = countByKey(server)

  const metadataByKey = new Map()
  ;[...current, ...pending].forEach((item) => {
    const key = normalizeOrderMatchKey(item, bucket)
    if (key && !metadataByKey.has(key)) {
      metadataByKey.set(key, item)
    }
  })

  const confirmedPendingIds = new Set()
  const seenPendingByKey = new Map()
  let allPendingConfirmed = pending.length > 0

  pending.forEach((item) => {
    const key = normalizeOrderMatchKey(item, bucket)
    const nth = (seenPendingByKey.get(key) || 0) + 1
    seenPendingByKey.set(key, nth)
    const requiredTotal = (prevCounts.get(key) || 0) + nth
    if (key && (serverCounts.get(key) || 0) >= requiredTotal) {
      if (item.id !== undefined) confirmedPendingIds.add(item.id)
    } else {
      allPendingConfirmed = false
    }
  })

  const mergedServerRows = server.map((row) => {
    const key = normalizeOrderMatchKey(row, bucket)
    const hint = metadataByKey.get(key)
    const persisted = bucket === 'procedure' ? row.persisted : true
    return {
      ...hint,
      ...row,
      ...(persisted !== undefined ? { persisted } : {}),
      ...(bucket === 'radiology' && hint?.section ? { section: hint.section } : {}),
      ...(bucket === 'radiology' && hint?.code && !row.code ? { code: hint.code } : {}),
      ...(bucket === 'lab' && hint?.code && !row.code ? { code: hint.code } : {}),
      ...(bucket === 'pharmacy' && hint?.warehouse && !row.warehouse ? { warehouse: hint.warehouse } : {}),
      ...(bucket === 'pharmacy' && hint?.mode && !row.mode ? { mode: hint.mode } : {}),
      ...(bucket === 'pharmacy' && hint?.price !== undefined && row.price === null
        ? { price: hint.price }
        : {}),
    }
  })

  const remainingDrafts =
    bucket === 'procedure'
      ? []
      : current.filter((item) => {
          if (isPersistedOrderRow(item, bucket)) return false
          if (item.id !== undefined && confirmedPendingIds.has(item.id)) return false
          const key = normalizeOrderMatchKey(item, bucket)
          return !(key && (serverCounts.get(key) || 0) > (prevCounts.get(key) || 0))
        })

  const confirmedAny =
    allPendingConfirmed ||
    confirmedPendingIds.size > 0 ||
    Array.from(seenPendingByKey.keys()).some((k) => (serverCounts.get(k) || 0) > (prevCounts.get(k) || 0))

  return {
    allPendingConfirmed,
    confirmedAny,
    nextOrders: [...mergedServerRows, ...remainingDrafts],
  }
}

export function partitionResepSaveState({ pharmacy = [], racikan = [], canSaveRacikan = false } = {}) {
  const currentPharmacy = Array.isArray(pharmacy) ? pharmacy : []
  const currentRacikan = Array.isArray(racikan) ? racikan : []
  const pendingPharmacy = currentPharmacy.filter((i) => !isPersistedOrderRow(i, 'pharmacy'))
  const pendingRacikan = currentRacikan.filter((i) => !isPersistedOrderRow(i, 'racikan'))
  const hasPersistedAny =
    currentPharmacy.some((i) => isPersistedOrderRow(i, 'pharmacy')) ||
    currentRacikan.some((i) => isPersistedOrderRow(i, 'racikan'))
  const onlyDraftRacikan =
    pendingPharmacy.length === 0 && pendingRacikan.length > 0 && !canSaveRacikan
  const allSubmittedReadOnly =
    hasPersistedAny && pendingPharmacy.length === 0 && pendingRacikan.length === 0

  return {
    currentPharmacy,
    currentRacikan,
    pendingPharmacy,
    pendingRacikan,
    hasPersistedAny,
    onlyDraftRacikan,
    allSubmittedReadOnly,
  }
}

export function extractAllergyNoteFromRecord(record = {}) {
  if (typeof record.allergy_note === 'string' && record.allergy_note !== '') {
    return record.allergy_note
  }
  if (
    typeof record.clinical_examination?.riwayat_alergi === 'string' &&
    record.clinical_examination.riwayat_alergi !== ''
  ) {
    return record.clinical_examination.riwayat_alergi
  }
  if (Array.isArray(record.allergies) && record.allergies.length > 0) {
    return record.allergies
      .map((a) => {
        const item = typeof a === 'string' ? a : a?.substance || a?.allergen || a?.name || ''
        if (!item) return ''
        return `${item}${a?.reaction && a.reaction !== '-' ? ` (${a.reaction})` : ''}`
      })
      .filter(Boolean)
      .join(', ')
  }
  return ''
}

export function normalizePatientWorkspaceRecord(record = {}) {
  const empty = createEmptyPatientWorkspaceState()
  const clinical = empty.clinicalForm
  const docName = record.doctor || record.doctor_info?.name || '—'
  const complaintFromRecord =
    record.clinical_examination?.anamnesa || record.clinical_note || record.complaint || ''

  const summary = {
    ...empty.summary,
    id: record.id,
    visit_id: record.visit_id || record.id,
    admission_id: record.admission_id || null,
    patient_id: record.patient_id || record.patient?.id || null,
    queue_number: record.queue_number || '—',
    medical_record_number:
      record.medical_record_number || record.patient?.medical_record_number || record.no_rm || '—',
    patient_name: record.patient_name || record.patient?.name || '—',
    gender: record.gender || record.patient?.gender || '',
    birth_place: record.birth_place || record.patient?.birth_place || '',
    birth_date: record.birth_date || record.patient?.birth_date || '',
    address: record.address || record.patient?.address || '—',
    guarantor: record.guarantor || record.guarantor_info?.name || 'UMUM',
    guarantor_type: record.guarantor_type || record.guarantor_info?.type || 'UMUM',
    polyclinic: record.polyclinic || record.polyclinic_info?.name || '—',
    doctor: docName,
    status: record.status || 'Sedang Diperiksa',
    admission_date: record.visit_date || record.admission_date || '',
    blood_type: record.blood_type || record.patient?.blood_type || '',
    initial_diagnosis: record.initial_diagnosis || '—',
    billing_status: record.billing_status || 'belum bayar',
    visit_history: Array.isArray(record.visit_history) ? record.visit_history : [],
  }

  if (record.vitals) {
    clinical.vitals = { ...clinical.vitals, ...record.vitals }
    const bpParts = String(clinical.vitals.blood_pressure || '').split('/')
    if (bpParts.length === 2 && !record.vitals?.systole) {
      clinical.vitals.systole = bpParts[0].trim()
      clinical.vitals.diastole = bpParts[1].trim()
    }
  }

  if (record.soap) {
    clinical.soap = { ...clinical.soap, ...record.soap }
  } else if (record.clinical_examination?.assessment) {
    clinical.soap.assessment = record.clinical_examination.assessment
  }

  if (record.physical) {
    clinical.physical = {
      ...clinical.physical,
      ...record.physical,
      head_neck: record.physical.head_neck ?? record.physical.head ?? clinical.physical.head_neck,
      thorax: record.physical.thorax ?? record.physical.chest ?? clinical.physical.thorax,
      localis: record.physical.localis ?? record.physical.other ?? clinical.physical.localis,
    }
  } else if (record.clinical_examination?.pemeriksaan_fisik) {
    clinical.physical.general = record.clinical_examination.pemeriksaan_fisik
  }

  if (docName && docName !== '—' && docName !== '-') {
    clinical.dokter.dpjp = docName
    clinical.resume.doctor = record.resume?.doctor || docName
  }
  if (record.resume) {
    clinical.resume = { ...clinical.resume, ...record.resume }
  }
  if (!clinical.resume.blood_type && summary.blood_type) {
    clinical.resume.blood_type = summary.blood_type
  }
  clinical.dokter.chief_complaint = complaintFromRecord
  clinical.nursing = {
    ...clinical.nursing,
    chief_complaint: record.nursing?.chief_complaint || complaintFromRecord || clinical.soap.subjective || '',
    general_condition: record.nursing?.general_condition || clinical.physical.general || '',
    physical_exam_note:
      record.nursing?.physical_exam_note ||
      clinical.physical.localis ||
      record.clinical_examination?.pemeriksaan_fisik ||
      clinical.soap.objective ||
      '',
    advice: record.nursing?.advice || clinical.soap.plan || '',
    smoking: record.nursing?.smoking || '',
    external_file_name: record.nursing?.external_file_name || '',
  }

  const pickOrderList = (nested, legacy) => {
    if (Array.isArray(nested) && nested.length > 0) return nested
    if (Array.isArray(legacy) && legacy.length > 0) return legacy
    if (Array.isArray(nested)) return nested
    return Array.isArray(legacy) ? legacy : []
  }

  const rawPharmacy = pickOrderList(record.orders?.pharmacy, record.prescriptions)
  const rawLab = pickOrderList(record.orders?.lab, record.lab_orders)
  const rawRad = pickOrderList(record.orders?.radiology, record.radiology_orders)

  const normalizedProcedures = (Array.isArray(record.procedures) ? record.procedures : []).map((p) => {
    const tariff = verifiedPriceOrNull(p.tariff ?? p.price) ?? 0
    const qty = Math.max(1, Number(p.quantity ?? p.qty) || 1)
    return {
      ...p,
      quantity: qty,
      tariff,
      subtotal: p.subtotal ?? tariff * qty,
    }
  })

  const normalizedSurgery = normalizeSurgeryReportFromRecord(record)
  const normalizedBidan = normalizeBidanFromRecord(record)
  const normalizedHais = normalizeHaisFromRecord(record)
  clinical.bidan = normalizedBidan.bidan
  clinical.hais = normalizedHais.hais

  return {
    summary,
    allergyNote: extractAllergyNoteFromRecord(record),
    diagnoses: (Array.isArray(record.diagnoses) ? record.diagnoses : []).map((d) => ({
      ...d,
      type: d.type === 'Primer' ? 'Utama' : d.type || 'Utama',
      case_type: d.case_type || 'Kasus Baru',
      note: d.note ?? d.notes ?? '',
      notes: d.notes ?? d.note ?? '',
    })),
    icd9List: Array.isArray(record.icd9List) ? [...record.icd9List] : [],
    diagnosisForm: {
      working_diagnosis:
        record.diagnosis_form?.working_diagnosis || record.clinical_examination?.assessment || '',
      final_diagnosis: record.diagnosis_form?.final_diagnosis || '',
      procedure_narrative: record.diagnosis_form?.procedure_narrative || '',
    },
    procedures: normalizedProcedures,
    orders: {
      pharmacy: rawPharmacy.map((r) => ({
        ...r,
        persisted: Boolean(r.persisted ?? (r.prescription_id || r.id)),
        name: r.name || r.medicine_name || '',
        medicine_name: r.medicine_name || r.name || '',
        qty: Number(r.qty ?? r.quantity) || 1,
        quantity: Number(r.quantity ?? r.qty) || 1,
        unit: r.unit || 'Tablet',
        usage_rule: r.usage_rule || r.instruction || '',
        instruction: r.instruction || r.usage_rule || '',
        note: r.note ?? r.notes ?? '',
        notes: r.notes ?? r.note ?? '',
        price: verifiedPriceOrNull(r.price),
      })),
      racikan: Array.isArray(record.orders?.racikan)
        ? record.orders.racikan.map((r) => ({
            ...r,
            persisted: Boolean(r.persisted || r.racikan_id || r.id),
          }))
        : [],
      lab: rawLab.map((l) => ({
        ...l,
        persisted: Boolean(l.persisted ?? (l.order_id || l.id)),
        item: l.item || l.name || '',
        name: l.name || l.item || '',
        price: verifiedPriceOrNull(l.price),
      })),
      radiology: rawRad.map((r) => ({
        ...r,
        persisted: Boolean(r.persisted ?? (r.order_id || r.id)),
        item: r.item || r.name || '',
        name: r.name || r.item || '',
        section: r.section || (/koas/i.test(String(r.name || r.item || r.category || '')) ? 'koas' : 'umum'),
        price: verifiedPriceOrNull(r.price),
      })),
      consult: Array.isArray(record.orders?.consult) ? [...record.orders.consult] : [],
    },
    surgeries: {
      requests: Array.isArray(record.surgeries?.requests) ? [...record.surgeries.requests] : [],
      report: normalizedSurgery.report,
    },
    surgeryReportPersisted: normalizedSurgery.isPersisted,
    surgeryReportSavedFindings: normalizedSurgery.report.findings,
    bidanPersisted: normalizedBidan.isPersisted,
    haisPersisted: normalizedHais.isPersisted,
    clinicalForm: clinical,
  }
}

export function matchesVisitResponse(res, expectedVisitId) {
  if (!expectedVisitId) return false
  const data = res?.data ?? res
  const responseVisitId = data?.visit_id ?? data?.id_visit
  if (responseVisitId !== undefined && responseVisitId !== null && responseVisitId !== '') {
    return String(responseVisitId) === String(expectedVisitId)
  }
  return true
}

export function buildClinicalSavePayload({ clinicalForm }) {
  return {
    chief_complaint: clinicalForm.dokter.chief_complaint || clinicalForm.nursing.chief_complaint || '',
    subjective: clinicalForm.soap.subjective || clinicalForm.nursing.chief_complaint || '',
    objective: clinicalForm.soap.objective || clinicalForm.nursing.physical_exam_note || '',
    assessment: clinicalForm.soap.assessment || '',
    plan: clinicalForm.soap.plan || clinicalForm.nursing.advice || '',
    physical_general: clinicalForm.physical.general || clinicalForm.nursing.general_condition || '',
    physical_head: clinicalForm.physical.head_neck ?? clinicalForm.physical.head ?? '',
    physical_neck: clinicalForm.physical.neck ?? '',
    physical_chest: clinicalForm.physical.thorax ?? clinicalForm.physical.chest ?? '',
    physical_abdomen: clinicalForm.physical.abdomen ?? '',
    physical_extremities: clinicalForm.physical.extremities ?? '',
    physical_localis:
      clinicalForm.physical.localis ||
      clinicalForm.physical.other ||
      clinicalForm.nursing.physical_exam_note ||
      '',
  }
}

// ---------------------------------------------------------------------------
// Transformasi Katalog Master Data dari Backend API (Menggantikan @/mocks)
// ---------------------------------------------------------------------------

export function normalizeDoctorsCatalog(res) {
  const names = extractLookupArray(res)
    .map((d) => (typeof d === 'string' ? d : d?.name || d?.nama || d?.nama_lengkap || d?.person?.nama))
    .filter(Boolean)
  return Array.from(new Set(names))
}

export function normalizeEmployeesRoles(res) {
  const list = extractLookupArray(res)
  const normalized = list
    .map((emp) => {
      const name = typeof emp === 'string' ? emp : emp?.person?.nama || emp?.name || emp?.nama || ''
      const pos = String(
        emp?.position?.name || emp?.position?.nama || emp?.jabatan || emp?.role || '',
      ).toLowerCase()
      return { name: String(name).trim(), pos }
    })
    .filter((e) => e.name)

  const allNames = Array.from(new Set(normalized.map((e) => e.name)))
  const filterByRole = (pattern) => {
    const matched = normalized.filter((e) => pattern.test(e.pos) || pattern.test(e.name.toLowerCase()))
    return matched.length > 0 ? Array.from(new Set(matched.map((e) => e.name))) : allNames
  }

  return {
    allEmployees: allNames,
    midwives: filterByRole(/bidan|kebidanan|a\.md\.keb|s\.keb|s\.tr\.keb/),
    paramedics: filterByRole(/perawat|paramed|ners|keperawatan|s\.kep|a\.md\.kep/),
    labStaff: filterByRole(/lab|analis|patologi|a\.md\.ak|s\.tr\.ak/),
  }
}

export function normalizeLabDpjpDoctors(doctors) {
  const list = Array.isArray(doctors) ? doctors : []
  const pkDoctors = list.filter((name) => /sp\.?\s*pk|patologi/i.test(String(name)))
  return pkDoctors.length > 0 ? pkDoctors : list
}

export function normalizeIcd10Catalog(res) {
  return extractLookupArray(res).map((item) => ({
    id: item.id,
    id_diagnosa: item.id,
    code: item.code || '',
    name: item.name || item.nama || '',
  }))
}

export function normalizeIcd9Catalog(res) {
  return extractLookupArray(res).map((item) => ({
    id: item.id,
    icd9_id: item.id,
    code: item.code || item.kode || '',
    name: item.name || item.nama || '',
  }))
}

export function normalizeProceduresCatalog(res) {
  return extractLookupArray(res).map((item) => ({
    id: item.id,
    procedure_id: item.id,
    code: item.code || item.kode || `PRC-${item.id}`,
    name: item.name || item.nama || '',
    tariff: verifiedPriceOrNull(item.tariff ?? item.harga ?? item.price) ?? 0,
  }))
}

export function normalizeProcedurePackagesCatalog(res) {
  return extractLookupArray(res).map((pkg) => ({
    id: pkg.id,
    procedure_id: pkg.items?.[0]?.medical_procedure_id ?? pkg.procedure_id ?? pkg.id,
    code: pkg.code || `PKT-${pkg.id}`,
    name: pkg.name || pkg.nama || '',
    tariff: verifiedPriceOrNull(pkg.total_amount ?? pkg.tariff ?? pkg.price) ?? 0,
    isPackage: true,
    items_summary: Array.isArray(pkg.items_summary) ? pkg.items_summary : [],
  }))
}

export function normalizeMedicinesCatalog(res) {
  return extractLookupArray(res).map((item) => ({
    id: item.id,
    code: item.code || item.kode || `MED-${item.id}`,
    name: item.name || item.nama || '',
    unit: item.unit?.name || item.unit || 'Tablet',
    defaultSigna: item.defaultSigna || '3 x 1',
    usageRule: item.usageRule || 'Sesudah makan',
    price: verifiedPriceOrNull(item.selling_price_per_unit ?? item.price ?? item.harga),
  }))
}

export function normalizeMedicinePackagesCatalog(res) {
  return extractLookupArray(res).map((pkg) => ({
    id: pkg.id,
    code: pkg.code || `RXPKG-${pkg.id}`,
    name: pkg.name || pkg.nama || '',
    unit: 'Paket',
    defaultSigna: '3 x 1',
    usageRule: 'Sesudah makan',
    qty: Math.max(1, Number(pkg.quantity) || 1),
    price: verifiedPriceOrNull(pkg.price),
    isPackage: true,
    items: Array.isArray(pkg.items) ? pkg.items : [],
  }))
}

export function normalizeLaboratoryCatalog(groupsRes, itemsRes) {
  const groups = extractLookupArray(groupsRes)
  const items = extractLookupArray(itemsRes)
  const categories = []
  const groupedItemIds = new Set()

  groups.forEach((grp, idx) => {
    const grpItems = Array.isArray(grp.items) ? grp.items : []
    const mappedItems = grpItems.map((it) => {
      if (it.id) groupedItemIds.add(String(it.id))
      return {
        id: it.id,
        item_id: Number.isInteger(Number(it.id)) ? Number(it.id) : 0,
        code: it.code || `LAB-${grp.id}-${it.id}`,
        name: it.name || it.nama || '',
        price: verifiedPriceOrNull(it.price ?? grp.price),
      }
    })

    categories.push({
      id: `LAB-GRP-${grp.id}`,
      group_id: grp.id,
      column: idx % 2 === 0 ? 'left' : 'right',
      category: grp.name || grp.category?.name || 'Pemeriksaan Laboratorium',
      price: verifiedPriceOrNull(grp.price),
      items: mappedItems,
    })
  })

  const orphanItems = items.filter((it) => !groupedItemIds.has(String(it.id)))
  if (orphanItems.length > 0) {
    categories.push({
      id: 'LAB-GRP-ITEMS',
      group_id: null,
      column: categories.length % 2 === 0 ? 'left' : 'right',
      category: 'Item Laboratorium',
      price: null,
      items: orphanItems.map((it) => ({
        id: it.id,
        item_id: Number.isInteger(Number(it.id)) ? Number(it.id) : 0,
        code: it.code || `LAB-IT-${it.id}`,
        name: it.name || it.nama || '',
        price: verifiedPriceOrNull(it.price),
      })),
    })
  }

  return categories
}

export function normalizeRadiologyCatalog(itemsRes) {
  const items = extractLookupArray(itemsRes)
  const groupMaps = {
    umum: new Map(),
    koas: new Map(),
  }

  items.forEach((item) => {
    const groupName = String(item.group?.name || item.group_name || 'Pemeriksaan Radiologi').trim()
    const itemName = String(item.name || item.nama || '').trim()
    if (!itemName) return

    const isKoas = /koas/i.test(groupName) || /koas/i.test(itemName)
    const bucket = isKoas ? 'koas' : 'umum'
    const map = groupMaps[bucket]

    if (!map.has(groupName)) {
      map.set(groupName, {
        id: `RAD-${bucket.toUpperCase()}-${map.size + 1}`,
        category: groupName,
        items: [],
      })
    }

    map.get(groupName).items.push({
      id: item.id,
      item_id: Number.isInteger(Number(item.id)) ? Number(item.id) : 0,
      code: item.code || `RAD-${item.id}`,
      name: itemName,
      price: verifiedPriceOrNull(item.price),
    })
  })

  return {
    umum: Array.from(groupMaps.umum.values()),
    koas: Array.from(groupMaps.koas.values()),
  }
}

export function normalizeSurgeryCatalog({ specializationsRes, roomsRes, bedsRes }) {
  const specialties = Array.from(
    new Set(
      extractLookupArray(specializationsRes)
        .map((s) => (typeof s === 'string' ? s : s?.name || s?.nama))
        .filter(Boolean),
    ),
  )

  const rooms = extractLookupArray(roomsRes)
  const beds = extractLookupArray(bedsRes)

  const bedsByRoomId = new Map()
  beds.forEach((b) => {
    const roomId = String(b.room_id ?? b.room?.id ?? '')
    const bedLabel = b.bed_number || b.name || b.code
    if (!roomId || !bedLabel) return
    if (!bedsByRoomId.has(roomId)) bedsByRoomId.set(roomId, [])
    bedsByRoomId.get(roomId).push(String(bedLabel))
  })

  const roomsByClass = {}
  const classesSet = new Set()

  rooms.forEach((r) => {
    const cls = String(r.room_class?.name || r.room_class_name || r.class_name || 'Reguler').trim()
    const roomName = r.name || r.room_name || ''
    if (!roomName) return
    classesSet.add(cls)
    if (!roomsByClass[cls]) roomsByClass[cls] = []
    roomsByClass[cls].push({
      id: r.id,
      name: roomName,
      beds: bedsByRoomId.get(String(r.id)) || [],
    })
  })

  return {
    specialties,
    classes: Array.from(classesSet),
    roomsByClass,
  }
}

export function extractNamedLookupOptions(res, fallback = []) {
  const names = extractLookupArray(res)
    .map((item) => (typeof item === 'string' ? item : item?.name || item?.nama || item?.signa))
    .filter(Boolean)
  const unique = Array.from(new Set(names))
  return unique.length > 0 ? unique : [...fallback]
}
