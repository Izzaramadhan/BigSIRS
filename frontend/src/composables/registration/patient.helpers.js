import { normalizeApiError } from '@/utils/http-error'
import { INDO_MONTHS_SHORT, parseDateSafe } from '@/utils/dateFormatters'
import { calculateAge, formatGender } from '@/utils/patientFormatters'

export const PATIENT_SEARCH_PER_PAGE = 20
export const PATIENT_TABLE_PER_PAGE_OPTIONS = [10, 25, 50]

export const PATIENT_GENDER_OPTIONS = [
  { value: 'L', label: 'LAKI-LAKI' },
  { value: 'P', label: 'PEREMPUAN' },
]

export const PATIENT_NATIONALITY_OPTIONS = [
  { value: 'WNI', label: 'WNI' },
  { value: 'WNA', label: 'WNA' },
]

export const PATIENT_BLOOD_TYPE_OPTIONS = [
  { value: 'A', label: 'A' },
  { value: 'B', label: 'B' },
  { value: 'AB', label: 'AB' },
  { value: 'O', label: 'O' },
  { value: '-', label: '- (Belum Tahu)' },
]

export const PATIENT_RELIGION_OPTIONS = [
  'ISLAM',
  'KRISTEN',
  'KATHOLIK',
  'HINDU',
  'BUDHA',
  'KHONG HUCU',
  'LAINNYA',
]

export const PATIENT_MARITAL_STATUS_OPTIONS = [
  'BELUM KAWIN',
  'KAWIN',
  'DUDA',
  'CERAI HIDUP',
  'CERAI MATI',
  'JANDA',
]

export const EMERGENCY_RELATIONSHIP_OPTIONS = [
  'Suami',
  'Istri',
  'Orang Tua (Ayah/Ibu)',
  'Anak',
  'Saudara Kandung',
  'Keluarga / Kerabat',
  'Wali',
]

export const PATIENT_CATEGORY_OPTIONS = ['PASIEN', 'PASIEN LUAR', 'RUJUKAN']

export const PATIENT_TIMELINE_CATEGORIES = [
  { key: 'all', label: 'Semua' },
  { key: 'pemeriksaan', label: 'Pemeriksaan' },
  { key: 'farmasi', label: 'Farmasi' },
  { key: 'laboratorium', label: 'Laboratorium' },
  { key: 'radiologi', label: 'Radiologi' },
  { key: 'rawat_inap', label: 'Rawat Inap' },
  { key: 'billing', label: 'Billing' },
  { key: 'admisi', label: 'Admisi' },
]

const PRINTED_CONSENTS_STORAGE_KEY = 'bigsirs_printed_general_consents'

export function isAbortOrCancelError(error) {
  if (!error || typeof error !== 'object') return false
  return (
    error.name === 'AbortError' ||
    error.name === 'CanceledError' ||
    error.code === 'ERR_CANCELED' ||
    error.message === 'canceled'
  )
}

export function classifyPatientApiError(error, fallbackMessage = 'Terjadi kesalahan saat memanggil server.') {
  const status = error?.response?.status
  if (!error?.response) {
    if (error?.message && error.message.includes('ID pasien')) {
      return error.message
    }
    return 'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.'
  }
  if (status === 401 || status === 403) {
    return (
      error.response?.data?.message ||
      'Sesi login berakhir atau Anda tidak memiliki akses ke data pasien.'
    )
  }
  const normalized = normalizeApiError(error, fallbackMessage)
  if (normalized.isValidation) {
    const firstFieldMsg = Object.values(normalized.fieldErrors)[0]
    return firstFieldMsg || normalized.message || 'Parameter permintaan tidak valid.'
  }
  return normalized.message || error.message || fallbackMessage
}

