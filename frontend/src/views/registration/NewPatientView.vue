<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowLeft, RotateCcw, Save, UserPlus, X } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { useToast } from '@/composables/core/useToast'
import {
  PATIENT_CATEGORY_OPTIONS,
  buildPatientPayload,
  computeAgeYearsMonths,
  createEmptyPatientForm,
  isBpjsOrInsuranceGuarantor,
  loadEducationLookup,
  loadOccupationLookup,
  validatePatientForm,
} from '@/composables/registration/patient.helpers'
import { usePatients } from '@/composables/registration/usePatients'
import { useGuarantorOptions } from '@/composables/shared/useGuarantorOptions'
import lookupService from '@/services/core/lookup.service'
import { occupationsService } from '@/services/master-data/occupations.service'
import PatientEmergencyContactSection from './components/PatientEmergencyContactSection.vue'
import PatientIdentityFormSection from './components/PatientIdentityFormSection.vue'
import PatientMedicalGuarantorSection from './components/PatientMedicalGuarantorSection.vue'
import PatientSuccessModal from './components/PatientSuccessModal.vue'
import PatientWilayahField from './components/PatientWilayahField.vue'

const router = useRouter()
const toast = useToast()

const {
  loading: guarantorsLoading,
  error: guarantorsError,
  isEmpty: guarantorsEmpty,
  fetchGuarantors,
  ensureSavedOption,
} = useGuarantorOptions()

const { saving: isSubmitting, createPatientRecord } = usePatients()

const form = ref(createEmptyPatientForm('create'))
const errors = ref({})
const submitError = ref('')

const isFetchingIHS = ref(false)
const isSuccessModalOpen = ref(false)
const isCancelConfirmOpen = ref(false)
const registeredPatient = ref(null)

const educations = ref([])
const occupations = ref([])
const loadingEducations = ref(false)
const loadingOccupations = ref(false)

const wilayahSearchQuery = ref('')
const bpjsCheckError = ref('')

let ihsTimer = null
let redirectTimer = null

onBeforeUnmount(() => {
  clearTimeout(ihsTimer)
  clearTimeout(redirectTimer)
})

const guarantorOptions = computed(() =>
  ensureSavedOption(
    form.value.guarantor_id || form.value.guarantor
      ? { id: form.value.guarantor_id || null, name: form.value.guarantor || null }
      : null,
  ),
)

const selectedGuarantor = computed(
  () => guarantorOptions.value.find((g) => String(g.id) === String(form.value.guarantor_id)) || null,
)

const isSelfPaySelected = computed(() => Boolean(selectedGuarantor.value?.is_self_pay))
const isBpjsOrInsurance = computed(() => isBpjsOrInsuranceGuarantor(selectedGuarantor.value))
const computedAge = computed(() => computeAgeYearsMonths(form.value.birth_date))

watch(
  () => form.value.guarantor_id,
  () => {
    if (selectedGuarantor.value) {
      form.value.guarantor = selectedGuarantor.value.name
      if (selectedGuarantor.value.is_self_pay) {
        form.value.insurance_number = ''
        form.value.hak_kelas = ''
        bpjsCheckError.value = ''
      }
    } else if (!form.value.guarantor_id) {
      form.value.guarantor = ''
    }
    delete errors.value.guarantor_id
    delete errors.value.guarantor
  },
)

onMounted(async () => {
  fetchGuarantors()

  loadingEducations.value = true
  try {
    educations.value = await loadEducationLookup(lookupService)
  } catch {
    educations.value = []
  } finally {
    loadingEducations.value = false
  }

  loadingOccupations.value = true
  try {
    occupations.value = await loadOccupationLookup({ occupationsService, lookupService })
  } catch {
    occupations.value = []
  } finally {
    loadingOccupations.value = false
  }
})

function updateFormField(key, value) {
  form.value[key] = value
  if (errors.value[key]) {
    delete errors.value[key]
  }
  if (key === 'name' && errors.value.nama) delete errors.value.nama
}

function updateEmergencyField(key, value) {
  form.value.emergency_contact[key] = value
  const errKey = `emergency_contact_${key}`
  if (errors.value[errKey]) {
    delete errors.value[errKey]
  }
}

function handleEducationChange(educationId) {
  form.value.education_id = educationId
  const selected = educations.value.find((e) => String(e.id) === String(educationId))
  form.value.education = selected ? selected.name || selected.pendidikan : ''
  delete errors.value.education_id
}

function handleOccupationChange(occupationId) {
  form.value.occupation_id = occupationId
  const selected = occupations.value.find((o) => String(o.id) === String(occupationId))
  form.value.occupation = selected ? selected.name || selected.pekerjaan : ''
  delete errors.value.occupation_id
}

function handleWilayahSelect(selection) {
  form.value.region = selection.region
  form.value.village_id = selection.village_id
  form.value.district_id = selection.district_id
  form.value.regency_id = selection.regency_id
  form.value.province_id = selection.province_id
  wilayahSearchQuery.value = selection.region
  if (selection.postal_code) {
    form.value.postal_code = selection.postal_code
  }
  delete errors.value.region
  delete errors.value.village_id
  delete errors.value.district_id
  delete errors.value.regency_id
  delete errors.value.province_id
}

