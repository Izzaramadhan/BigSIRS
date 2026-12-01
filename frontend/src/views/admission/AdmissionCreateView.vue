<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, CircleAlert, Save, X } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import { useToast } from '@/composables/core/useToast'
import {
  buildAdmissionCreatePayload,
  classifyAdmissionApiError,
  createEmptyAdmissionCreateForm,
  extractUnpaidBillingInfo,
  filterRawatJalanPolyclinics,
  generateAdmissionIdempotencyKey,
  interpretDoctorLookupResult,
  isDatangSendiriReferral,
  resolveDefaultGuarantorId,
  validateAdmissionCreateForm,
} from '@/composables/admission/admission.helpers'
import { useAdmissions } from '@/composables/admission/useAdmissions'
import { extractLookupArray } from '@/composables/logistics/logisticsCrud.helpers'
import { extractValidPatientDetail } from '@/composables/registration/patient.helpers'
import { useGuarantorOptions } from '@/composables/shared/useGuarantorOptions'
import lookupService from '@/services/core/lookup.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import patientService from '@/services/registration/patient.service'
import AdmissionDataPanel from './components/AdmissionDataPanel.vue'
import AdmissionFamilyIntegrationPanels from './components/AdmissionFamilyIntegrationPanels.vue'
import AdmissionPatientSummaryCard from './components/AdmissionPatientSummaryCard.vue'
import AdmissionVisitPanel from './components/AdmissionVisitPanel.vue'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const { saving: isSubmitting, createAdmissionRecord } = useAdmissions()
const {
  guarantors: masterGuarantors,
  loading: guarantorsLoading,
  error: guarantorsError,
  fetchGuarantors,
} = useGuarantorOptions()

const isLoading = ref(true)
const loadError = ref('')
const loadErrorTitle = ref('Gagal Memuat Data Pasien')
const submitError = ref('')
const isSubmittedSuccess = ref(false)

const patient = ref(null)
const lastVisit = ref(null)
const polyclinics = ref([])
const referralSources = ref([])
const doctors = ref([])
const doctorState = ref('idle')
const doctorPlaceholder = ref('Pilih Dokter')

const form = ref(createEmptyAdmissionCreateForm())
const errors = ref({})

let idempotencyKey = generateAdmissionIdempotencyKey()
let doctorRequestSeq = 0
let redirectTimer = null

onBeforeUnmount(() => {
  clearTimeout(redirectTimer)
})

const unpaidBilling = computed(() => extractUnpaidBillingInfo(patient.value))

const submitButtonText = computed(() => {
  if (isSubmittedSuccess.value) return 'Tersimpan'
  if (isSubmitting.value) return 'Menyimpan Admisi...'
  return 'Daftarkan Admisi'
})

async function loadDoctorsForClinic(polyclinicId, datetimeValue) {
  const seq = ++doctorRequestSeq
  if (!polyclinicId) {
    doctors.value = []
    doctorState.value = 'idle'
    doctorPlaceholder.value = 'Pilih Poliklinik terlebih dahulu'
    return
  }

  doctorState.value = 'loading'
  doctorPlaceholder.value = 'Memuat daftar dokter...'
  try {
    const collection = await lookupService.getDoctorsByPolyclinic(
      Number(polyclinicId) || polyclinicId,
      { date: datetimeValue },
    )
    if (seq !== doctorRequestSeq) return
    const interpreted = interpretDoctorLookupResult(collection)
    doctors.value = interpreted.doctors
    doctorState.value = interpreted.state
    doctorPlaceholder.value = interpreted.placeholder
  } catch {
    if (seq !== doctorRequestSeq) return
    doctors.value = []
    doctorState.value = 'condition_c'
    doctorPlaceholder.value = 'Gagal Memuat Dokter'
  }
}

function handleUpdateField(key, value) {
  form.value = { ...form.value, [key]: value }
  if (errors.value[key]) {
    const next = { ...errors.value }
    delete next[key]
    if (key === 'polyclinic_id') delete next.polyclinic
    if (key === 'doctor_id') delete next.doctor
    if (key === 'guarantor_id') delete next.guarantor
    errors.value = next
  }
  submitError.value = ''
}

function handleClinicChange(newClinicId) {
  form.value = { ...form.value, polyclinic_id: newClinicId, doctor_id: '' }
  const next = { ...errors.value }
  delete next.polyclinic_id
  delete next.polyclinic
  delete next.doctor_id
  delete next.doctor
  errors.value = next
  submitError.value = ''
  loadDoctorsForClinic(newClinicId, form.value.admission_datetime)
}