export function extractPatientFormErrors(error, fallbackMessage = 'Periksa kembali data yang dimasukkan.') {
  const normalized = normalizeApiError(error, fallbackMessage)
  const raw = normalized.fieldErrors || {}
  const fieldErrors = { ...raw }

  const nameErr = raw.name || raw.full_name || raw.nama || raw.nama_lengkap
  if (nameErr) fieldErrors.name = nameErr

  const regionErr =
    raw.region || raw.village_id || raw.district_id || raw.regency_id || raw.province_id
  if (regionErr) fieldErrors.region = regionErr

  const guarantorErr = raw.guarantor_id || raw.guarantor
  if (guarantorErr) {
    fieldErrors.guarantor_id = guarantorErr
    fieldErrors.guarantor = guarantorErr
  }

  if (raw['emergency_contact.name']) {
    fieldErrors.emergency_contact_name = raw['emergency_contact.name']
  }
  if (raw['emergency_contact.relationship']) {
    fieldErrors.emergency_contact_relationship = raw['emergency_contact.relationship']
  }
  if (raw['emergency_contact.phone']) {
    fieldErrors.emergency_contact_phone = raw['emergency_contact.phone']
  }
  if (raw['emergency_contact.address']) {
    fieldErrors.emergency_contact_address = raw['emergency_contact.address']
  }

  return {
    status: normalized.status,
    message: classifyPatientApiError(error, fallbackMessage),
    fieldErrors,
    isValidation: normalized.isValidation,
  }
}

export function formatQueueNumber(index) {
  const n = Math.max(1, Number(index) || 1)
  return `P${String(n).padStart(3, '0')}`
}

export function normalizePatientSearchKeyword(value) {
  return String(value ?? '')
    .trim()
    .replace(/\s+/g, ' ')
}

export function validatePatientSearchCriteria({ keyword = '', birthDate = '' } = {}) {
  const q = normalizePatientSearchKeyword(keyword)
  const bd = String(birthDate ?? '').trim()

  if (!q && !bd) {
    return {
      valid: false,
      keyword: q,
      birthDate: bd,
      title: 'Kata Kunci Kosong',
      error: 'Masukkan minimal No. KTP/NIK, No. RM, Nama Pasien, atau Tanggal Lahir.',
    }
  }

  if (q && q.length < 2 && !bd) {
    return {
      valid: false,
      keyword: q,
      birthDate: bd,
      title: 'Kata Kunci Terlalu Pendek',
      error: 'Masukkan minimal 2 karakter untuk mencari berdasarkan No. KTP/NIK, No. RM, atau Nama.',
    }
  }

  return {
    valid: true,
    keyword: q,
    birthDate: bd,
    title: '',
    error: '',
  }
}

export function buildPatientSearchParams({ page = 1, perPage = PATIENT_SEARCH_PER_PAGE, keyword = '', birthDate = '' } = {}) {
  const params = {
    page: typeof page === 'number' && page >= 1 ? page : 1,
    per_page: perPage,
  }
  const q = normalizePatientSearchKeyword(keyword)
  const bd = String(birthDate ?? '').trim()
  if (q) params.q = q
  if (bd) params.birth_date = bd
  return params
}

export function buildPatientListParams({ page = 1, perPage = 10, guarantor = 'all' } = {}) {
  const params = {
    page,
    per_page: perPage,
  }
  if (guarantor && guarantor !== 'all') {
    params.guarantor = guarantor
    if (/^\d+$/.test(String(guarantor))) {
      params.guarantor_id = Number(guarantor)
    }
  }
  return params
}

export function formatBirthDateDMY(isoDate) {
  if (!isoDate) return '—'
  const parts = String(isoDate).split('-')
  if (parts.length !== 3) return String(isoDate)
  return `${parts[2]}-${parts[1]}-${parts[0]}`
}

export function formatAdmissionDateShort(isoDate) {
  if (!isoDate) return '—'
  const parts = String(isoDate).split('-')
  if (parts.length !== 3) return String(isoDate)
  const year = parts[0]
  const monthIdx = Number(parts[1]) - 1
  const day = Number(parts[2])
  return `${String(day).padStart(2, '0')} ${INDO_MONTHS_SHORT[monthIdx] || parts[1]} ${year}`
}

