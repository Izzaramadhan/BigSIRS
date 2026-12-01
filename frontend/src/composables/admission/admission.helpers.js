import { INDO_MONTHS_LONG, INDO_MONTHS_SHORT, parseDateSafe } from '@/utils/dateFormatters'
import { normalizeApiError } from '@/utils/http-error'
import { calculateDetailedAge } from '@/utils/patientFormatters'
import {
  formatAdmissionDateShort,
  formatBirthDateDMY,
  formatBirthDateWithExactAge,
  formatGuarantorLabel,
  getGuarantorBadgeTone,
  getStoredPrintedConsents,
  isConsentPrinted,
  saveStoredPrintedConsent,
} from '@/composables/registration/patient.helpers'
import { findMatchingGuarantor, isSelfPayGuarantor } from '@/composables/shared/useGuarantorOptions'

export {
  formatAdmissionDateShort,
  formatBirthDateDMY,
  formatBirthDateWithExactAge,
  formatGuarantorLabel,
  getGuarantorBadgeTone,
  getStoredPrintedConsents,
  isConsentPrinted,
  saveStoredPrintedConsent,
}

export const ADMISSION_PER_PAGE_OPTIONS = [10, 25, 50, 100]
export const ADMISSION_PATIENT_SEARCH_PER_PAGE_OPTIONS = [5, 10, 25, 50]

export const ADMISSION_CASE_TYPE_OPTIONS = [
  { value: 'pemeriksaan kasus baru', label: 'Pemeriksaan kasus baru' },
  { value: 'perawatan lanjutan', label: 'Perawatan lanjutan' },
  { value: 'riwayat penyakit kronis/akut', label: 'Riwayat penyakit kronis/akut' },
]

export const ADMISSION_VISIT_TYPE_OPTIONS = [
  { value: 'rawat-jalan', label: 'Rawat Jalan' },
  { value: 'igd', label: 'IGD' },
  { value: 'rawat-inap', label: 'Rawat Inap' },
]

export const ADMISSION_SATUSEHAT_CONSENT_OPTIONS = [
  { value: 'tidak_setuju', label: 'Pasien tidak menyetujui akses SatuSehat' },
  { value: 'setuju', label: 'Pasien menyetujui akses SatuSehat' },
]

const pad2 = (n) => String(n).padStart(2, '0')

export function formatNowDateTimeDisplay(now = new Date()) {
  const d = now instanceof Date && !Number.isNaN(now.getTime()) ? now : new Date()
  return `${pad2(d.getDate())}-${pad2(d.getMonth() + 1)}-${d.getFullYear()} ${pad2(d.getHours())}:${pad2(d.getMinutes())}:${pad2(d.getSeconds())}`
}

export function formatApiDateTimeToDisplay(val, fallback = new Date()) {
  if (!val) return formatNowDateTimeDisplay(fallback)
  const raw = String(val).trim()

  const dmyMatch = raw.match(/^(\d{2})-(\d{2})-(\d{4})(?:[T\s](\d{2}):(\d{2})(?::(\d{2}))?)?$/)
  if (dmyMatch) {
    return `${dmyMatch[1]}-${dmyMatch[2]}-${dmyMatch[3]} ${dmyMatch[4] || '00'}:${dmyMatch[5] || '00'}:${dmyMatch[6] || '00'}`
  }

  const parsed = parseDateSafe(raw)
  if (parsed) return formatNowDateTimeDisplay(parsed)
  return raw
}

export function splitAdmissionDateTimeToApi(datetimeStr, fallback = new Date()) {
  const raw = String(datetimeStr || '').trim()
  const dmyMatch = raw.match(/^(\d{2})-(\d{2})-(\d{4})(?:[T\s](\d{2}):(\d{2})(?::(\d{2}))?)?$/)
  if (dmyMatch) {
    return {
      admission_date: `${dmyMatch[3]}-${dmyMatch[2]}-${dmyMatch[1]}`,
      admission_time: `${dmyMatch[4] || '00'}:${dmyMatch[5] || '00'}:${dmyMatch[6] || '00'}`,
    }
  }

  const isoMatch = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T\s](\d{2}):(\d{2})(?::(\d{2}))?)?/)
  if (isoMatch) {
    return {
      admission_date: `${isoMatch[1]}-${isoMatch[2]}-${isoMatch[3]}`,
      admission_time: `${isoMatch[4] || '00'}:${isoMatch[5] || '00'}:${isoMatch[6] || '00'}`,
    }
  }

  const d = parseDateSafe(raw) || (fallback instanceof Date ? fallback : new Date())
  return {
    admission_date: `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`,
    admission_time: `${pad2(d.getHours())}:${pad2(d.getMinutes())}:${pad2(d.getSeconds())}`,
  }
}

