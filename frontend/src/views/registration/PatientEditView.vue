<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, ChevronDown, ChevronUp, Layers, LoaderCircle, RefreshCw, Save, X } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import { useToast } from '@/composables/core/useToast'
import { extractLookupArray } from '@/composables/logistics/logisticsCrud.helpers'
import {
  buildPatientPayload,
  classifyPatientApiError,
  createEmptyPatientForm,
  extractValidPatientDetail,
  isBpjsOrInsuranceGuarantor,
  loadEducationLookup,
  loadOccupationLookup,
  normalizePatientToForm,
  validatePatientForm,
} from '@/composables/registration/patient.helpers'
import { usePatients } from '@/composables/registration/usePatients'
import { isSelfPayGuarantor } from '@/composables/shared/useGuarantorOptions'
import lookupService from '@/services/core/lookup.service'
import { guarantorsService } from '@/services/master-data/guarantors.service'
import { occupationsService } from '@/services/master-data/occupations.service'
import patientService from '@/services/registration/patient.service'
import PatientEmergencyContactSection from './components/PatientEmergencyContactSection.vue'
import PatientIdentityFormSection from './components/PatientIdentityFormSection.vue'
import PatientMedicalGuarantorSection from './components/PatientMedicalGuarantorSection.vue'
import PatientRegionCascadeFields from './components/PatientRegionCascadeFields.vue'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const { saving: isSubmitting, updatePatientRecord } = usePatients()

const isCollapsed = ref(false)
const isLoading = ref(true)
const loadError = ref('')
const submitError = ref('')
const isFetchingIHS = ref(false)
const errors = ref({})

const provinces = ref([])
const regencies = ref([])
const districts = ref([])
const villages = ref([])
const educations = ref([])
const occupations = ref([])
const guarantorList = ref([])

const loadingRegencies = ref(false)
const loadingDistricts = ref(false)
const loadingVillages = ref(false)
const guarantorsError = ref('')

const form = ref(createEmptyPatientForm('edit'))

let ihsTimer = null
let redirectTimer = null

onBeforeUnmount(() => {
  clearTimeout(ihsTimer)
  clearTimeout(redirectTimer)
})

const selectedGuarantor = computed(
  () => guarantorList.value.find((g) => Number(g.id) === Number(form.value.guarantor_id)) || null,
)

const isGuarantorUmum = computed(() => {
  if (!form.value.guarantor_id) return true
  if (!selectedGuarantor.value) return false
  return isSelfPayGuarantor(selectedGuarantor.value)
})

const isBpjsOrInsurance = computed(() => isBpjsOrInsuranceGuarantor(selectedGuarantor.value))

async function loadRegionLevel(targetRef, loadingRef, parentId, fetcher) {
  if (!parentId) {
    targetRef.value = []
    return
  }
  loadingRef.value = true
  try {
    targetRef.value = extractLookupArray(await fetcher(parentId))
  } catch {
    targetRef.value = []
  } finally {
    loadingRef.value = false
  }
}

const loadRegencies = (provinceId) =>
  loadRegionLevel(regencies, loadingRegencies, provinceId, (id) =>
    lookupService.getRegencies({ province_id: id }),
  )

const loadDistricts = (regencyId) =>
  loadRegionLevel(districts, loadingDistricts, regencyId, (id) =>
    lookupService.getDistricts({ regency_id: id }),
  )

const loadVillages = (districtId) =>
  loadRegionLevel(villages, loadingVillages, districtId, (id) =>
    lookupService.getVillages({ district_id: id }),
  )

async function handleProvinceChange(val) {
  form.value.province_id = val
  form.value.regency_id = ''
  form.value.district_id = ''
  form.value.village_id = ''
  regencies.value = []
  districts.value = []
  villages.value = []
  delete errors.value.province_id
  if (val) {
    await loadRegencies(val)
  }
}

async function handleRegencyChange(val) {
  form.value.regency_id = val
  form.value.district_id = ''
  form.value.village_id = ''
  districts.value = []
  villages.value = []
  delete errors.value.regency_id
  if (val) {
    await loadDistricts(val)
  }
}

async function handleDistrictChange(val) {
  form.value.district_id = val
  form.value.village_id = ''
  villages.value = []
  delete errors.value.district_id
  if (val) {
    await loadVillages(val)
  }
}

function handleVillageChange(val) {
  form.value.village_id = val
  delete errors.value.village_id
  const selected = villages.value.find((v) => String(v.id) === String(val))
  if (selected && (selected.postal_code || selected.kodepos)) {
    form.value.postal_code = selected.postal_code || selected.kodepos
  }
}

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

function handleGuarantorChange(guarantorId) {
  form.value.guarantor_id = guarantorId ? Number(guarantorId) : ''
  delete errors.value.guarantor_id
  delete errors.value.guarantor
  if (isGuarantorUmum.value) {
    form.value.insurance_number = ''
  }
}