function handleWilayahClear({ keepQuery = false } = {}) {
  form.value.region = ''
  form.value.village_id = ''
  form.value.district_id = ''
  form.value.regency_id = ''
  form.value.province_id = ''
  if (!keepQuery) {
    wilayahSearchQuery.value = ''
  }
  delete errors.value.region
  delete errors.value.village_id
  delete errors.value.district_id
  delete errors.value.regency_id
  delete errors.value.province_id
}

function handleCheckBpjs() {
  const card = form.value.insurance_number ? form.value.insurance_number.trim() : ''
  if (!card || card.length < 8) {
    bpjsCheckError.value = 'No.Kartu Tidak Sesuai'
    return
  }
  bpjsCheckError.value = ''
  if (!form.value.hak_kelas) {
    form.value.hak_kelas = 'Kelas 1'
  }
  delete errors.value.hak_kelas
}

function fetchIHS() {
  if (!form.value.nik || form.value.nik.length < 16) {
    toast.error(
      'Masukkan 16 digit NIK terlebih dahulu untuk menarik No. IHS SatuSehat.',
      'NIK Belum Lengkap',
    )
    return
  }

  isFetchingIHS.value = true
  clearTimeout(ihsTimer)
  ihsTimer = setTimeout(() => {
    isFetchingIHS.value = false
    toast.error(
      'Koneksi SATUSEHAT belum dikonfigurasi pada environment ini. Silakan masukkan No. IHS secara manual jika sudah tersedia.',
      'Layanan SATUSEHAT Kemenkes',
    )
  }, 400)
}

function handleReset() {
  clearTimeout(redirectTimer)
  form.value = createEmptyPatientForm('create')
  wilayahSearchQuery.value = ''
  bpjsCheckError.value = ''
  errors.value = {}
  submitError.value = ''
}

async function handleSubmit() {
  if (isSubmitting.value) return

  const check = validatePatientForm(form.value, {
    mode: 'create',
    isBpjsOrInsurance: isBpjsOrInsurance.value,
  })
  if (!check.valid) {
    errors.value = check.errors
    submitError.value = 'Periksa field bertanda bintang (*) yang belum terisi dengan benar.'
    toast.error(submitError.value, 'Validasi Belum Lengkap')
    return
  }

  errors.value = {}
  submitError.value = ''

  const payload = buildPatientPayload(form.value, {
    mode: 'create',
    educations: educations.value,
    occupations: occupations.value,
    selectedGuarantor: selectedGuarantor.value,
    isSelfPaySelected: isSelfPaySelected.value,
    isBpjsOrInsurance: isBpjsOrInsurance.value,
  })

  const result = await createPatientRecord(payload)
  if (!result.ok) {
    if (result.inFlight) return
    const errInfo = result.error || {}
    errors.value = errInfo.fieldErrors || {}
    submitError.value = errInfo.message || 'Gagal menyimpan data pasien.'
    const toastTitle = errInfo.isValidation
      ? 'Validasi Gagal'
      : errInfo.status === 401 || errInfo.status === 403
        ? 'Akses Ditolak'
        : !errInfo.status
          ? 'Koneksi Jaringan Bermasalah'
          : 'Gagal Menyimpan Data Pasien'
    toast.error(submitError.value, toastTitle)
    return
  }

  registeredPatient.value = result.data
  isSuccessModalOpen.value = true
  toast.success(
    'Registrasi berhasil. Silahkan admisi pasien, pilih jenis visit dan poliklinik yang tersedia',
    'Notifications',
  )

  const targetPatientId = result.data.id
  clearTimeout(redirectTimer)
  redirectTimer = setTimeout(() => {
    router.push({
      path: '/admisi/baru',
      query: { patient_id: targetPatientId },
    })
  }, 500)
}

function handleBatal() {
  if (form.value.nik || form.value.name) {
    isCancelConfirmOpen.value = true
    return
  }
  router.push('/pendaftaran')
}

function confirmBatal() {
  isCancelConfirmOpen.value = false
  router.push('/pendaftaran')
}

function navigateToAdmission() {
  clearTimeout(redirectTimer)
  isSuccessModalOpen.value = false
  const patId = registeredPatient.value?.id
  if (patId) {
    router.push({ path: '/admisi/baru', query: { patient_id: patId } })
  } else {
    router.push('/admisi/baru')
  }
}

function registerAnother() {
  clearTimeout(redirectTimer)
  isSuccessModalOpen.value = false
  handleReset()
  toast.success('Formulir telah dikosongkan untuk pendaftaran pasien berikutnya.', 'Form Siap')
}

