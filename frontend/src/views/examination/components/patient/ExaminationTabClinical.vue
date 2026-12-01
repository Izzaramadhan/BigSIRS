<script setup>
import ExaminationSliceBidan from './ExaminationSliceBidan.vue'
import ExaminationSliceDokter from './ExaminationSliceDokter.vue'
import ExaminationSlicePerawat from './ExaminationSlicePerawat.vue'
import ExaminationSliceHais from './ExaminationSliceHais.vue'

defineProps({
  subTab: {
    type: String,
    default: 'dokter',
  },
  patient: {
    type: Object,
    required: true,
  },
  clinicalForm: {
    type: Object,
    required: true,
  },
  surgeries: {
    type: Object,
    default: () => ({ requests: [] }),
  },
  doctors: {
    type: Array,
    default: () => [],
  },
  midwives: {
    type: Array,
    default: () => [],
  },
  physicalHistory: {
    type: Array,
    default: () => [],
  },
  saving: {
    type: Boolean,
    default: false,
  },
  bidanSaving: {
    type: Boolean,
    default: false,
  },
  haisSaving: {
    type: Boolean,
    default: false,
  },
  canSaveBidan: {
    type: Boolean,
    default: false,
  },
  bidanPersisted: {
    type: Boolean,
    default: false,
  },
  bidanSaveError: {
    type: String,
    default: '',
  },
  canSaveHais: {
    type: Boolean,
    default: false,
  },
  haisPersisted: {
    type: Boolean,
    default: false,
  },
  haisSaveError: {
    type: String,
    default: '',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update-clinical', 'save-clinical', 'save-bidan', 'save-hais'])
</script>

<template>
  <div>
    <ExaminationSliceBidan
      v-if="subTab === 'bidan'"
      :bidan="clinicalForm.bidan"
      :midwives="midwives"
      :physical-history="physicalHistory"
      :can-save="canSaveBidan"
      :persisted="bidanPersisted"
      :save-error="bidanSaveError"
      :saving="bidanSaving"
      :disabled="disabled"
      @update-clinical="emit('update-clinical', $event)"
      @save="emit('save-bidan')"
    />

    <ExaminationSliceDokter
      v-else-if="subTab === 'dokter'"
      :dokter="clinicalForm.dokter"
      :vitals="clinicalForm.vitals"
      :soap="clinicalForm.soap"
      :doctors="doctors"
      :saving="saving"
      :disabled="disabled"
      @update-clinical="emit('update-clinical', $event)"
      @save="emit('save-clinical', 'Asesmen Awal Dokter')"
    />

    <ExaminationSlicePerawat
      v-else-if="subTab === 'perawat'"
      :patient="patient"
      :vitals="clinicalForm.vitals"
      :nursing="clinicalForm.nursing"
      :saving="saving"
      :disabled="disabled"
      @update-clinical="emit('update-clinical', $event)"
      @save="emit('save-clinical', 'Asesmen Awal Perawat')"
    />

    <ExaminationSliceHais
      v-else
      :hais="clinicalForm.hais"
      :surgeries="surgeries"
      :can-save="canSaveHais"
      :persisted="haisPersisted"
      :save-error="haisSaveError"
      :saving="haisSaving"
      :disabled="disabled"
      @update-clinical="emit('update-clinical', $event)"
      @save="emit('save-hais')"
    />
  </div>
</template>