export function formatTracerDateTime(dateVal, timeVal) {
  let dStr
  if (dateVal && dateVal !== '—') {
    const parts = String(dateVal).split('-')
    if (parts.length === 3 && parts[0].length === 4) {
      const day = Number.parseInt(parts[2], 10)
      const monthIdx = Number.parseInt(parts[1], 10) - 1
      dStr = `${day} ${INDO_MONTHS_SHORT[monthIdx] || parts[1]} ${parts[0]}`
    } else {
      dStr = String(dateVal)
    }
  } else {
    const now = new Date()
    dStr = `${now.getDate()} ${INDO_MONTHS_SHORT[now.getMonth()]} ${now.getFullYear()}`
  }

  let cleanTime = String(timeVal || '').replace(/\s*WIB/i, '').trim()
  if (/^\d{2}:\d{2}$/.test(cleanTime)) cleanTime += ':00'
  if (!cleanTime || cleanTime === '—') cleanTime = '00:00:00'

  return `${dStr} ${cleanTime}`
}

export function formatBirthDateUppercaseIndo(birthDate) {
  if (!birthDate) return '—'
  const parts = String(birthDate).split('-')
  if (parts.length !== 3 || parts[0].length !== 4) return String(birthDate).toUpperCase()
  const day = pad2(Number.parseInt(parts[2], 10))
  const monthIdx = Number.parseInt(parts[1], 10) - 1
  const month = INDO_MONTHS_LONG[monthIdx] || parts[1]
  return `${day} ${month.toUpperCase()} ${parts[0]}`
}

export function formatPrintHeaderTimestamp(now = new Date()) {
  const d = now instanceof Date && !Number.isNaN(now.getTime()) ? now : new Date()
  return `${pad2(d.getDate())}/${pad2(d.getMonth() + 1)}/${String(d.getFullYear()).slice(-2)}, ${pad2(d.getHours())}.${pad2(d.getMinutes())}`
}

export function formatDetailedAgeLabel(birthDate, referenceDate = new Date()) {
  if (!birthDate) return '—'
  const calculated = calculateDetailedAge(birthDate, referenceDate)
  return calculated && calculated !== '—' ? calculated : '—'
}

export function buildAdmissionListParams({ page = 1, perPage = 10, guarantor = 'all' } = {}) {
  const params = { page, per_page: perPage }
  if (guarantor && guarantor !== 'all') {
    params.guarantor = guarantor
    if (/^\d+$/.test(String(guarantor))) {
      params.guarantor_id = Number(guarantor)
    }
  }
  return params
}

export function extractValidAdmissionRecord(
  response,
  errorMessage = 'Data admisi tidak ditemukan di server.',
) {
  const item =
    response?.data && typeof response.data === 'object' && !Array.isArray(response.data)
      ? response.data
      : response

  if (
    !item ||
    typeof item !== 'object' ||
    Array.isArray(item) ||
    (!item.id && !item.admission_number && !item.patient_id)
  ) {
    throw new Error(errorMessage)
  }

  return item
}

export function extractUnpaidBillingInfo(record) {
  if (!record || typeof record !== 'object') {
    return { blocked: false, message: '' }
  }
  const hasUnpaid = Boolean(
    record.has_unpaid_bills ||
      (Array.isArray(record.unpaid_bills) && record.unpaid_bills.length > 0) ||
      record.has_outstanding_billing,
  )
  const message =
    record.unpaid_billing_message ||
    (hasUnpaid
      ? 'Pasien ini belum lunas pembayaran. Silakan selesaikan pembayaran di Billing terlebih dahulu.'
      : '')
  return { blocked: hasUnpaid, message }
}

