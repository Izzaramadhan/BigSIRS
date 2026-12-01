<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Plus } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import { useToast } from '@/composables/core/useToast'
import {
  extractUnpaidBillingInfo,
  filterRawatJalanPolyclinics,
  generateAdmissionIdempotencyKey,
} from '@/composables/admission/admission.helpers'
import { useAdmissions } from '@/composables/admission/useAdmissions'
import { extractLookupArray } from '@/composables/logistics/logisticsCrud.helpers'
import { extractValidPatientDetail } from '@/composables/registration/patient.helpers'
import { usePatientSearch } from '@/composables/registration/usePatientSearch'
import { useGuarantorOptions } from '@/composables/shared/useGuarantorOptions'
import lookupService from '@/services/core/lookup.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import patientService from '@/services/registration/patient.service'
import PatientDetailModal from '@/views/registration/components/PatientDetailModal.vue'
import AdmissionNewModal from './components/AdmissionNewModal.vue'
import AdmissionOldPatientSearchCard from './components/AdmissionOldPatientSearchCard.vue'
import AdmissionPatientListCard from './components/AdmissionPatientListCard.vue'
import AdmissionPrintModal from './components/AdmissionPrintModal.vue'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const {
  guarantors: masterGuarantors,
  loading: guarantorsLoading,
  error: guarantorsError,
  fetchGuarantors,
} = useGuarantorOptions()

const {
  keyword: oldPatientKeyword,
  birthDate: oldPatientBirthDate,
  results: oldPatientResults,
  hasSearched: hasSearchedOldPatient,
  validationError: oldPatientValidationError,
  error: oldPatientSearchError,
  loading: isSearchingOldPatient,
  meta: oldPatientMeta,
  search: executeOldPatientSearch,
  setPerPage: setOldPatientPerPage,
  reset: resetOldPatientSearch,
} = usePatientSearch({ perPage: 20 })

const {
  rows: admissionList,
  meta: tableMeta,
  filters: tableFilters,
  loading: admissionTableLoading,
  loadError: admissionTableError,
  saving: isSubmittingNew,
  sort: admissionTableSort,
  fetchList: loadAdmissions,
  setGuarantorFilter,
  resetListFilter,
  setPerPage,
  setPage,
  toggleSort,
  markConsentPrinted,
  hideRow,
  createAdmissionRecord,
} = useAdmissions()

const masterPolyclinics = ref([])
const masterDoctors = ref([])
const isNewModalOpen = ref(false)
const activeOldPatient = ref(null)
const modalFieldErrors = ref({})
const modalServerError = ref('')

const isPatientDetailOpen = ref(false)
const patientInDetail = ref(null)

const activeAdmission = ref(null)
const isDeleteDialogOpen = computed(() => Boolean(activeAdmission.value))
const isPrintModalOpen = ref(false)
const printTargetAdmission = ref(null)
const printDocType = ref('Tracer Rekam Medis')

const nextQueueNumber = computed(() => {
  const num = (tableMeta.total || 0) + 1
  return `A-${String(num).padStart(3, '0')}`
})

async function ensureModalLookups() {
  if (masterPolyclinics.value.length === 0) {
    try {
      const polyRes = await polyclinicService.getPolyclinics({ is_active: true, per_page: 100 })
      const raw = polyRes?.data?.data ?? polyRes?.data ?? polyRes ?? []
      masterPolyclinics.value = filterRawatJalanPolyclinics(Array.isArray(raw) ? raw : [])
    } catch {
      masterPolyclinics.value = []
    }
  }

  if (masterDoctors.value.length === 0) {
    try {
      const docRes = await lookupService.getDoctors({ is_active: true, per_page: 100 })
      masterDoctors.value = extractLookupArray(docRes)
    } catch {
      masterDoctors.value = []
    }
  }
}

async function handleSearchOldPatient(targetPage = 1) {
  const res = await executeOldPatientSearch(targetPage)
  if (res.stale) return

  if (!res.ok) {
    toast.error(res.message, res.title || 'Gagal Mencari Pasien')
    return
  }

  if (oldPatientMeta.total === 0) {
    toast.success(
      'Tidak ada data pasien yang cocok. Anda dapat mendaftarkan pasien baru.',
      'Data Tidak Ditemukan',
    )
  } else {
    toast.success(`Ditemukan ${oldPatientMeta.total} data pasien terdaftar.`, 'Pencarian Berhasil')
  }
}