export function formatBirthDateWithExactAge(isoDate, referenceDate = new Date()) {
  if (!isoDate) return '-'
  const parts = String(isoDate).split('-')
  if (parts.length !== 3) return String(isoDate)
  const dmy = `${parts[2]}-${parts[1]}-${parts[0]}`

  const birth = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
  const today = referenceDate instanceof Date ? referenceDate : new Date(referenceDate)
  if (Number.isNaN(birth.getTime()) || birth > today) return dmy

  let years = today.getFullYear() - birth.getFullYear()
  let months = today.getMonth() - birth.getMonth()
  let days = today.getDate() - birth.getDate()

  if (days < 0) {
    months -= 1
    const prevMonthLastDay = new Date(today.getFullYear(), today.getMonth(), 0).getDate()
    days += prevMonthLastDay
  }
  if (months < 0) {
    years -= 1
    months += 12
  }
  return `${dmy} (${years} Th ${months} Bl ${days} hr)`
}

export function formatGuarantorLabel(val) {
  if (!val) return 'UMUM'
  if (typeof val === 'object') {
    return val.name || val.jenis_asuransi || 'UMUM'
  }
  if (val === 'Pasien Umum / Mandiri' || val === 'Umum / Pribadi' || val === 'UMUM') {
    return 'UMUM'
  }
  return String(val)
}

export function getGuarantorBadgeTone(val) {
  const label = formatGuarantorLabel(val).toUpperCase()
  if (
    label.includes('UMUM') ||
    label.includes('GRATIS') ||
    /^(UMUM|PASIEN UMUM|MANDIRI|TUNAI)(\s|$|\/)/.test(label)
  ) {
    return 'neutral'
  }
  if (label.includes('BPJS') || label.includes('JKN')) {
    return 'primary'
  }
  return 'success'
}

export function isConsentPrinted(status) {
  if (!status) return false
  const s = String(status).toLowerCase().trim()
  return s.includes('sudah') || s.includes('print') || s === 'sudah ttd'
}

export function getStoredPrintedConsents() {
  try {
    const raw = localStorage.getItem(PRINTED_CONSENTS_STORAGE_KEY)
    const parsed = raw ? JSON.parse(raw) : []
    return Array.isArray(parsed) ? parsed : []
  } catch {
    return []
  }
}

export function saveStoredPrintedConsent(id) {
  try {
    if (!id) return
    const list = getStoredPrintedConsents()
    const strId = String(id)
    if (!list.includes(strId)) {
      list.push(strId)
      localStorage.setItem(PRINTED_CONSENTS_STORAGE_KEY, JSON.stringify(list))
    }
  } catch {
    // Abaikan kegagalan akses localStorage
  }
}

export function mapPatientListRow(patient, printedConsents = []) {
  const adm = patient?.admission || {}
  const printedSet = new Set(printedConsents.map((item) => String(item)))
  const isPrinted =
    printedSet.has(String(patient.id)) ||
    (adm.id && printedSet.has(String(adm.id))) ||
    adm.general_consent === 'Sudah diprint'

  return {
    id: patient.id,
    patient_id: patient.id,
    admission_id: adm.id || null,
    visit_id: adm.visit_id || null,
    rawPatient: patient,
    admission: adm,
    queue_number: '—',
    admission_date: adm.date || patient.birth_date || '—',
    admission_time: adm.time || '—',
    patient_name: patient.name,
    medical_record_number: patient.medical_record_number,
    gender: patient.gender,
    birth_date: patient.birth_date,
    phone: patient.phone,
    address: patient.address,
    polyclinic: adm.polyclinic || '—',
    notes: adm.notes || '',
    guarantor_type:
      patient.guarantor && typeof patient.guarantor === 'string'
        ? patient.guarantor
        : patient.guarantor?.name || patient.guarantor?.jenis_asuransi || '—',
    general_consent: isPrinted ? 'Sudah diprint' : 'Belum diprint',
  }
}

const SORT_FIELD_GETTERS = {
  antrian: (row) => row.queue_number || '',
  waktu: (row) => `${row.admission_date || ''} ${row.admission_time || ''}`,
  nama: (row) => row.patient_name || '',
  hp: (row) => row.phone || '',
  alamat: (row) => row.address || '',
  admisi_ke: (row) => row.polyclinic || '',
  asuransi: (row) => row.guarantor_type || '',
  consent: (row) => row.general_consent || '',
}