function handleDateTimeChange(newDateTime) {
  if (form.value.polyclinic_id) {
    loadDoctorsForClinic(form.value.polyclinic_id, newDateTime)
  }
}

watch(masterGuarantors, (list) => {
  if (patient.value && !form.value.guarantor_id && list.length > 0) {
    const defaultId = resolveDefaultGuarantorId(patient.value, list)
    if (defaultId !== '') {
      form.value = { ...form.value, guarantor_id: String(defaultId) }
    }
  }
})

async function loadInitialData() {
  isLoading.value = true
  loadError.value = ''
  lastVisit.value = null

  const rawPatientId = route.query.patient_id
  const numericPatientId = Number(rawPatientId)
  if (!rawPatientId || !Number.isInteger(numericPatientId) || numericPatientId <= 0) {
    loadErrorTitle.value = 'Parameter Pasien Tidak Valid'
    loadError.value =
      'ID pasien pada URL tidak ditemukan atau tidak valid. Silakan pilih pasien melalui pencarian.'
    toast.error(loadError.value, loadErrorTitle.value)
    isLoading.value = false
    return
  }

  try {
    const [patientRes] = await Promise.all([
      patientService.get(numericPatientId),
      fetchGuarantors(),
      polyclinicService
        .getPolyclinics({ is_active: true, per_page: 100 })
        .then((res) => {
          const raw = res?.data?.data ?? res?.data ?? res ?? []
          polyclinics.value = filterRawatJalanPolyclinics(Array.isArray(raw) ? raw : [])
        })
        .catch(() => {
          polyclinics.value = []
        }),
      lookupService
        .getReferralSources({ is_active: true })
        .then((list) => {
          referralSources.value = extractLookupArray(list)
        })
        .catch(() => {
          referralSources.value = []
        }),
    ])

    const resolvedPatient = extractValidPatientDetail(patientRes)
    patient.value = resolvedPatient

    const nextForm = createEmptyAdmissionCreateForm(resolvedPatient)
    const defaultGuarantor = resolveDefaultGuarantorId(resolvedPatient, masterGuarantors.value)
    if (defaultGuarantor !== '') {
      nextForm.guarantor_id = String(defaultGuarantor)
    }
    form.value = nextForm

    try {
      const historyRes = await patientService.getAdmissions(numericPatientId, { per_page: 5 })
      const historyRows = Array.isArray(historyRes?.data)
        ? historyRes.data
        : Array.isArray(historyRes?.data?.data)
          ? historyRes.data.data
          : Array.isArray(historyRes)
            ? historyRes
            : []
      if (historyRows.length > 0) {
        lastVisit.value = historyRows[0]
      }
    } catch {
      // Riwayat kunjungan sebelumnya bersifat opsional
    }
  } catch (err) {
    patient.value = null
    loadErrorTitle.value = 'Gagal Memuat Data Pasien'
    loadError.value = classifyAdmissionApiError(err, 'Pasien tidak ditemukan di server.')
    toast.error(loadError.value, loadErrorTitle.value)
  } finally {
    isLoading.value = false
  }
}

function getSubmitErrorTitle(errorInfo) {
  if (errorInfo.isValidation) return 'Validasi Gagal'
  if (errorInfo.status === 409) return 'Konflik Data Admisi'
  if (errorInfo.status === 401 || errorInfo.status === 403) return 'Sesi / Akses Ditolak'
  if (!errorInfo.status) return 'Gangguan Koneksi'
  return 'Kesalahan Server'
}

