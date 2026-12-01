<script setup>
import { computed, reactive, ref, watch } from 'vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { validateAdmissionModalForm } from '@/composables/admission/admission.helpers'
import { findMatchingGuarantor, useGuarantorOptions } from '@/composables/shared/useGuarantorOptions'

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true,
  },
  polyclinics: {
    type: Array,
    default: () => [],
  },
  doctors: {
    type: Array,
    default: () => [],
  },
  guarantors: {
    type: Array,
    default: () => [],
  },
  nextQueueNumber: {
    type: String,
    default: 'A-001',
  },
  patient: {
    type: Object,
    default: () => null,
  },
  submitting: {
    type: Boolean,
    default: false,
  },
  fieldErrors: {
    type: Object,
    default: () => ({}),
  },
  serverError: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['close', 'submit'])

const {
  guarantors: selfLoadedGuarantors,
  fetchGuarantors: fetchOwnGuarantors,
} = useGuarantorOptions()

const localErrors = ref({})

const form = reactive({
  polyclinic: '',
  doctor: '',
  guarantor_id: '',
  guarantor_type: '',
  insurance_number: '',
  notes: '',
})

const mergedErrors = computed(() => ({
  ...props.fieldErrors,
  ...localErrors.value,
}))

const normalizedGuarantors = computed(() =>
  props.guarantors && props.guarantors.length > 0
    ? props.guarantors
    : selfLoadedGuarantors.value,
)

const selectedGuarantorObj = computed(() =>
  findMatchingGuarantor(normalizedGuarantors.value, { id: form.guarantor_id }),
)

const isInsuranceNumberVisible = computed(() => {
  if (!selectedGuarantorObj.value) return false
  return !selectedGuarantorObj.value.is_self_pay
})

const modalDescription = computed(() =>
  props.nextQueueNumber
    ? `Estimasi No. Antrean berikutnya: ${props.nextQueueNumber}`
    : 'Lengkapi poliklinik, dokter pemeriksa, dan penjamin kunjungan.',
)

function syncGuarantorDefaults(p) {
  const list = normalizedGuarantors.value
  let matched = null
  if (p) {
    matched = findMatchingGuarantor(list, {
      id: p.guarantor_id,
      name: typeof p.guarantor === 'string' ? p.guarantor : p.guarantor?.name || p.guarantor_type,
    })
  }
  if (!matched) {
    matched = list.find((g) => g.is_self_pay) || list[0] || null
  }
  if (matched) {
    form.guarantor_id = String(matched.id)
    form.guarantor_type = matched.name
  } else {
    form.guarantor_id = ''
    form.guarantor_type = ''
  }
}

function initializeForm() {
  localErrors.value = {}
  form.polyclinic = ''
  form.doctor = ''
  form.insurance_number = props.patient?.insurance_number || ''
  form.notes = ''
  syncGuarantorDefaults(props.patient)
}

watch(
  () => props.isOpen,
  (open) => {
    if (open) {
      initializeForm()
      if (normalizedGuarantantorsEmpty()) {
        fetchOwnGuarantors()
      }
    }
  },
)

watch(
  () => props.patient,
  (p) => {
    if (props.isOpen && p) {
      form.insurance_number = p.insurance_number || ''
      syncGuarantorDefaults(p)
    }
  },
)

watch(normalizedGuarantors, () => {
  if (props.isOpen && !form.guarantor_id) {
    syncGuarantorDefaults(props.patient)
  }
})

function normalizedGuarantantorsEmpty() {
  return (!props.guarantors || props.guarantors.length === 0) && selfLoadedGuarantors.value.length === 0
}

function handleGuarantorChange() {
  localErrors.value = { ...localErrors.value, guarantor_id: '', insurance_number: '' }
  form.guarantor_type = selectedGuarantorObj.value?.name || ''
  if (!isInsuranceNumberVisible.value) {
    form.insurance_number = ''
  }
}

function handleClose() {
  if (props.submitting) return
  emit('close')
}

function handleSubmit() {
  if (props.submitting) return
  const check = validateAdmissionModalForm(form)
  localErrors.value = check.errors
  if (!check.valid) return

  emit('submit', {
    patient_id: props.patient?.id || null,
    patient_name: props.patient?.name || '',
    medical_record_number: props.patient?.medical_record_number || '',
    nik: props.patient?.nik || '',
    gender: props.patient?.gender || 'L',
    birth_date: props.patient?.birth_date || '',
    polyclinic: form.polyclinic,
    doctor: form.doctor,
    guarantor_id: selectedGuarantorObj.value?.numericId ?? (Number(form.guarantor_id) || form.guarantor_id),
    guarantor_type: selectedGuarantorObj.value?.name || form.guarantor_type,
    insurance_number: form.insurance_number.trim() || null,
    notes: form.notes.trim() || null,
  })
}
</script>