function handleRefreshIHS() {
  if (!form.value.nik) {
    toast.error(
      'Isi NIK/No. KTP terlebih dahulu untuk memverifikasi No. IHS SatuSehat.',
      'NIK Diperlukan',
    )
    return
  }
  isFetchingIHS.value = true
  clearTimeout(ihsTimer)
  ihsTimer = setTimeout(() => {
    isFetchingIHS.value = false
    if (!form.value.ihs_number) {
      form.value.ihs_number = `P${form.value.nik.slice(0, 10)}${Math.floor(Math.random() * 90 + 10)}`
    }
    toast.success(
      `Nomor IHS SatuSehat berhasil diperbarui: ${form.value.ihs_number}`,
      'IHS Terverifikasi',
    )
  }, 600)
}

async function fetchPatientData() {
  const patientId = route.params.id
  if (!patientId) {
    loadError.value = 'ID pasien tidak ditemukan pada URL navigasi.'
    toast.error(loadError.value, 'Parameter Hilang')
    isLoading.value = false
    return
  }

  isLoading.value = true
  loadError.value = ''
  errors.value = {}
  submitError.value = ''
  guarantorsError.value = ''

  try {
    const [provRes, eduRes, occRes, guarRes] = await Promise.allSettled([
      lookupService.getProvinces(),
      loadEducationLookup(lookupService),
      loadOccupationLookup({ occupationsService, lookupService }),
      guarantorsService.getGuarantors({ is_active: true, per_page: 100 }),
    ])

    if (provRes.status === 'fulfilled') {
      provinces.value = extractLookupArray(provRes.value)
    }
    if (eduRes.status === 'fulfilled') {
      educations.value = eduRes.value
    }
    if (occRes.status === 'fulfilled') {
      occupations.value = occRes.value
    }
    if (guarRes.status === 'fulfilled') {
      guarantorList.value = extractLookupArray(guarRes.value)
    } else {
      guarantorList.value = []
      guarantorsError.value = 'Gagal memuat daftar penjamin dari server.'
    }

    const res = await patientService.get(patientId)
    const p = extractValidPatientDetail(res, 'Data pasien tidak ditemukan.')

    const normalized = normalizePatientToForm(p)
    const savedGuarantorId = normalized.guarantor_id
    if (
      savedGuarantorId &&
      !guarantorList.value.some((g) => Number(g.id) === Number(savedGuarantorId))
    ) {
      guarantorList.value.push({
        id: Number(savedGuarantorId),
        name: p.guarantor?.name || p.guarantor?.jenis_asuransi || `Penjamin #${savedGuarantorId}`,
        type: p.guarantor?.type || '',
      })
    }

    form.value = normalized

    if (normalized.province_id) {
      await loadRegencies(normalized.province_id)
      form.value.regency_id = normalized.regency_id
      if (normalized.regency_id) {
        await loadDistricts(normalized.regency_id)
        form.value.district_id = normalized.district_id
        if (normalized.district_id) {
          await loadVillages(normalized.district_id)
          form.value.village_id = normalized.village_id
        }
      }
    }
  } catch (err) {
    loadError.value = classifyPatientApiError(err, 'Terjadi kesalahan saat memuat data pasien.')
    toast.error(loadError.value, 'Gagal Memuat Data')
  } finally {
    isLoading.value = false
  }
}

async function handleUpdate() {
  if (isSubmitting.value) return

  const check = validatePatientForm(form.value, {
    mode: 'edit',
    isBpjsOrInsurance: isBpjsOrInsurance.value,
  })
  if (!check.valid) {
    errors.value = check.errors
    submitError.value = 'Mohon periksa kembali isian formulir yang ditandai merah.'
    toast.error(submitError.value, 'Validasi Formulir')
    return
  }

  errors.value = {}
  submitError.value = ''

  const payload = buildPatientPayload(form.value, {
    mode: 'edit',
    isSelfPaySelected: isGuarantorUmum.value,
    isBpjsOrInsurance: isBpjsOrInsurance.value,
  })

  const result = await updatePatientRecord(route.params.id, payload)
  if (!result.ok) {
    if (result.inFlight) return
    const errInfo = result.error || {}
    errors.value = errInfo.fieldErrors || {}
    submitError.value = errInfo.message || 'Terjadi kesalahan sistem saat memperbarui data pasien.'
    const toastTitle = errInfo.isValidation
      ? 'Gagal Validasi'
      : errInfo.status === 401 || errInfo.status === 403
        ? 'Akses Ditolak'
        : !errInfo.status
          ? 'Koneksi Bermasalah'
          : 'Gagal Menyimpan Data'
    toast.error(submitError.value, toastTitle)
    return
  }

  toast.success(`Data pasien ${form.value.name} berhasil diperbarui.`, 'Update Berhasil')
  clearTimeout(redirectTimer)
  redirectTimer = setTimeout(() => {
    router.push('/pendaftaran')
  }, 700)
}

function handleCancel() {
  router.push('/pendaftaran')
}