export function sortPatientListRows(rows, sortKey, sortDirection = 'asc') {
  if (!Array.isArray(rows) || !sortKey) return Array.isArray(rows) ? rows : []
  const getter = SORT_FIELD_GETTERS[sortKey] || ((row) => row[sortKey] ?? '')
  const copy = [...rows]
  copy.sort((a, b) => {
    const cmp = String(getter(a)).localeCompare(String(getter(b)), 'id', { numeric: true })
    return sortDirection === 'asc' ? cmp : -cmp
  })
  return copy
}

export function sortNamedOptions(list) {
  if (!Array.isArray(list)) return []
  return [...list].sort((a, b) => {
    const nameA = String(a?.name || a?.pekerjaan || a?.pendidikan || a?.nama || '').toLowerCase()
    const nameB = String(b?.name || b?.pekerjaan || b?.pendidikan || b?.nama || '').toLowerCase()
    return nameA.localeCompare(nameB, 'id')
  })
}

export function normalizeWilayahItem(v) {
  if (!v || typeof v !== 'object') return null
  return {
    id: v.id,
    code: v.code,
    name: v.name,
    district_id: v.district_id,
    district_name: v.district_name || v.district?.name || '-',
    regency_id: v.regency_id || v.district?.regency?.id,
    regency_name: v.regency_name || v.district?.regency?.name || '-',
    province_id: v.province_id || v.district?.regency?.province?.id,
    province_name: v.province_name || v.district?.regency?.province?.name || '',
    kodepos: v.postal_code || (v.code ? String(v.code).slice(-5) : ''),
  }
}

export function formatWilayahRegionLabel(item) {
  if (!item) return ''
  return [
    item.name,
    item.district_name ? `Kec. ${item.district_name}` : '',
    item.regency_name,
    item.province_name,
  ]
    .filter(Boolean)
    .join(' — ')
}

export function computeAgeYearsMonths(birthDate, referenceDate = new Date()) {
  if (!birthDate) return ''
  const birth = parseDateSafe(birthDate)
  const now = referenceDate instanceof Date ? referenceDate : parseDateSafe(referenceDate)
  if (!birth || !now || Number.isNaN(birth.getTime()) || birth > now) return ''

  let years = now.getFullYear() - birth.getFullYear()
  let months = now.getMonth() - birth.getMonth()
  if (months < 0 || (months === 0 && now.getDate() < birth.getDate())) {
    years -= 1
    months = (months + 12) % 12
  }
  return `${Math.max(0, years)} Thn ${Math.max(0, months)} Bln`
}

export function formatDateForInput(val) {
  if (!val) return ''
  const str = String(val).trim()
  if (/^\d{4}-\d{2}-\d{2}$/.test(str)) return str
  if (/^\d{2}-\d{2}-\d{4}$/.test(str)) {
    const parts = str.split('-')
    return `${parts[2]}-${parts[1]}-${parts[0]}`
  }
  const d = new Date(str)
  if (!Number.isNaN(d.getTime())) {
    const y = d.getFullYear()
    const m = String(d.getMonth() + 1).padStart(2, '0')
    const day = String(d.getDate()).padStart(2, '0')
    return `${y}-${m}-${day}`
  }
  return str
}

export function normalizeBloodType(raw) {
  const upper = String(raw || '-').toUpperCase().trim()
  return ['A', 'B', 'AB', 'O'].includes(upper) ? upper : '-'
}

export function normalizeReligion(raw) {
  const upper = String(raw || 'ISLAM').toUpperCase().trim()
  if (upper.includes('KRISTEN')) return 'KRISTEN'
  if (upper.includes('KATOLIK') || upper.includes('KATHOLIK')) return 'KATHOLIK'
  if (upper.includes('HINDU')) return 'HINDU'
  if (upper.includes('BUDHA') || upper.includes('BUDDHA')) return 'BUDHA'
  if (upper.includes('KHONG')) return 'KHONG HUCU'
  if (upper.includes('LAIN')) return 'LAINNYA'
  return 'ISLAM'
}

