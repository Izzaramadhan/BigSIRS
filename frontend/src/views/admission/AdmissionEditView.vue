<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, CircleAlert, Save, X } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import { useToast } from '@/composables/core/useToast'
import {
  buildAdmissionEditPayload,
  classifyAdmissionApiError,
  createEmptyAdmissionEditForm,
  filterRawatJalanPolyclinics,
  interpretDoctorLookupResult,
  isDatangSendiriReferral,
  normalizeAdmissionRecord,
  normalizeAdmissionToEditForm,
  validateAdmissionEditForm,
} from '@/composables/admission/admission.helpers'
import { useAdmissions } from '@/composables/admission/useAdmissions'
import { extractLookupArray } from '@/composables/logistics/logisticsCrud.helpers'
import { extractValidPatientDetail } from '@/composables/registration/patient.helpers'
import {
  mergeSavedGuarantorOption,
  useGuarantorOptions,
} from '@/composables/shared/useGuarantorOptions'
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

const { saving: isSubmitting, fetchAdmissionDetail, updateAdmissionRecord } = useAdmissions()
const {
  guarantors: masterGuarantors,
  loading: guarantorsLoading,
  error: guarantorsError,
  fetchGuarantors,
} = useGuarantorOptions()

const isLoading = ref(true)
const loadError = ref('')
const submitError = ref('')
const canChangeClinic = ref(true)
const cannotChangeReason = ref('')

const savedGuarantorContext = ref(null)
const patient = ref(null)
const polyclinics = ref([])
const referralSources = ref([])
const doctors = ref([])
const doctorState = ref('idle')
const doctorPlaceholder = ref('Pilih Dokter')

const form = ref(createEmptyAdmissionEditForm())
const errors = ref({})

let doctorRequestSeq = 0
let redirectTimer = null

onBeforeUnmount(() => {
  clearTimeout(redirectTimer)
})

const mergedGuarantors = computed(() =>
  mergeSavedGuarantorOption(masterGuarantors.value, savedGuarantorContext.value),
)

const backPath = computed(() =>
  route.query.from === 'pendaftaran' ? '/pendaftaran' : '/admisi',
)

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
  if (!canChangeClinic.value) return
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

