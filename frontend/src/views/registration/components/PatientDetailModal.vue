<script setup>
import { computed, ref, watch } from 'vue'
import { Calendar, Check, Clock, User } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { validatePaginatedResponse } from '@/composables/core/useCrudResource'
import { classifyPatientApiError } from '@/composables/registration/patient.helpers'
import patientService from '@/services/registration/patient.service'
import { formatDateIndo, maskNik } from '@/utils/patientFormatters'
import PatientDetailHistoryTab from './PatientDetailHistoryTab.vue'
import PatientDetailInfoTab from './PatientDetailInfoTab.vue'
import PatientDetailTimelineTab from './PatientDetailTimelineTab.vue'

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true,
  },
  patient: {
    type: Object,
    default: () => null,
  },
})

const emit = defineEmits(['close', 'select'])

const activeTab = ref('info')

const admissionsList = ref([])
const isAdmissionsLoading = ref(false)
const admissionsError = ref('')
const admissionsLoadedPatientId = ref(null)

const timelineEvents = ref([])
const isTimelineLoading = ref(false)
const timelineError = ref('')
const timelineLoadedPatientId = ref(null)

let admissionsRequestSeq = 0
let timelineRequestSeq = 0

const headerDescription = computed(() => {
  if (!props.patient) return ''
  return `NIK: ${maskNik(props.patient.nik)} • Terdaftar sejak ${formatDateIndo(props.patient.registered_at)}`
})

watch(
  [() => props.isOpen, () => props.patient?.id],
  ([newIsOpen, newPatientId], [oldIsOpen, oldPatientId]) => {
    if (newIsOpen && (!oldIsOpen || newPatientId !== oldPatientId)) {
      activeTab.value = 'info'
      if (newPatientId !== admissionsLoadedPatientId.value) {
        admissionsRequestSeq += 1
        admissionsList.value = []
        admissionsError.value = ''
        isAdmissionsLoading.value = false
        admissionsLoadedPatientId.value = null
      }
      if (newPatientId !== timelineLoadedPatientId.value) {
        timelineRequestSeq += 1
        timelineEvents.value = []
        timelineError.value = ''
        isTimelineLoading.value = false
        timelineLoadedPatientId.value = null
      }
    }
  },
  { immediate: true },
)

watch(activeTab, (tab) => {
  if (tab === 'riwayat') {
    loadAdmissions()
  } else if (tab === 'timeline') {
    loadTimeline()
  }
})

async function loadAdmissions(force = false) {
  const patientId = props.patient?.id
  if (!patientId) return
  if (!force && admissionsLoadedPatientId.value === patientId && admissionsList.value.length > 0) {
    return
  }

  const seq = ++admissionsRequestSeq
  isAdmissionsLoading.value = true
  admissionsError.value = ''

  try {
    const res = await patientService.getAdmissions(patientId, { per_page: 50 })
    if (seq !== admissionsRequestSeq || props.patient?.id !== patientId) return
    const { rows } = validatePaginatedResponse(res, 'riwayat kunjungan')
    admissionsList.value = rows
    admissionsLoadedPatientId.value = patientId
  } catch (err) {
    if (seq !== admissionsRequestSeq || props.patient?.id !== patientId) return
    admissionsError.value = classifyPatientApiError(err, 'Gagal memuat riwayat kunjungan pasien.')
  } finally {
    if (seq === admissionsRequestSeq) {
      isAdmissionsLoading.value = false
    }
  }
}

async function loadTimeline(force = false) {
  const patientId = props.patient?.id
  if (!patientId) return
  if (!force && timelineLoadedPatientId.value === patientId && timelineEvents.value.length > 0) {
    return
  }

  const seq = ++timelineRequestSeq
  isTimelineLoading.value = true
  timelineError.value = ''

  try {
    const res = await patientService.getTimeline(patientId)
    if (seq !== timelineRequestSeq || props.patient?.id !== patientId) return
    if (!Array.isArray(res?.data)) {
      throw new Error('Respons timeline pelayanan tidak valid (wajib { data }).')
    }
    timelineEvents.value = res.data
    timelineLoadedPatientId.value = patientId
  } catch (err) {
    if (seq !== timelineRequestSeq || props.patient?.id !== patientId) return
    timelineError.value = classifyPatientApiError(err, 'Gagal memuat kronologi pelayanan pasien.')
  } finally {
    if (seq === timelineRequestSeq) {
      isTimelineLoading.value = false
    }
  }
}
</script>