<template>
  <BaseModal
    :open="isOpen"
    title="Daftarkan Admisi Baru"
    :description="modalDescription"
    size="md"
    :persistent="submitting"
    @close="handleClose"
  >
    <form
      id="admission-new-modal-form"
      class="flex flex-col gap-4"
      @submit.prevent="handleSubmit"
    >
      <div v-if="patient" class="rounded-lg border border-line bg-canvas p-3.5 text-sm">
        <div class="font-semibold text-fg">{{ patient.name }}</div>
        <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-fg-muted">
          <span class="font-mono font-medium text-primary-strong">
            No. RM: {{ patient.medical_record_number || '—' }}
          </span>
          <span v-if="patient.nik" class="font-mono">• NIK: {{ patient.nik }}</span>
        </div>
      </div>

      <BaseAlert v-if="serverError" tone="danger">
        {{ serverError }}
      </BaseAlert>

      <BaseField v-slot="field" label="Poliklinik Tujuan" required :error="mergedErrors.polyclinic">
        <select
          :id="field.id"
          v-model="form.polyclinic"
          :disabled="submitting"
          :aria-invalid="field.invalid || undefined"
          :aria-describedby="field['aria-describedby']"
          :class="fieldControlClass({ invalid: field.invalid })"
          @change="localErrors.polyclinic = ''"
        >
          <option value="" disabled>Pilih Poliklinik</option>
          <option
            v-for="poly in polyclinics"
            :key="poly.id ?? poly.name ?? poly"
            :value="poly.name ?? poly"
          >
            {{ poly.name ?? poly }}
          </option>
        </select>
      </BaseField>

      <BaseField v-slot="field" label="Dokter Pemeriksa" required :error="mergedErrors.doctor">
        <select
          :id="field.id"
          v-model="form.doctor"
          :disabled="submitting"
          :aria-invalid="field.invalid || undefined"
          :aria-describedby="field['aria-describedby']"
          :class="fieldControlClass({ invalid: field.invalid })"
          @change="localErrors.doctor = ''"
        >
          <option value="" disabled>Pilih Dokter</option>
          <option
            v-for="doc in doctors"
            :key="doc.id ?? doc.name ?? doc"
            :value="doc.name ?? doc"
          >
            {{ doc.name ?? doc }}
          </option>
        </select>
      </BaseField>

      <BaseField
        v-slot="field"
        label="Jenis Asuransi / Penjamin"
        required
        :error="mergedErrors.guarantor_id || mergedErrors.guarantor"
      >
        <select
          :id="field.id"
          v-model="form.guarantor_id"
          :disabled="submitting"
          :aria-invalid="field.invalid || undefined"
          :aria-describedby="field['aria-describedby']"
          :class="fieldControlClass({ invalid: field.invalid })"
          @change="handleGuarantorChange"
        >
          <option value="" disabled>Pilih Jenis Asuransi</option>
          <option
            v-for="g in normalizedGuarantors"
            :key="g.id"
            :value="String(g.id)"
          >
            {{ g.label || g.name }}
          </option>
        </select>
      </BaseField>

      <BaseField
        v-if="isInsuranceNumberVisible"
        v-slot="field"
        label="No. Kartu / Polis Asuransi"
        :error="mergedErrors.insurance_number"
      >
        <BaseInput
          v-bind="field"
          v-model="form.insurance_number"
          :disabled="submitting"
          placeholder="Nomor Kartu BPJS / Polis Asuransi"
          @input="localErrors.insurance_number = ''"
        />
      </BaseField>

      <BaseField v-slot="field" label="Catatan Tambahan" :error="mergedErrors.notes">
        <BaseTextarea
          v-bind="field"
          v-model="form.notes"
          :rows="2"
          :disabled="submitting"
          placeholder="Keluhan singkat atau catatan administrasi (opsional)..."
        />
      </BaseField>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="submitting" @click="handleClose">
        Batal
      </BaseButton>
      <BaseButton
        type="submit"
        form="admission-new-modal-form"
        variant="primary"
        :loading="submitting"
      >
        Daftarkan Admisi
      </BaseButton>
    </template>
  </BaseModal>
</template>