export function normalizeAdmissionRecord(adm = {}, printedConsents = getStoredPrintedConsents()) {
  const printedSet = new Set((Array.isArray(printedConsents) ? printedConsents : []).map(String))
  const patientObj = adm.patient || adm.rawPatient || null
  const isPrinted =
    Boolean(adm.id && printedSet.has(String(adm.id))) ||
    Boolean(adm.patient_id && printedSet.has(String(adm.patient_id))) ||
    isConsentPrinted(adm.general_consent)

  const polyclinicName =
    typeof adm.polyclinic === 'string'
      ? adm.polyclinic
      : adm.polyclinic?.name || adm.polyclinic_name || '—'
  const doctorName =
    typeof adm.doctor === 'string' ? adm.doctor : adm.doctor?.name || adm.doctor_name || '—'
  const guarantorName =
    adm.guarantor_type ||
    (typeof adm.guarantor === 'string'
      ? adm.guarantor
      : adm.guarantor?.name || adm.guarantor?.jenis_asuransi) ||
    adm.insurance_type ||
    'UMUM'

  return {
    ...adm,
    id: adm.id,
    admission_number: adm.admission_number || '',
    visit_id: adm.visit_id || adm.visit?.id || null,
    patient_id: adm.patient_id || patientObj?.id || null,
    queue_number: adm.queue_number || adm.antrian || '—',
    admission_date: adm.admission_date || adm.date || '—',
    admission_time: adm.admission_time || adm.time || '—',
    patient_name: adm.patient_name || patientObj?.name || adm.name || '—',
    medical_record_number:
      adm.medical_record_number || patientObj?.medical_record_number || '—',
    nik: adm.nik || patientObj?.nik || '',
    gender: adm.gender || patientObj?.gender || '—',
    birth_date: adm.birth_date || patientObj?.birth_date || '',
    phone: adm.phone || patientObj?.phone || '—',
    address: adm.address || patientObj?.address || '—',
    polyclinic_id: adm.polyclinic_id ?? adm.polyclinic?.id ?? null,
    polyclinic: polyclinicName || '—',
    doctor_id: adm.doctor_id ?? adm.doctor?.id ?? null,
    doctor: doctorName || '—',
    guarantor_id: adm.guarantor_id ?? adm.guarantor?.id ?? null,
    guarantor_type: guarantorName,
    insurance_number: adm.insurance_number || '',
    notes: adm.notes || '',
    case_type: adm.case_type || '',
    visit_type: adm.visit_type || 'rawat-jalan',
    referral_source_id: adm.referral_source_id ?? adm.referral_source?.id ?? '',
    referral_name: adm.referral_name || '',
    satusehat_consent: adm.satusehat_consent || 'tidak_setuju',
    kode_booking: adm.kode_booking || '',
    general_consent: isPrinted ? 'Sudah diprint' : adm.general_consent || 'Belum diprint',
    status: adm.status || 'Menunggu',
    can_change_clinic: adm.can_change_clinic !== false,
    cannot_change_reason: adm.cannot_change_reason || '',
    is_service_locked: Boolean(adm.is_service_locked || adm.can_change_clinic === false),
    emergency_contact: adm.emergency_contact || patientObj?.emergency_contact || null,
    rawPatient: patientObj,
  }
}

const ADMISSION_SORT_GETTERS = {
  waktu: (row) => `${row.admission_date || ''} ${row.admission_time || ''}`,
  nama: (row) => row.patient_name || '',
  admisi_ke: (row) => row.polyclinic || '',
  asuransi: (row) => row.guarantor_type || '',
  status: (row) => row.status || '',
}

export function sortAdmissionListRows(rows, sortKey, sortDirection = 'asc') {
  if (!Array.isArray(rows) || !sortKey) return Array.isArray(rows) ? rows : []
  const getter = ADMISSION_SORT_GETTERS[sortKey] || ((row) => row[sortKey] ?? '')
  return [...rows].sort((a, b) => {
    const cmp = String(getter(a)).localeCompare(String(getter(b)), 'id', { numeric: true })
    return sortDirection === 'asc' ? cmp : -cmp
  })
}

const OLD_PATIENT_SORT_GETTERS = {
  rm: (p) => p.medical_record_number || '',
  ktp: (p) => p.nik || '',
  name: (p) => p.name || '',
  birth: (p) => p.birth_date || '',
  address: (p) => p.address || '',
}

export function sortPatientSearchRows(rows, sortKey, sortDirection = 'asc') {
  if (!Array.isArray(rows) || !sortKey) return Array.isArray(rows) ? rows : []
  const getter = OLD_PATIENT_SORT_GETTERS[sortKey] || ((p) => p[sortKey] ?? '')
  return [...rows].sort((a, b) => {
    const cmp = String(getter(a)).localeCompare(String(getter(b)), 'id', { numeric: true })
    return sortDirection === 'asc' ? cmp : -cmp
  })
}

