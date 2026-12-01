<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import { useToast } from '@/composables/core/useToast'
import {
  classifyPatientApiError,
  formatQueueNumber,
} from '@/composables/registration/patient.helpers'
import { usePatientSearch } from '@/composables/registration/usePatientSearch'
import { usePatients } from '@/composables/registration/usePatients'
import { useGuarantorOptions } from '@/composables/shared/useGuarantorOptions'
import AdmissionPrintModal from '@/views/admission/components/AdmissionPrintModal.vue'
import PatientDetailModal from './components/PatientDetailModal.vue'
import RegistrationPatientListCard from './components/RegistrationPatientListCard.vue'
import RegistrationPatientSearchCard from './components/RegistrationPatientSearchCard.vue'
import RegistrationQueueCard from './components/RegistrationQueueCard.vue'
import SatuSehatKycModal from './components/SatuSehatKycModal.vue'

const router = useRouter()
const toast = useToast()

const {
  guarantors: masterGuarantors,
  loading: guarantorsLoading,
  error: guarantorsError,
  fetchGuarantors,
} = useGuarantorOptions()

const {
  keyword: patientKeyword,
  birthDate: patientBirthDate,
  results: patientResults,
  hasSearched: hasSearchedPatient,
  validationError: searchValidationError,
  error: searchError,
  loading: isSearchingPatient,
  meta: searchMeta,
  search: executePatientSearch,
  reset: resetPatientSearch,
} = usePatientSearch()

const {
  rows: patientTableList,
  meta: tableMeta,
  filters: tableFilters,
  loading: patientTableLoading,
  loadError: patientTableError,
  saving: isDeactivatingPatient,
  sort: patientTableSort,
  fetchList: loadPatientTable,
  setGuarantorFilter,
  resetListFilter,
  setPerPage,
  setPage,
  toggleSort,
  markConsentPrinted,
  hideRow,
  deactivatePatient,
  fetchPatientDetail,
} = usePatients()

const queueNumberIndex = ref(1)
const formattedQueueNumber = computed(() => formatQueueNumber(queueNumberIndex.value))

const isKycModalOpen = ref(false)
const isPatientDetailOpen = ref(false)
const patientInDetail = ref(null)

const patientToDelete = ref(null)
const isDeletePatientOpen = computed(() => Boolean(patientToDelete.value))

const activeAdmission = ref(null)
const isDeleteAdmissionOpen = computed(() => Boolean(activeAdmission.value))
const isPrintModalOpen = ref(false)
const printTargetAdmission = ref(null)
const printDocType = ref('No. Antrean')

async function handleSearchPatient(targetPage = 1) {
  const result = await executePatientSearch(targetPage)
  if (result.stale) return

  if (!result.ok) {
    if (result.reason === 'validation_error') {
      toast.error(result.message, result.title || 'Validasi Pencarian')
      return
    }
    toast.error(result.message, 'Gagal Mencari Data')
    return
  }

  if (searchMeta.total === 0) {
    toast.success(
      'Tidak ada data pasien yang cocok. Anda dapat mendaftarkan pasien baru.',
      'Data Tidak Ditemukan',
    )
  } else {
    toast.success(`Ditemukan ${searchMeta.total} data pasien terdaftar.`, 'Pencarian Berhasil')
  }
}

function handleNavigateRegisterNew() {
  router.push('/pendaftaran/baru')
}

function handleKycVerified(res) {
  toast.success(
    `NIK ${res.nik} berhasil terverifikasi (No. IHS Simulasi: ${res.ihs_number}).`,
    'SatuSehat KYC Terverifikasi',
  )
}

async function handleViewPatientDetail(patient) {
  if (!patient?.id) return
  try {
    patientInDetail.value = await fetchPatientDetail(patient.id)
    isPatientDetailOpen.value = true
  } catch (err) {
    toast.error(
      classifyPatientApiError(err, 'Gagal mengambil detail pasien dari server.'),
      'Gagal Memuat Detail Pasien',
    )
  }
}