async function handleSubmit() {
  if (
    isSubmitting.value ||
    isSubmittedSuccess.value ||
    unpaidBilling.value.blocked ||
    !patient.value
  ) {
    return
  }

  errors.value = {}
  submitError.value = ''

  const selectedRef = referralSources.value.find(
    (r) => String(r.id) === String(form.value.referral_source_id),
  )
  const requiresReferralName =
    Boolean(form.value.referral_source_id) && !isDatangSendiriReferral(selectedRef)

  const check = validateAdmissionCreateForm(form.value, { requiresReferralName })
  if (!check.valid) {
    errors.value = check.errors
    const firstMsg = Object.values(check.errors)[0] || 'Lengkapi kolom wajib terlebih dahulu.'
    submitError.value = firstMsg
    toast.error(firstMsg, 'Validasi Formulir')
    return
  }

  const payload = buildAdmissionCreatePayload({
    form: form.value,
    patient: patient.value,
    idempotencyKey,
  })

  const res = await createAdmissionRecord(payload, { refresh: false })
  if (!res.ok) {
    errors.value = res.error.fieldErrors || {}
    submitError.value = res.error.message
    toast.error(res.error.message, getSubmitErrorTitle(res.error))
    return
  }

  isSubmittedSuccess.value = true
  idempotencyKey = generateAdmissionIdempotencyKey()
  toast.success(
    res.data?.message || 'Admisi rawat jalan berhasil didaftarkan.',
    'Admisi Berhasil Didaftarkan',
  )
  redirectTimer = setTimeout(() => {
    router.push('/admisi')
  }, 1200)
}

function handleBack() {
  router.push('/admisi')
}

onMounted(() => {
  loadInitialData()
})
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Formulir Admisi Rawat Jalan"
      description="Pendaftaran kunjungan poliklinik pasien rawat jalan baru maupun lama."
      :breadcrumbs="['Home', 'Admisi Rawat Jalan', 'Formulir Admisi Baru']"
    >
      <template #actions>
        <BaseButton variant="secondary" @click="handleBack">
          <template #icon><ArrowLeft class="size-4" aria-hidden="true" /></template>
          Kembali
        </BaseButton>
      </template>
    </BasePageHeader>

    <div
      v-if="isLoading"
      class="flex items-center justify-center rounded-xl border border-line bg-surface px-6 py-12 text-sm text-fg-muted"
    >
      Memuat data pasien dan master data admisi...
    </div>

    <BaseEmptyState
      v-else-if="loadError"
      framed
      tone="danger"
      :icon="CircleAlert"
      :title="loadErrorTitle"
      :description="loadError"
    >
      <template #action>
        <div class="flex flex-wrap items-center justify-center gap-2">
          <BaseButton variant="primary" @click="handleBack">Kembali ke Admisi</BaseButton>
          <BaseButton v-if="route.query.patient_id" variant="secondary" @click="loadInitialData">
            Coba Lagi
          </BaseButton>
        </div>
      </template>
    </BaseEmptyState>

    <form v-else class="flex flex-col gap-5" @submit.prevent="handleSubmit">
      <AdmissionPatientSummaryCard
        :patient="patient"
        :last-visit="lastVisit"
        :unpaid-billing-message="unpaidBilling.message"
      />

      <AdmissionDataPanel
        :form="form"
        :errors="errors"
        :guarantors="masterGuarantors"
        :guarantors-loading="guarantorsLoading"
        :guarantors-error="guarantorsError"
        :referral-sources="referralSources"
        id-prefix="admission"
        :disabled="isSubmitting || isSubmittedSuccess"
        @update-field="handleUpdateField"
        @retry-guarantors="fetchGuarantors"
      />

      <AdmissionVisitPanel
        :form="form"
        :errors="errors"
        :polyclinics="polyclinics"
        :doctors="doctors"
        :doctor-state="doctorState"
        :doctor-placeholder="doctorPlaceholder"
        id-prefix="admission"
        :disabled="isSubmitting || isSubmittedSuccess"
        @update-field="handleUpdateField"
        @clinic-change="handleClinicChange"
        @datetime-change="handleDateTimeChange"
        @retry-doctors="loadDoctorsForClinic(form.polyclinic_id, form.admission_datetime)"
      />

      <AdmissionFamilyIntegrationPanels
        :form="form"
        :errors="errors"
        id-prefix="admission"
        :disabled="isSubmitting || isSubmittedSuccess"
        @update-field="handleUpdateField"
      />

      <BaseAlert v-if="submitError" tone="danger">
        {{ submitError }}
      </BaseAlert>

      <div class="flex flex-wrap items-center justify-end gap-3 rounded-xl border border-line bg-surface px-5 py-4">
        <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleBack">
          <template #icon><X class="size-4" aria-hidden="true" /></template>
          Batal
        </BaseButton>

        <BaseButton
          type="submit"
          variant="primary"
          class="btn-admit"
          :loading="isSubmitting"
          :disabled="isSubmitting || isSubmittedSuccess || unpaidBilling.blocked"
        >
          <template #icon><Save class="size-4" aria-hidden="true" /></template>
          {{ submitButtonText }}
        </BaseButton>
      </div>
    </form>
  </div>
</template>