export function classifyAdmissionApiError(
  error,
  fallbackMessage = 'Terjadi kesalahan saat memanggil server.',
) {
  if (!error?.response) {
    if (error?.message && error.message.includes('ID admisi')) return error.message
    return 'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.'
  }

  const status = error.response.status
  if (status === 401 || status === 403) {
    return (
      error.response?.data?.message ||
      'Sesi login berakhir atau Anda tidak memiliki akses ke data admisi.'
    )
  }
  if (status === 404) {
    return error.response?.data?.message || 'Data admisi tidak ditemukan di server.'
  }
  if (status === 409) {
    return error.response?.data?.message || 'Kunjungan duplikat terdeteksi.'
  }

  const normalized = normalizeApiError(error, fallbackMessage)
  if (normalized.isValidation) {
    return (
      normalized.message ||
      Object.values(normalized.fieldErrors)[0] ||
      'Validasi gagal pada isian formulir.'
    )
  }
  return normalized.message || error.message || fallbackMessage
}

export function extractAdmissionFormErrors(
  error,
  fallbackMessage = 'Periksa kembali isian formulir admisi.',
) {
  const normalized = normalizeApiError(error, fallbackMessage)
  const raw = normalized.fieldErrors || {}
  const fieldErrors = { ...raw }

  const polyErr = raw.polyclinic_id || raw.polyclinic
  if (polyErr) {
    fieldErrors.polyclinic_id = polyErr
    fieldErrors.polyclinic = polyErr
  }

  const docErr = raw.doctor_id || raw.doctor
  if (docErr) {
    fieldErrors.doctor_id = docErr
    fieldErrors.doctor = docErr
  }

  const guarantorErr = raw.guarantor_id || raw.guarantor
  if (guarantorErr) {
    fieldErrors.guarantor_id = guarantorErr
    fieldErrors.guarantor = guarantorErr
  }

  const dtErr = raw.admission_datetime || raw.admission_date || raw.admission_time
  if (dtErr) fieldErrors.admission_datetime = dtErr

  if (raw['emergency_contact.name']) fieldErrors.family_name = raw['emergency_contact.name']
  if (raw['emergency_contact.relationship']) {
    fieldErrors.family_relationship = raw['emergency_contact.relationship']
  }
  if (raw['emergency_contact.phone']) fieldErrors.family_phone = raw['emergency_contact.phone']
  if (raw['emergency_contact.address']) {
    fieldErrors.family_address = raw['emergency_contact.address']
  }

  return {
    status: normalized.status,
    message: classifyAdmissionApiError(error, fallbackMessage),
    fieldErrors,
    isValidation: normalized.isValidation,
  }
}

export function isDatangSendiriReferral(referralOrName) {
  if (!referralOrName) return true
  const text =
    typeof referralOrName === 'object'
      ? `${referralOrName.code || ''} ${referralOrName.name || ''}`
      : String(referralOrName)
  return /datang sendiri|sendiri|self/i.test(text.trim())
}

export function isBpjsGuarantor(guarantor) {
  if (!guarantor) return false
  if (typeof guarantor === 'object') {
    if (String(guarantor.type || '').toLowerCase() === 'bpjs') return true
    return /bpjs|jkn/i.test(`${guarantor.code || ''} ${guarantor.name || ''} ${guarantor.label || ''}`)
  }
  return /bpjs|jkn/i.test(String(guarantor))
}

export function filterRawatJalanPolyclinics(list) {
  if (!Array.isArray(list)) return []
  return list.filter((p) => {
    if (!p || p.is_active === false || String(p.status ?? '1') === '0') return false
    const stName = String(p.service_type?.name || p.service_type_name || p.category || '').toLowerCase()
    if (!stName) return true
    return stName.includes('rawat jalan') || stName.includes('poli') || stName.includes('outpatient')
  })
}

export function interpretDoctorLookupResult(collection) {
  const list = Array.isArray(collection) ? collection : []
  const meta = collection?.meta || {}

  if (list.length > 0) {
    return { state: 'ready', doctors: list, placeholder: 'Pilih Dokter' }
  }
  if (meta.has_assigned_doctors === false || meta.total_assigned_doctors === 0) {
    return { state: 'condition_a', doctors: [], placeholder: 'Belum Ada Dokter Terdaftar' }
  }
  return { state: 'condition_b', doctors: [], placeholder: 'Tidak Ada Dokter Tersedia' }
}

export function generateAdmissionIdempotencyKey() {
  return `adm_${Date.now()}_${Math.random().toString(36).slice(2, 10)}`
}