async function handleAdmitPatient(item) {
  const patientId = item?.patient_id || item?.id
  if (!patientId) return

  let hasUnpaid = item.has_unpaid_bills
  let unpaidMsg = item.unpaid_billing_message

  if (hasUnpaid === undefined) {
    try {
      const patData = await fetchPatientDetail(patientId)
      hasUnpaid = Boolean(patData.has_unpaid_bills)
      unpaidMsg = patData.unpaid_billing_message
    } catch (err) {
      toast.error(
        classifyPatientApiError(err, 'Gagal memverifikasi status pasien dari server.'),
        'Gagal Memverifikasi Pasien',
      )
      return
    }
  }

  if (hasUnpaid) {
    toast.error(
      unpaidMsg ||
        'Pasien ini belum lunas pembayaran. Silahkan lakukan pembayaran di Billing. Atau silahkan hubungi petugas jika mengalami kesulitan.',
      'Admisi Dibatasi',
    )
    return
  }

  router.push({ path: '/admisi/baru', query: { patient_id: patientId } })
}

function handleAdmitFromSearch(patient) {
  isPatientDetailOpen.value = false
  handleAdmitPatient(patient)
}

function handleOpenEditPatient(patient) {
  if (!patient?.id) return
  router.push({
    name: 'registration.patient-edit',
    params: { id: patient.id },
  })
}

async function handleConfirmDeletePatient() {
  if (!patientToDelete.value || isDeactivatingPatient.value) return
  const target = patientToDelete.value
  const res = await deactivatePatient(target.id)
  if (!res.ok) {
    toast.error(res.error?.message || 'Gagal menonaktifkan data pasien.', 'Penghapusan Dibatasi')
    patientToDelete.value = null
    return
  }

  patientResults.value = patientResults.value.filter((p) => p.id !== target.id)
  const pName = target.name || 'Pasien'
  const pRm = target.medical_record_number || ''
  patientToDelete.value = null
  toast.success(
    res.data?.message || `Data pasien ${pName} (${pRm}) berhasil dinonaktifkan.`,
    'Pasien Dinonaktifkan',
  )
}

function handleCallQueue() {
  toast.success(
    `Nomor antrean ${formattedQueueNumber.value} sedang dipanggil ke Loket Pendaftaran (Simulasi).`,
    'Memanggil Antrean Pendaftaran',
  )
}

function handlePrevQueue() {
  if (queueNumberIndex.value <= 1) return
  queueNumberIndex.value -= 1
  toast.success(`Nomor antrean aktif diubah ke ${formattedQueueNumber.value}.`, 'Antrean Sebelumnya')
}

function handleNextQueue() {
  queueNumberIndex.value += 1
  toast.success(`Nomor antrean aktif diubah ke ${formattedQueueNumber.value}.`, 'Antrean Berikutnya')
}

function handleOpenEditAdmission(item) {
  const admissionId = item?.admission_id || item?.admission?.id
  if (!admissionId) {
    toast.error(
      `Pasien ${item?.patient_name || ''} belum memiliki riwayat admisi untuk diedit.`,
      'Admisi Belum Tersedia',
    )
    return
  }
  const query = { from: 'pendaftaran' }
  const visitId = item.visit_id || item.admission?.visit_id
  if (visitId) {
    query.visit_id = visitId
  }
  router.push({
    name: 'registration.admission-edit',
    params: { id: admissionId },
    query,
  })
}

function handleConfirmDeleteAdmission() {
  if (!activeAdmission.value) return
  const deletedName = activeAdmission.value.patient_name
  hideRow(activeAdmission.value.id)
  activeAdmission.value = null
  toast.success(
    `Data kunjungan admisi ${deletedName} telah dihapus dari daftar.`,
    'Admisi Dihapus',
  )
}

function handleOpenPrintDocument({ item, documentType }) {
  printTargetAdmission.value = item
  printDocType.value = documentType || 'No. Antrean'
  isPrintModalOpen.value = true

  const dt = String(documentType || '').toLowerCase()
  if (dt.includes('consent') || dt.includes('persetujuan')) {
    markConsentPrinted(item.id, item.admission_id)
  }
}