async function handleSelectOldPatient(patient) {
  isPatientDetailOpen.value = false
  let targetPatient = patient

  try {
    const detailRes = await patientService.get(patient.id)
    targetPatient = extractValidPatientDetail(detailRes)
  } catch {
    // Gunakan ringkasan hasil pencarian jika detail tambahan belum dimuat
  }

  const unpaid = extractUnpaidBillingInfo(targetPatient)
  if (unpaid.blocked) {
    toast.error(unpaid.message, 'Tagihan Belum Lunas')
    return
  }

  activeOldPatient.value = targetPatient
  modalFieldErrors.value = {}
  modalServerError.value = ''
  await ensureModalLookups()
  isNewModalOpen.value = true
}

function handleViewOldPatientDetail(patient) {
  patientInDetail.value = patient
  isPatientDetailOpen.value = true
}

async function handleOpenNewAdmission() {
  activeOldPatient.value = null
  modalFieldErrors.value = {}
  modalServerError.value = ''
  await ensureModalLookups()
  isNewModalOpen.value = true
}

function handleRegisterNewPatient() {
  router.push('/pendaftaran/pasien/baru?from=admisi')
}

async function handleSubmitNewAdmission(formData) {
  modalFieldErrors.value = {}
  modalServerError.value = ''

  const selectedPolyObj = masterPolyclinics.value.find(
    (p) => p.name === formData.polyclinic || String(p.id) === String(formData.polyclinic),
  )
  const selectedDocObj = masterDoctors.value.find(
    (d) => d.name === formData.doctor || String(d.id) === String(formData.doctor),
  )

  const payload = {
    patient_id: formData.patient_id || activeOldPatient.value?.id,
    polyclinic_id: selectedPolyObj?.id ?? formData.polyclinic,
    doctor_id: selectedDocObj?.id ?? formData.doctor,
    guarantor_id: formData.guarantor_id,
    insurance_number: formData.insurance_number || null,
    notes: formData.notes || null,
    visit_type: 'rawat-jalan',
    idempotency_key: generateAdmissionIdempotencyKey(),
  }

  const res = await createAdmissionRecord(payload, { refresh: true })
  if (!res.ok) {
    modalFieldErrors.value = res.error.fieldErrors || {}
    modalServerError.value = res.error.message
    toast.error(
      res.error.message,
      res.error.isValidation ? 'Validasi Gagal' : 'Gagal Mendaftarkan Admisi',
    )
    return
  }

  isNewModalOpen.value = false
  activeOldPatient.value = null

  if (res.refreshFailed) {
    toast.success(
      `Admisi untuk ${formData.patient_name || 'pasien'} tersimpan, namun daftar perlu dimuat ulang.`,
      'Admisi Terdaftar',
    )
    return
  }

  toast.success(
    `Admisi untuk ${formData.patient_name || 'pasien'} (${formData.polyclinic}) berhasil didaftarkan.`,
    'Admisi Berhasil Didaftarkan',
  )
}

function handleOpenEditAdmission(item) {
  const query = item.visit_id ? { visit_id: item.visit_id } : {}
  router.push({ name: 'admission.edit', params: { id: item.id }, query })
}

function handleConfirmDeleteAdmission() {
  if (!activeAdmission.value) return
  const deletedName = activeAdmission.value.patient_name
  hideRow(activeAdmission.value.id)
  activeAdmission.value = null
  toast.success(`Data admisi ${deletedName} telah dihapus dari daftar.`, 'Admisi Dihapus')
}

function handleOpenPrintDocument({ item, documentType }) {
  printTargetAdmission.value = item
  printDocType.value = documentType || 'Tracer Rekam Medis'
  isPrintModalOpen.value = true

  const dt = String(documentType || '').toLowerCase()
  if (dt.includes('consent') || dt.includes('persetujuan')) {
    markConsentPrinted(item.id, item.patient_id)
  }
}

function handleConfirmPrint({ documentType, admission }) {
  isPrintModalOpen.value = false
  const dt = String(documentType || '').toLowerCase()
  if ((dt.includes('consent') || dt.includes('persetujuan')) && admission) {
    markConsentPrinted(admission.id, admission.patient_id)
  }
  toast.success(
    `Dokumen ${documentType} untuk ${admission?.patient_name || 'pasien'} berhasil dicetak.`,
    'Cetak Dokumen Diproses',
  )
}

async function handleQueryPatientHandoff() {
  const patientId = route.query.patient_id
  if (!patientId) return

  const numericId = Number(patientId)
  if (!Number.isInteger(numericId) || numericId <= 0) {
    toast.error('Parameter pasien untuk admisi tidak valid.', 'Parameter Tidak Valid')
    return
  }

  try {
    const res = await patientService.get(numericId)
    const foundPatient = extractValidPatientDetail(res)
    const unpaid = extractUnpaidBillingInfo(foundPatient)
    if (unpaid.blocked) {
      toast.error(unpaid.message, 'Tagihan Belum Lunas')
      return
    }
    activeOldPatient.value = foundPatient
    await ensureModalLookups()
    isNewModalOpen.value = true
  } catch {
    toast.error('Pasien dari rujukan pendaftaran tidak ditemukan.', 'Pasien Tidak Ditemukan')
  }
}