async function loadEditData() {
  isLoading.value = true
  loadError.value = ''

  const targetId = route.params.id
  if (!targetId) {
    loadError.value = 'ID admisi tidak valid.'
    isLoading.value = false
    return
  }

  try {
    const [rawAdm] = await Promise.all([
      fetchAdmissionDetail(targetId),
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

    const normalizedAdm = normalizeAdmissionRecord(rawAdm)
    let resolvedPatient = normalizedAdm.rawPatient || null
    const lookupPatientId = normalizedAdm.patient_id || route.query.patient_id
    if (!resolvedPatient && lookupPatientId) {
      try {
        const patientRes = await patientService.get(lookupPatientId)
        resolvedPatient = extractValidPatientDetail(patientRes)
      } catch {
        resolvedPatient = null
      }
    }

    patient.value = resolvedPatient || {
      id: normalizedAdm.patient_id,
      name: normalizedAdm.patient_name,
      medical_record_number: normalizedAdm.medical_record_number,
      nik: normalizedAdm.nik,
      gender: normalizedAdm.gender,
      birth_date: normalizedAdm.birth_date,
      phone: normalizedAdm.phone,
      address: normalizedAdm.address,
    }

    canChangeClinic.value = normalizedAdm.can_change_clinic !== false && !normalizedAdm.is_service_locked
    cannotChangeReason.value = normalizedAdm.cannot_change_reason || ''
    savedGuarantorContext.value =
      normalizedAdm.guarantor_id || normalizedAdm.guarantor_type
        ? { id: normalizedAdm.guarantor_id, name: normalizedAdm.guarantor_type }
        : null

    form.value = normalizeAdmissionToEditForm(normalizedAdm, resolvedPatient)
    if (form.value.polyclinic_id) {
      await loadDoctorsForClinic(form.value.polyclinic_id, form.value.admission_datetime)
    }
  } catch (err) {
    loadError.value = classifyAdmissionApiError(err, 'Data admisi tidak ditemukan di server.')
    toast.error(loadError.value, 'Gagal Memuat Admisi')
  } finally {
    isLoading.value = false
  }
}

async function handleSubmit() {
  if (isSubmitting.value) return

  errors.value = {}
  submitError.value = ''

  const selectedRef = referralSources.value.find(
    (r) => String(r.id) === String(form.value.referral_source_id),
  )
  const requiresReferralName =
    Boolean(form.value.referral_source_id) && !isDatangSendiriReferral(selectedRef)

  const check = validateAdmissionEditForm(form.value, { requiresReferralName })
  if (!check.valid) {
    errors.value = check.errors
    const firstMsg = Object.values(check.errors)[0] || 'Lengkapi kolom wajib terlebih dahulu.'
    submitError.value = firstMsg
    toast.error(firstMsg, 'Validasi Formulir')
    return
  }

  const matchedGuarantor = mergedGuarantors.value.find(
    (g) => String(g.numericId ?? g.id) === String(form.value.guarantor_id),
  )
  const payload = buildAdmissionEditPayload({
    ...form.value,
    guarantor_type: matchedGuarantor?.name || '',
  })

  const res = await updateAdmissionRecord(route.params.id, payload, { refresh: false })
  if (!res.ok) {
    errors.value = res.error.fieldErrors || {}
    submitError.value = res.error.message
    toast.error(
      res.error.message,
      res.error.isValidation ? 'Validasi Gagal' : 'Gagal Memperbarui Admisi',
    )
    return
  }

  toast.success('Data admisi rawat jalan berhasil diperbarui.', 'Admisi Diperbarui')
  redirectTimer = setTimeout(() => {
    router.push(backPath.value)
  }, 900)
}

function handleCancel() {
  router.push(backPath.value)
}

onMounted(() => {
  loadEditData()
})
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Edit Data Admisi Rawat Jalan"
      description="Pembaruan penjamin, poliklinik, dokter pemeriksa, serta informasi keluarga dan rujukan."
      :breadcrumbs="['Home', 'Admisi Rawat Jalan', 'Edit Admisi']"
    >
      <template #actions>
        <BaseButton variant="secondary" @click="handleCancel">
          <template #icon><ArrowLeft class="size-4" aria-hidden="true" /></template>
          Kembali
        </BaseButton>
      </template>
    </BasePageHeader>

    <div
      v-if="isLoading"
      class="flex items-center justify-center rounded-xl border border-line bg-surface px-6 py-12 text-sm text-fg-muted"
    >
      Memuat data detail admisi...
    </div>

    <BaseEmptyState
      v-else-if="loadError"
      framed
      tone="danger"
      :icon="CircleAlert"
      title="Gagal memuat data admisi."
      :description="loadError"
    >
      <template #action>
        <div class="flex flex-wrap items-center justify-center gap-2">
          <BaseButton variant="primary" @click="loadEditData">Coba Lagi</BaseButton>
          <BaseButton variant="secondary" @click="handleCancel">Kembali</BaseButton>
        </div>
      </template>
    </BaseEmptyState>

    <form v-else class="flex flex-col gap-5" @submit.prevent="handleSubmit">
      <AdmissionPatientSummaryCard :patient="patient" title="DATA PASIEN ADMISI" />

      <AdmissionDataPanel
        :form="form"
        :errors="errors"
        :guarantors="mergedGuarantors"
        :guarantors-loading="guarantorsLoading"
        :guarantors-error="guarantorsError"
        :referral-sources="referralSources"
        id-prefix="edit"
        :disabled="isSubmitting"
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
        id-prefix="edit"
        :can-change-clinic="canChangeClinic"
        :cannot-change-reason="cannotChangeReason"
        :show-reason-field="true"
        :disabled="isSubmitting"
        @update-field="handleUpdateField"
        @clinic-change="handleClinicChange"
        @datetime-change="handleDateTimeChange"
        @retry-doctors="loadDoctorsForClinic(form.polyclinic_id, form.admission_datetime)"
      />

      <AdmissionFamilyIntegrationPanels
        :form="form"
        :errors="errors"
        id-prefix="edit"
        :disabled="isSubmitting"
        @update-field="handleUpdateField"
      />

      <BaseAlert v-if="submitError" tone="danger">
        {{ submitError }}
      </BaseAlert>

      <div class="flex flex-wrap items-center justify-end gap-3 rounded-xl border border-line bg-surface px-5 py-4">
        <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleCancel">
          <template #icon><X class="size-4" aria-hidden="true" /></template>
          Batal
        </BaseButton>

        <BaseButton
          type="submit"
          variant="primary"
          class="btn-update"
          :loading="isSubmitting"
          :disabled="isSubmitting"
        >
          <template #icon><Save class="size-4" aria-hidden="true" /></template>
          {{ isSubmitting ? 'Menyimpan...' : 'Update' }}
        </BaseButton>
      </div>
    </form>
  </div>
</template>