export function normalizeMaritalStatus(raw) {
  const upper = String(raw || 'BELUM KAWIN').toUpperCase().trim()
  if (upper.includes('BELUM')) return 'BELUM KAWIN'
  if (upper.includes('CERAI HIDUP')) return 'CERAI HIDUP'
  if (upper.includes('CERAI MATI')) return 'CERAI MATI'
  if (upper.includes('DUDA')) return 'DUDA'
  if (upper.includes('JANDA')) return 'JANDA'
  if (upper.includes('KAWIN') || upper.includes('MENIKAH')) return 'KAWIN'
  return 'BELUM KAWIN'
}

export function createEmptyPatientForm(mode = 'create') {
  return {
    nik: '',
    ihs_number: '',
    name: '',
    birth_place: '',
    birth_date: '',
    gender: 'L',
    nationality: 'WNI',
    address: '',
    region: '',
    province_id: '',
    regency_id: '',
    district_id: '',
    village_id: '',
    postal_code: '',
    phone: '',
    education: '',
    education_id: '',
    has_allergy: 'tidak',
    allergy_notes: '',
    is_fast_track: 'tidak',
    blood_type: '-',
    religion: 'ISLAM',
    marital_status: 'BELUM KAWIN',
    occupation: '',
    occupation_id: '',
    guarantor_id: mode === 'edit' ? 2 : '',
    guarantor: '',
    insurance_number: '',
    hak_kelas: '',
    emergency_contact: {
      name: '',
      relationship: '',
      phone: '',
      address: '',
    },
    patient_category: 'PASIEN',
  }
}

export function normalizePatientToForm(p) {
  if (!p || typeof p !== 'object') return createEmptyPatientForm('edit')
  const allergyStatus = String(p.allergies?.status || p.has_allergy || 'tidak').toLowerCase()
  const ftStatus =
    p.fast_track !== undefined
      ? p.fast_track
        ? 'ya'
        : 'tidak'
      : String(p.is_fast_track || 'tidak').toLowerCase()

  const em = p.emergency_contact || {}

  return {
    nik: p.nik || '',
    ihs_number: p.ihs_number || '',
    name: p.name || '',
    birth_place: p.birth_place || '',
    birth_date: formatDateForInput(p.birth_date),
    gender: p.gender && String(p.gender).toUpperCase().startsWith('P') ? 'P' : 'L',
    nationality: p.nationality && String(p.nationality).toUpperCase() === 'WNA' ? 'WNA' : 'WNI',
    address: p.address || '',
    region: '',
    province_id: p.region?.province?.id ? String(p.region.province.id) : p.id_provinsi ? String(p.id_provinsi) : '',
    regency_id: p.region?.regency?.id ? String(p.region.regency.id) : p.id_kabupaten ? String(p.id_kabupaten) : '',
    district_id: p.region?.district?.id ? String(p.region.district.id) : p.id_kecamatan ? String(p.id_kecamatan) : '',
    village_id: p.region?.village?.id ? String(p.region.village.id) : p.id_kelurahan ? String(p.id_kelurahan) : '',
    postal_code: p.postal_code || '',
    phone: p.phone || '',
    education: p.education?.name || '',
    education_id: p.education?.id ? Number(p.education.id) : p.id_pendidikan || '',
    has_allergy: allergyStatus === 'ada' || allergyStatus === 'ya' ? 'ada' : 'tidak',
    allergy_notes: p.allergies?.notes || p.allergy_notes || '',
    is_fast_track: ftStatus === 'ya' ? 'ya' : 'tidak',
    blood_type: normalizeBloodType(p.blood_type),
    religion: normalizeReligion(p.religion),
    marital_status: normalizeMaritalStatus(p.marital_status),
    occupation: p.occupation?.name || '',
    occupation_id: p.occupation?.id ? Number(p.occupation.id) : p.id_pekerjaan || '',
    guarantor_id: p.guarantor?.id ? Number(p.guarantor.id) : p.id_jenis_asuransi ? Number(p.id_jenis_asuransi) : '',
    guarantor: p.guarantor?.name || p.guarantor?.jenis_asuransi || '',
    insurance_number: p.insurance_number || p.no_bpjs || '',
    hak_kelas: p.hak_kelas || '',
    emergency_contact: {
      name: em.name || p.nama_keluarga_dekat || '',
      relationship: em.relationship || p.hubungan_keluarga_dekat || '',
      phone: em.phone || p.nohp_keluarga_dekat || '',
      address: em.address || p.alamat_keluarga_dekat || '',
    },
    patient_category: p.patient_category || 'PASIEN',
  }
}