<template>
  <BaseModal
    :open="isOpen && Boolean(patient)"
    :title="patient?.name || 'Detail Pasien'"
    :description="headerDescription"
    size="lg"
    @close="emit('close')"
  >
    <div v-if="patient" class="flex flex-col gap-4">
      <div class="flex flex-wrap items-center gap-2">
        <BaseBadge tone="primary" size="md">{{ patient.medical_record_number || '—' }}</BaseBadge>
        <BaseBadge :tone="patient.is_active ? 'success' : 'danger'" size="md">
          {{ patient.is_active ? 'Pasien Aktif' : 'Pasien Tidak Aktif' }}
        </BaseBadge>
        <BaseBadge v-if="patient.fast_track" tone="warning" size="md">Fast Track</BaseBadge>
      </div>

      <div
        class="flex flex-wrap gap-2 border-b border-line pb-3"
        role="tablist"
        aria-label="Navigasi Detail Pasien"
      >
        <BaseButton
          id="tab-info"
          role="tab"
          size="sm"
          :variant="activeTab === 'info' ? 'primary' : 'secondary'"
          :aria-selected="activeTab === 'info'"
          aria-controls="tabpanel-info"
          @click="activeTab = 'info'"
        >
          <template #icon><User class="size-4" aria-hidden="true" /></template>
          Info Pasien
        </BaseButton>

        <BaseButton
          id="tab-riwayat"
          role="tab"
          size="sm"
          :variant="activeTab === 'riwayat' ? 'primary' : 'secondary'"
          :aria-selected="activeTab === 'riwayat'"
          aria-controls="tabpanel-riwayat"
          @click="activeTab = 'riwayat'"
        >
          <template #icon><Calendar class="size-4" aria-hidden="true" /></template>
          <span>Riwayat Kunjungan</span>
          <BaseBadge v-if="admissionsList.length > 0" tone="neutral">
            {{ admissionsList.length }}
          </BaseBadge>
        </BaseButton>

        <BaseButton
          id="tab-timeline"
          role="tab"
          size="sm"
          :variant="activeTab === 'timeline' ? 'primary' : 'secondary'"
          :aria-selected="activeTab === 'timeline'"
          aria-controls="tabpanel-timeline"
          @click="activeTab = 'timeline'"
        >
          <template #icon><Clock class="size-4" aria-hidden="true" /></template>
          <span>Timeline Pelayanan</span>
          <BaseBadge v-if="timelineEvents.length > 0" tone="neutral">
            {{ timelineEvents.length }}
          </BaseBadge>
        </BaseButton>
      </div>

      <PatientDetailInfoTab v-if="activeTab === 'info'" :patient="patient" />

      <PatientDetailHistoryTab
        v-else-if="activeTab === 'riwayat'"
        :admissions="admissionsList"
        :loading="isAdmissionsLoading"
        :error="admissionsError"
        @retry="loadAdmissions(true)"
      />

      <PatientDetailTimelineTab
        v-else-if="activeTab === 'timeline'"
        :events="timelineEvents"
        :loading="isTimelineLoading"
        :error="timelineError"
        @retry="loadTimeline(true)"
      />
    </div>

    <template #footer>
      <BaseButton variant="secondary" @click="emit('close')">Tutup</BaseButton>
      <BaseButton variant="primary" @click="emit('select', patient)">
        <template #icon><Check class="size-4" aria-hidden="true" /></template>
        Pilih Pasien / Lanjut Admisi
      </BaseButton>
    </template>
  </BaseModal>
</template>