export function resolveDefaultGuarantorId(patient, guarantors) {
  const list = Array.isArray(guarantors) ? guarantors : []
  if (patient?.guarantor_id) {
    const matched = findMatchingGuarantor(list, { id: patient.guarantor_id })
    if (matched) return matched.numericId ?? matched.id
  }
  const guarantorName =
    typeof patient?.guarantor === 'string'
      ? patient.guarantor
      : patient?.guarantor?.name || patient?.guarantor_type
  if (guarantorName) {
    const matched = findMatchingGuarantor(list, { name: guarantorName })
    if (matched) return matched.numericId ?? matched.id
  }
  const selfPay = list.find((g) => g.is_self_pay || isSelfPayGuarantor(g))
  if (selfPay) return selfPay.numericId ?? selfPay.id
  return list[0]?.numericId ?? list[0]?.id ?? ''
}

export function createEmptyAdmissionCreateForm(patient = null, now = new Date()) {
  const ec = patient?.emergency_contact || {}
  return {
    guarantor_id: patient?.guarantor_id || '',
    insurance_number: patient?.insurance_number || patient?.no_kartu || '',
    referral_source_id: '',
    referral_name: '',
    polyclinic_id: '',
    doctor_id: '',
    admission_datetime: formatNowDateTimeDisplay(now),
    visit_type: 'rawat-jalan',
    case_type: ADMISSION_CASE_TYPE_OPTIONS[0].value,
    notes: '',
    family_name: ec.name || patient?.family_name || '',
    family_relationship: ec.relationship || patient?.family_relationship || '',
    family_phone: ec.phone || patient?.family_phone || '',
    family_address: ec.address || patient?.family_address || '',
    satusehat_consent: 'tidak_setuju',
    kode_booking: '',
  }
}

export function validateAdmissionCreateForm(
  form,
  { requiresReferralName = false, requiresInsuranceNumber = false } = {},
) {
  const errors = {}
  if (!form.polyclinic_id) errors.polyclinic_id = 'Poliklinik / Unit pelayanan wajib dipilih.'
  if (!form.doctor_id) errors.doctor_id = 'Dokter pemeriksa wajib dipilih.'
  if (!form.guarantor_id) errors.guarantor_id = 'Jenis asuransi / penjamin wajib dipilih.'
  if (requiresInsuranceNumber && !String(form.insurance_number || '').trim()) {
    errors.insurance_number = 'Nomor kartu asuransi / BPJS wajib diisi.'
  }
  if (requiresReferralName && !String(form.referral_name || '').trim()) {
    errors.referral_name = 'Nama perujuk / instansi pengirim wajib diisi.'
  }
  return { valid: Object.keys(errors).length === 0, errors }
}

export function buildAdmissionCreatePayload({ form, patient, idempotencyKey }) {
  const { admission_date, admission_time } = splitAdmissionDateTimeToApi(form.admission_datetime)
  return {
    patient_id: Number(patient?.id),
    polyclinic_id: Number(form.polyclinic_id),
    doctor_id: Number(form.doctor_id),
    guarantor_id: form.guarantor_id ? Number(form.guarantor_id) : null,
    insurance_number: String(form.insurance_number || '').trim() || null,
    referral_source_id: form.referral_source_id ? Number(form.referral_source_id) : null,
    referral_name: String(form.referral_name || '').trim() || null,
    visit_type: form.visit_type || 'rawat-jalan',
    case_type: form.case_type || ADMISSION_CASE_TYPE_OPTIONS[0].value,
    admission_date,
    admission_time,
    notes: String(form.notes || '').trim() || null,
    satusehat_consent: form.satusehat_consent || 'tidak_setuju',
    kode_booking: String(form.kode_booking || '').trim() || null,
    idempotency_key: idempotencyKey || generateAdmissionIdempotencyKey(),
    emergency_contact: {
      name: String(form.family_name || '').trim(),
      relationship: String(form.family_relationship || '').trim(),
      phone: String(form.family_phone || '').trim(),
      address: String(form.family_address || '').trim(),
    },
  }
}

export function createEmptyAdmissionEditForm(now = new Date()) {
  return {
    id: null,
    visit_id: null,
    patient_id: null,
    guarantor_id: '',
    insurance_number: '',
    referral_source_id: '',
    referral_name: '',
    polyclinic_id: '',
    doctor_id: '',
    admission_datetime: formatNowDateTimeDisplay(now),
    visit_type: 'rawat-jalan',
    case_type: ADMISSION_CASE_TYPE_OPTIONS[0].value,
    notes: '',
    reason: '',
    family_name: '',
    family_relationship: '',
    family_phone: '',
    family_address: '',
    satusehat_consent: 'tidak_setuju',
    kode_booking: '',
  }
}