export function isBpjsOrInsuranceGuarantor(guarantor) {
  if (!guarantor || guarantor.is_self_pay) return false
  const t = String(guarantor.type || '').toUpperCase()
  const n = String(guarantor.name || guarantor.jenis_asuransi || '').toUpperCase()
  return (
    t === 'BPJS' ||
    t === 'PRIVATE' ||
    t === 'PRIVATE_INSURANCE' ||
    n.includes('BPJS') ||
    n.includes('JKN') ||
    n.includes('ASURANSI')
  )
}

export function validatePatientForm(
  form,
  { mode = 'create', isBpjsOrInsurance = false, today = new Date().toISOString().split('T')[0] } = {},
) {
  const err = {}

  if (mode === 'create') {
    const nikTrimmed = String(form.nik || '').trim()
    if (!nikTrimmed || nikTrimmed.length !== 16) {
      err.nik = 'NIK wajib diisi 16 digit angka sesuai KTP/KIA.'
    } else if (!/^[0-9]{16}$/.test(nikTrimmed)) {
      err.nik = 'NIK harus berupa 16 digit angka.'
    }
  }

  if (!String(form.name || '').trim()) {
    err.name = 'Nama lengkap wajib diisi.'
  }
  if (!String(form.birth_place || '').trim()) {
    err.birth_place = 'Tempat lahir wajib diisi.'
  }
  if (!form.birth_date) {
    err.birth_date = 'Tanggal lahir wajib diisi.'
  } else if (form.birth_date > today) {
    err.birth_date = 'Tanggal lahir tidak boleh melebihi hari ini.'
  }
  if (!form.gender) {
    err.gender = 'Jenis kelamin wajib dipilih.'
  }
  if (!String(form.address || '').trim()) {
    err.address = mode === 'edit' ? 'Alamat wajib diisi.' : 'Alamat domisili wajib diisi.'
  }

  if (mode === 'create') {
    if (!String(form.region || '').trim() || !form.village_id) {
      err.region =
        'Data wilayah belum lengkap atau tidak sesuai. Silakan pilih ulang wilayah dari hasil pencarian.'
    }
  }

  if (!String(form.phone || '').trim()) {
    err.phone = mode === 'edit' ? 'No. HP wajib diisi.' : 'Nomor HP wajib diisi.'
  }

  if (!form.guarantor_id && !form.guarantor) {
    err.guarantor_id = 'Jenis jaminan wajib dipilih.'
    err.guarantor = 'Jenis jaminan wajib dipilih.'
  }

  if (mode === 'create' && isBpjsOrInsurance) {
    if (!String(form.insurance_number || '').trim()) {
      err.insurance_number = 'No. Jaminan / No. BPJS wajib diisi untuk penjamin BPJS/Asuransi.'
    }
    if (!String(form.hak_kelas || '').trim()) {
      err.hak_kelas = 'Hak kelas wajib diisi untuk penjamin non-Umum/Gratis.'
    }
  }

  return {
    valid: Object.keys(err).length === 0,
    errors: err,
  }
}