function handleConfirmPrint({ documentType, admission }) {
  isPrintModalOpen.value = false
  const dt = String(documentType || '').toLowerCase()
  if ((dt.includes('consent') || dt.includes('persetujuan')) && admission) {
    markConsentPrinted(admission.id, admission.admission_id)
  }
  toast.success(
    `Dokumen ${documentType} untuk ${admission?.patient_name || 'pasien'} (${admission?.medical_record_number || ''}) berhasil diproses cetak.`,
    'Cetak Dokumen Diproses',
  )
}

onMounted(() => {
  fetchGuarantors()
  loadPatientTable()
})
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Pendaftaran Pasien"
      description="Manajemen Data Pasien — Pencarian pasien, registrasi pasien baru, kontrol antrean, dan daftar pasien."
      :breadcrumbs="['Home', 'Data Pasien']"
    />

    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
      <RegistrationPatientSearchCard
        v-model:keyword="patientKeyword"
        v-model:birthDate="patientBirthDate"
        :results="patientResults"
        :has-searched="hasSearchedPatient"
        :loading="isSearchingPatient"
        :validation-error="searchValidationError"
        :error="searchError"
        :total-count="searchMeta.total"
        :current-page="searchMeta.page"
        :last-page="searchMeta.lastPage"
        :from="searchMeta.from"
        :to="searchMeta.to"
        @search="handleSearchPatient(1)"
        @retry="handleSearchPatient(searchMeta.page)"
        @page-change="handleSearchPatient"
        @reset="resetPatientSearch"
        @register-new="handleNavigateRegisterNew"
        @open-kyc="isKycModalOpen = true"
        @view-detail="handleViewPatientDetail"
        @edit-patient="handleOpenEditPatient"
        @delete-patient="patientToDelete = $event"
        @admit-patient="handleAdmitFromSearch"
      />

      <RegistrationQueueCard
        :queue-number="formattedQueueNumber"
        :can-prev="queueNumberIndex > 1"
        @call="handleCallQueue"
        @prev="handlePrevQueue"
        @next="handleNextQueue"
      />
    </div>

    <RegistrationPatientListCard
      :admissions="patientTableList"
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
      :sort-key="patientTableSort.key"
      :sort-direction="patientTableSort.direction"
      :loading="patientTableLoading"
      :error="patientTableError"
      @update:guarantor-filter="setGuarantorFilter"
      @update:per-page="setPerPage"
      @page-change="setPage"
      @sort="toggleSort"
      @admit-patient="handleAdmitPatient"
      @edit-admission="handleOpenEditAdmission"
      @delete-admission="activeAdmission = $event"
      @print-document="handleOpenPrintDocument"
      @reset-filter="resetListFilter"
      @retry="loadPatientTable"
      @retry-guarantors="fetchGuarantors"
    />

    <SatuSehatKycModal
      :is-open="isKycModalOpen"
      :initial-nik="patientKeyword"
      @close="isKycModalOpen = false"
      @verified="handleKycVerified"
    />

    <PatientDetailModal
      :is-open="isPatientDetailOpen"
      :patient="patientInDetail"
      @close="isPatientDetailOpen = false"
      @select="handleAdmitFromSearch"
    />

    <BaseConfirmDialog
      :open="isDeletePatientOpen"
      title="Konfirmasi Penonaktifan Pasien"
      :message="
        patientToDelete
          ? `Nonaktifkan data pasien ${patientToDelete.name} (${patientToDelete.medical_record_number})? Pasien yang dinonaktifkan tidak akan muncul pada pencarian aktif.`
          : ''
      "
      confirm-text="Nonaktifkan Pasien"
      tone="danger"
      :loading="isDeactivatingPatient"
      @close="!isDeactivatingPatient && (patientToDelete = null)"
      @confirm="handleConfirmDeletePatient"
    />

    <BaseConfirmDialog
      :open="isDeleteAdmissionOpen"
      title="Hapus Data Admisi?"
      :message="
        activeAdmission
          ? `Keluarkan data kunjungan admisi ${activeAdmission.patient_name} (${activeAdmission.queue_number}) dari daftar ini?`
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