function goSearchFromSuccess() {
  clearTimeout(redirectTimer)
  isSuccessModalOpen.value = false
  router.push('/pendaftaran')
}
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Pendaftaran Pasien Baru"
      description="Manajemen Data Pasien — Formulir pendaftaran rekam medis dan kelengkapan data sosial pasien baru"
      :breadcrumbs="['Home', 'Data Pasien', 'Pendaftaran Pasien Baru']"
    >
      <template #actions>
        <BaseButton variant="secondary" @click="handleBatal">
          <template #icon><ArrowLeft class="size-4" aria-hidden="true" /></template>
          Kembali ke Pencarian
        </BaseButton>
      </template>
    </BasePageHeader>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-4">
        <div class="flex items-center gap-3">
          <div
            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
            aria-hidden="true"
          >
            <UserPlus class="size-5" />
          </div>
          <div>
            <h2 class="text-base font-bold text-fg">FORM TAMBAH</h2>
            <p class="text-xs text-fg-muted">
              Lengkapi formulir registrasi data sosial, kependudukan, penjamin dan kontak darurat pasien
            </p>
          </div>
        </div>
        <span class="text-xs font-medium text-fg-muted">
          <span class="font-bold text-danger">*</span> Wajib diisi
        </span>
      </header>

      <form autocomplete="off" class="flex flex-col" @submit.prevent="handleSubmit">
        <div v-if="submitError" class="px-6 pt-5">
          <BaseAlert tone="danger">{{ submitError }}</BaseAlert>
        </div>

        <div class="grid grid-cols-1 gap-8 p-6 lg:grid-cols-2">
          <PatientIdentityFormSection
            mode="create"
            :form="form"
            :errors="errors"
            :educations="educations"
            :loading-educations="loadingEducations"
            :computed-age="computedAge"
            :is-fetching-i-h-s="isFetchingIHS"
            :disabled="isSubmitting"
            @update-field="updateFormField"
            @education-change="handleEducationChange"
            @refresh-ihs="fetchIHS"
          >
            <template #region>
              <PatientWilayahField
                :query="wilayahSearchQuery"
                :selected-region="form.region"
                :has-selected-village="Boolean(form.village_id)"
                :error="errors.region || errors.village_id || errors.district_id || errors.regency_id || errors.province_id"
                :disabled="isSubmitting"
                @update:query="wilayahSearchQuery = $event"
                @select="handleWilayahSelect"
                @clear="handleWilayahClear"
              />
            </template>
          </PatientIdentityFormSection>

          <div class="flex flex-col gap-6">
            <PatientMedicalGuarantorSection
              mode="create"
              :form="form"
              :errors="errors"
              :occupations="occupations"
              :loading-occupations="loadingOccupations"
              :guarantor-options="guarantorOptions"
              :guarantors-loading="guarantorsLoading"
              :guarantors-error="guarantorsError"
              :guarantors-empty="guarantorsEmpty"
              :is-self-pay-selected="isSelfPaySelected"
              :is-bpjs-or-insurance="isBpjsOrInsurance"
              :bpjs-check-error="bpjsCheckError"
              :disabled="isSubmitting"
              @update-field="updateFormField"
              @occupation-change="handleOccupationChange"
              @guarantor-change="updateFormField('guarantor_id', $event)"
              @retry-guarantors="fetchGuarantors()"
              @check-bpjs="handleCheckBpjs"
              @clear-bpjs-error="bpjsCheckError = ''"
            />

            <PatientEmergencyContactSection
              relationship-mode="select"
              :emergency-contact="form.emergency_contact"
              :errors="errors"
              :disabled="isSubmitting"
              @update-emergency-field="updateEmergencyField"
            />
          </div>
        </div>

        <footer class="flex flex-wrap items-center justify-between gap-4 border-t border-line bg-canvas px-6 py-4">
          <div class="flex flex-wrap items-center gap-2">
            <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleBatal">
              <template #icon><X class="size-4" aria-hidden="true" /></template>
              Batal
            </BaseButton>
            <BaseButton variant="ghost" :disabled="isSubmitting" @click="handleReset">
              <template #icon><RotateCcw class="size-4" aria-hidden="true" /></template>
              Reset
            </BaseButton>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <select
              v-model="form.patient_category"
              aria-label="Kategori Pasien"
              :disabled="isSubmitting"
              :class="[fieldControlClass(), 'w-auto']"
            >
              <option v-for="cat in PATIENT_CATEGORY_OPTIONS" :key="cat" :value="cat">
                {{ cat }}
              </option>
            </select>

            <BaseButton type="submit" variant="primary" :loading="isSubmitting">
              <template #icon><Save class="size-4" aria-hidden="true" /></template>
              {{ isSubmitting ? 'Menyimpan...' : 'Simpan' }}
            </BaseButton>
          </div>
        </footer>
      </form>
    </section>

    <PatientSuccessModal
      :open="isSuccessModalOpen"
      :patient="registeredPatient"
      @close="isSuccessModalOpen = false"
      @go-admission="navigateToAdmission"
      @register-another="registerAnother"
      @go-search="goSearchFromSuccess"
    />

    <BaseConfirmDialog
      :open="isCancelConfirmOpen"
      title="Batalkan Pengisian Data?"
      message="Perubahan data pasien yang belum disimpan akan hilang jika Anda kembali ke halaman pencarian."
      confirm-text="Ya, Batalkan"
      tone="danger"
      @close="isCancelConfirmOpen = false"
      @confirm="confirmBatal"
    />
  </div>
</template>