export function buildPatientPayload(
  form,
  {
    mode = 'create',
    educations = [],
    occupations = [],
    selectedGuarantor = null,
    isSelfPaySelected = false,
    isBpjsOrInsurance = false,
  } = {},
) {
  const hasAllergy = String(form.has_allergy || '').toLowerCase() === 'ada'
  const isFastTrack = String(form.is_fast_track || '').toLowerCase() === 'ya'

  const base = {
    nik: form.nik ? String(form.nik).trim() : null,
    ihs_number: form.ihs_number ? String(form.ihs_number).trim() : null,
    name: String(form.name || '').trim(),
    birth_place: String(form.birth_place || '').trim(),
    birth_date: form.birth_date,
    gender: form.gender,
    nationality: form.nationality,
    address: String(form.address || '').trim(),
    province_id: form.province_id || null,
    regency_id: form.regency_id || null,
    district_id: form.district_id || null,
    village_id: form.village_id || null,
    postal_code: form.postal_code ? String(form.postal_code).trim() : null,
    phone: String(form.phone || '').trim(),
    education_id: form.education_id ? Number(form.education_id) : null,
    occupation_id: form.occupation_id ? Number(form.occupation_id) : null,
    blood_type: form.blood_type,
    religion: form.religion,
    marital_status: form.marital_status,
    insurance_number: isSelfPaySelected
      ? null
      : form.insurance_number
        ? String(form.insurance_number).trim()
        : null,
    has_allergy: hasAllergy ? 'ada' : 'tidak',
    allergy_notes: hasAllergy
      ? form.allergy_notes
        ? String(form.allergy_notes).trim()
        : mode === 'edit'
          ? ''
          : ''
      : mode === 'edit'
        ? null
        : '',
    is_fast_track: isFastTrack ? 'ya' : 'tidak',
    emergency_contact: {
      name: form.emergency_contact?.name ? String(form.emergency_contact.name).trim() : null,
      relationship: form.emergency_contact?.relationship
        ? String(form.emergency_contact.relationship).trim()
        : null,
      phone: form.emergency_contact?.phone ? String(form.emergency_contact.phone).trim() : null,
      address: form.emergency_contact?.address ? String(form.emergency_contact.address).trim() : null,
    },
  }

  if (mode === 'edit') {
    base.guarantor_id = Number(form.guarantor_id)
    return base
  }

  return {
    ...base,
    region: form.region || null,
    education:
      educations.find((e) => String(e.id) === String(form.education_id))?.name ||
      form.education ||
      null,
    occupation:
      occupations.find((o) => String(o.id) === String(form.occupation_id))?.name ||
      form.occupation ||
      null,
    guarantor_id:
      selectedGuarantor?.numericId ??
      (form.guarantor_id ? Number(form.guarantor_id) : null),
    guarantor: selectedGuarantor?.name || form.guarantor || null,
    hak_kelas: isBpjsOrInsurance
      ? form.hak_kelas
        ? String(form.hak_kelas).trim()
        : null
      : null,
    patient_category: form.patient_category || 'pasien_rs',
  }
}

export function extractValidPatientDetail(response, missingMessage = 'Data pasien tidak ditemukan di server.') {
  const candidate =
    response?.data && typeof response.data === 'object' && !Array.isArray(response.data)
      ? response.data
      : response
  if (!candidate || typeof candidate !== 'object' || Array.isArray(candidate) || !candidate.id) {
    throw new Error(missingMessage)
  }
  return candidate
}

export function formatPatientSummaryGender(gender) {
  if (!gender) return '—'
  return formatGender(gender)
}

export async function loadEducationLookup(lookupService) {
  const res = await lookupService.getEducations()
  return Array.isArray(res) ? res : Array.isArray(res?.data) ? res.data : []
}

export async function loadOccupationLookup({ occupationsService, lookupService }) {
  try {
    const res = await occupationsService.getOccupations({
      per_page: 100,
      is_active: true,
      sort_by: 'name',
      sort_desc: false,
    })
    const raw = res?.data ?? res
    const list = Array.isArray(raw) ? raw : []
    if (list.length > 0) return sortNamedOptions(list)
  } catch {
    // Fallback ke lookup sederhana jika endpoint master data tidak tersedia
  }
  const fallback = await lookupService.getOccupations()
  const list = Array.isArray(fallback) ? fallback : Array.isArray(fallback?.data) ? fallback.data : []
  return sortNamedOptions(list)
}

export { calculateAge }