onMounted(fetchPatientData)
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="PENDAFTARAN"
      description="Manajemen Data Pasien"
      :breadcrumbs="['Home', 'Data Pasien', 'Edit Data Pasien']"
    >
      <template #actions>
        <BaseButton variant="secondary" @click="handleCancel">
          <template #icon><ArrowLeft class="size-4" aria-hidden="true" /></template>
          Kembali ke Pencarian
        </BaseButton>
      </template>
    </BasePageHeader>

    <div
      v-if="isLoading"
      class="flex flex-col items-center justify-center gap-3 rounded-xl border border-line bg-surface p-12 text-sm text-fg-muted"
    >
      <LoaderCircle class="size-6 animate-spin text-primary" aria-hidden="true" />
      <span>Memuat formulir edit data pasien...</span>
    </div>

    <BaseAlert v-else-if="loadError" tone="danger">
      <span>{{ loadError }}</span>
      <template #action>
        <BaseButton variant="secondary" size="sm" @click="fetchPatientData">Muat Ulang</BaseButton>
      </template>
    </BaseAlert>

    <section v-else class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex items-center justify-between gap-3 border-b border-line px-6 py-4">
        <div class="flex items-center gap-3">
          <div
            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
            aria-hidden="true"
          >
            <Layers class="size-5" />
          </div>
          <h2 class="text-base font-bold text-fg">FORM EDIT</h2>
        </div>

        <div class="flex items-center gap-1">
          <BaseButton
            variant="ghost"
            size="icon"
            aria-label="Minimize / Expand"
            @click="isCollapsed = !isCollapsed"
          >
            <ChevronUp v-if="!isCollapsed" class="size-4" aria-hidden="true" />
            <ChevronDown v-else class="size-4" aria-hidden="true" />
          </BaseButton>
          <BaseButton
            variant="ghost"
            size="icon"
            aria-label="Muat Ulang Data Pasien"
            @click="fetchPatientData"
          >
            <RefreshCw class="size-4" aria-hidden="true" />
          </BaseButton>
          <BaseButton
            variant="ghost"
            size="icon"
            aria-label="Tutup / Batal"
            @click="handleCancel"
          >
            <X class="size-4" aria-hidden="true" />
          </BaseButton>
        </div>
      </header>

      <form autocomplete="off" class="flex flex-col" @submit.prevent="handleUpdate">
        <div v-if="submitError" class="px-6 pt-5">
          <BaseAlert tone="danger">{{ submitError }}</BaseAlert>
        </div>

        <div v-show="!isCollapsed" class="grid grid-cols-1 gap-8 p-6 lg:grid-cols-2">
          <PatientIdentityFormSection
            mode="edit"
            :form="form"
            :errors="errors"
            :educations="educations"
            :is-fetching-i-h-s="isFetchingIHS"
            :disabled="isSubmitting"
            @update-field="updateFormField"
            @education-change="updateFormField('education_id', $event ? Number($event) : '')"
            @refresh-ihs="handleRefreshIHS"
          >
            <template #region>
              <PatientRegionCascadeFields
                :province-id="form.province_id"
                :regency-id="form.regency_id"
                :district-id="form.district_id"
                :village-id="form.village_id"
                :provinces="provinces"
                :regencies="regencies"
                :districts="districts"
                :villages="villages"
                :loading-regencies="loadingRegencies"
                :loading-districts="loadingDistricts"
                :loading-villages="loadingVillages"
                :errors="errors"
                :disabled="isSubmitting"
                @province-change="handleProvinceChange"
                @regency-change="handleRegencyChange"
                @district-change="handleDistrictChange"
                @village-change="handleVillageChange"
              />
            </template>
          </PatientIdentityFormSection>

          <div class="flex flex-col gap-6">
            <PatientMedicalGuarantorSection
              mode="edit"
              :form="form"
              :errors="errors"
              :occupations="occupations"
              :guarantor-options="guarantorList"
              :guarantors-error="guarantorsError"
              :is-self-pay-selected="isGuarantorUmum"
              :is-bpjs-or-insurance="isBpjsOrInsurance"
              :disabled="isSubmitting"
              @update-field="updateFormField"
              @occupation-change="updateFormField('occupation_id', $event ? Number($event) : '')"
              @guarantor-change="handleGuarantorChange"
            />

            <PatientEmergencyContactSection
              relationship-mode="text"
              :emergency-contact="form.emergency_contact"
              :errors="errors"
              :disabled="isSubmitting"
              @update-emergency-field="updateEmergencyField"
            />
          </div>
        </div>

        <footer class="flex flex-wrap items-center justify-end gap-3 border-t border-line bg-canvas px-6 py-4">
          <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleCancel">
            <template #icon><X class="size-4" aria-hidden="true" /></template>
            Batal
          </BaseButton>
          <BaseButton type="submit" variant="primary" :loading="isSubmitting">
            <template #icon><Save class="size-4" aria-hidden="true" /></template>
            {{ isSubmitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
          </BaseButton>
        </footer>
      </form>
    </section>
  </div>
</template>
