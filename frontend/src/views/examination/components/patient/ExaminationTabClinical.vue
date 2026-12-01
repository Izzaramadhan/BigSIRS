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
})

const emit = defineEmits(['update-clinical', 'save-clinical'])
</script>

<template>
  <div>
    <ExaminationSliceBidan
      v-if="subTab === 'bidan'"
      :bidan="clinicalForm.bidan"
      :midwives="midwives"
      :physical-history="physicalHistory"
      :saving="saving"
      @update-clinical="emit('update-clinical', $event)"
      @save="emit('save-clinical', 'Asesmen Awal Bidan')"
    />

    <ExaminationSliceDokter
      v-else-if="subTab === 'dokter'"
      :dokter="clinicalForm.dokter"
      :vitals="clinicalForm.vitals"
      :soap="clinicalForm.soap"
      :doctors="doctors"
      :saving="saving"
      @update-clinical="emit('update-clinical', $event)"
      @save="emit('save-clinical', 'Asesmen Awal Dokter')"
    />

    <ExaminationSlicePerawat
      v-else-if="subTab === 'perawat'"
      :patient="patient"
      :vitals="clinicalForm.vitals"
      :nursing="clinicalForm.nursing"
      :saving="saving"
      @update-clinical="emit('update-clinical', $event)"
      @save="emit('save-clinical', 'Asesmen Awal Perawat')"
    />

    <ExaminationSliceHais
      v-else
      :hais="clinicalForm.hais"
      :surgeries="surgeries"
      :saving="saving"
      @update-clinical="emit('update-clinical', $event)"
      @save="emit('save-clinical', 'Monitor HAIs')"
    />
  </div>
</template>