watch(() => route.query.patient_id, (newId) => {
  if (newId) handleQueryPatientHandoff()
})

onMounted(() => {
  fetchGuarantors()
  loadAdmissions()
  if (route.query.patient_id) {
    handleQueryPatientHandoff()
  }
})
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Admisi Rawat Jalan"
      description="Pencarian pasien lama, pendaftaran kunjungan poliklinik, dan pengelolaan daftar pasien admisi."
      :breadcrumbs="['Home', 'Admisi Rawat Jalan']"
    >
      <template #actions>
        <BaseButton variant="primary" @click="handleOpenNewAdmission">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Admisi Baru
        </BaseButton>
      </template>
    </BasePageHeader>

    <AdmissionOldPatientSearchCard
      v-model:keyword="oldPatientKeyword"
      v-model:birthDate="oldPatientBirthDate"
      :results="oldPatientResults"
      :has-searched="hasSearchedOldPatient"
      :loading="isSearchingOldPatient"
      :validation-error="oldPatientValidationError"
      :error="oldPatientSearchError"
      :total-count="oldPatientMeta.total"
      :current-page="oldPatientMeta.page"
      :last-page="oldPatientMeta.lastPage"
      :per-page="oldPatientMeta.perPage"
      :from="oldPatientMeta.from"
      :to="oldPatientMeta.to"
      @search="handleSearchOldPatient(1)"
      @retry="handleSearchOldPatient(oldPatientMeta.page)"
      @page-change="handleSearchOldPatient"
      @update:per-page="setOldPatientPerPage"
      @reset="resetOldPatientSearch"
      @select-patient="handleSelectOldPatient"
      @view-detail="handleViewOldPatientDetail"
      @register-new="handleRegisterNewPatient"
    />

    <AdmissionPatientListCard
      :admissions="admissionList"
      :total-count="tableMeta.total"
      :current-page="tableMeta.page"
      :last-page="tableMeta.lastPage"
      :per-page="tableMeta.perPage"
      :from="tableMeta.from"
      :to="tableMeta.to"
      :guarantor-filter="tableFilters.guarantor"
      :guarantors="masterGuarantors"
      :guarantors-loading="guarantorsLoading"
      :guarantors-error="guarantorsError"
      :sort-key="admissionTableSort.key"
      :sort-direction="admissionTableSort.direction"
      :loading="admissionTableLoading"
      :error="admissionTableError"
      @update:guarantor-filter="setGuarantorFilter"
      @update:per-page="setPerPage"
      @page-change="setPage"
      @sort="toggleSort"
      @edit-admission="handleOpenEditAdmission"
      @delete-admission="activeAdmission = $event"
      @print-document="handleOpenPrintDocument"
      @reset-filter="resetListFilter"
      @retry="loadAdmissions"
      @retry-guarantors="fetchGuarantors"
    />

    <AdmissionNewModal
      :is-open="isNewModalOpen"
      :polyclinics="masterPolyclinics"
      :doctors="masterDoctors"
      :guarantors="masterGuarantors"
      :next-queue-number="nextQueueNumber"
      :patient="activeOldPatient"
      :submitting="isSubmittingNew"
      :field-errors="modalFieldErrors"
      :server-error="modalServerError"
      @close="isNewModalOpen = false"
      @submit="handleSubmitNewAdmission"
    />

    <PatientDetailModal
      :is-open="isPatientDetailOpen"
      :patient="patientInDetail"
      @close="isPatientDetailOpen = false"
      @select="handleSelectOldPatient"
    />

    <BaseConfirmDialog
      :open="isDeleteDialogOpen"
      title="Hapus Data Admisi?"
      :message="
        activeAdmission
          ? `Keluarkan kunjungan admisi ${activeAdmission.patient_name} (${activeAdmission.queue_number}) dari daftar ini?`
          : ''
      "
      confirm-text="Ya, Hapus Admisi"
      tone="danger"
      @close="activeAdmission = null"
      @confirm="handleConfirmDeleteAdmission"
    />

    <AdmissionPrintModal
      :is-open="isPrintModalOpen"
      :admission="printTargetAdmission"
      :document-type="printDocType"
      @close="isPrintModalOpen = false"
      @confirm-print="handleConfirmPrint"
    />
  </div>
</template>