export function normalizeAdmissionToEditForm(admissionRecord, fallbackPatient = null) {
  const adm = normalizeAdmissionRecord(admissionRecord)
  const ec = adm.emergency_contact || fallbackPatient?.emergency_contact || {}
  const datePart = adm.admission_date && adm.admission_date !== '—' ? adm.admission_date : ''
  const timePart = adm.admission_time && adm.admission_time !== '—' ? adm.admission_time : ''
  const combinedDt = datePart ? `${datePart} ${timePart || '00:00:00'}` : ''

  return {
    id: adm.id ?? null,
    visit_id: adm.visit_id ?? null,
    patient_id: adm.patient_id ?? fallbackPatient?.id ?? null,
    guarantor_id: adm.guarantor_id ? String(adm.guarantor_id) : '',
    insurance_number: adm.insurance_number || '',
    referral_source_id: adm.referral_source_id ? String(adm.referral_source_id) : '',
    referral_name: adm.referral_name || '',
    polyclinic_id: adm.polyclinic_id ? String(adm.polyclinic_id) : '',
    doctor_id: adm.doctor_id ? String(adm.doctor_id) : '',
    admission_datetime: formatApiDateTimeToDisplay(combinedDt),
    visit_type: adm.visit_type || 'rawat-jalan',
    case_type: adm.case_type || ADMISSION_CASE_TYPE_OPTIONS[0].value,
    notes: adm.notes || '',
    reason: '',
    family_name: ec.name || '',
    family_relationship: ec.relationship || '',
    family_phone: ec.phone || '',
    family_address: ec.address || '',
    satusehat_consent: adm.satusehat_consent || 'tidak_setuju',
    kode_booking: adm.kode_booking || '',
  }
}

export function validateAdmissionEditForm(form, { requiresReferralName = false } = {}) {
  const errors = {}
  if (!form.guarantor_id) errors.guarantor_id = 'Jenis asuransi / penjamin wajib dipilih.'
  if (!form.polyclinic_id) errors.polyclinic_id = 'Poliklinik / Unit tujuan wajib dipilih.'
  if (!form.doctor_id) errors.doctor_id = 'Dokter pemeriksa wajib dipilih.'
  if (requiresReferralName && !String(form.referral_name || '').trim()) {
    errors.referral_name = 'Nama asal rujukan wajib diisi.'
  }
  return { valid: Object.keys(errors).length === 0, errors }
}

export function buildAdmissionEditPayload(form) {
  const { admission_date, admission_time } = splitAdmissionDateTimeToApi(form.admission_datetime)
  const numericGuarantor = Number(form.guarantor_id)
  return {
    visit_id: form.visit_id || undefined,
    polyclinic_id: Number(form.polyclinic_id),
    doctor_id: Number(form.doctor_id),
    guarantor_id: Number.isInteger(numericGuarantor) && numericGuarantor > 0 ? numericGuarantor : null,
    guarantor_type: form.guarantor_type || undefined,
    insurance_number: String(form.insurance_number || '').trim() || null,
    referral_source_id: form.referral_source_id ? Number(form.referral_source_id) : null,
    referral_name: String(form.referral_name || '').trim() || null,
    visit_type: form.visit_type || 'rawat-jalan',
    case_type: form.case_type || ADMISSION_CASE_TYPE_OPTIONS[0].value,
    admission_date,
    admission_time,
    notes: String(form.notes || '').trim() || null,
    reason: String(form.reason || '').trim() || null,
    satusehat_consent: form.satusehat_consent || 'tidak_setuju',
    kode_booking: String(form.kode_booking || '').trim() || null,
    emergency_contact: {
      name: String(form.family_name || '').trim(),
      relationship: String(form.family_relationship || '').trim(),
      phone: String(form.family_phone || '').trim(),
      address: String(form.family_address || '').trim(),
    },
  }
}

export function validateAdmissionModalForm(form) {
  const errors = {}
  if (!form.polyclinic) errors.polyclinic = 'Poliklinik tujuan wajib dipilih.'
  if (!form.doctor) errors.doctor = 'Dokter pemeriksa wajib dipilih.'
  if (!form.guarantor_id) errors.guarantor_id = 'Jenis asuransi / penjamin wajib dipilih.'
  return { valid: Object.keys(errors).length === 0, errors }
}
