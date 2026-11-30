<script setup>
import { computed, reactive, useId, watch } from 'vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useModalFormErrors } from '@/composables/master-data/logistics/useModalFormErrors'
import {
  createMedicationSignaForm,
  SIGNA_NAME_MAX_LENGTH,
  toMedicationSignaPayload,
  validateMedicationSignaForm,
} from './medication-signa.helpers'

const props = defineProps({
  open: {
    type: Boolean,
    required: true,
  },
  /** null = mode tambah, object = mode edit. */
  signa: {
    type: Object,
    default: null,
  },
  saving: {
    type: Boolean,
    default: false,
  },
  /** Error per field dari server (422), sudah dinormalisasi: { field: 'pesan' }. */
  serverErrors: {
    type: Object,
    default: () => ({}),
  },
  /** Error umum non-field saat submit gagal. */
  generalError: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['close', 'submit'])

const formId = useId()
const form = reactive(createMedicationSignaForm())
const { clientErrors, errors, clearErrors, setClientErrors } = useModalFormErrors(
  form,
  () => props.serverErrors,
)

const isEdit = computed(() => Boolean(props.signa))

watch(
  [() => props.open, () => props.signa],
  ([isOpen, targetSigna]) => {
    clearErrors()
    if (!isOpen) {
      Object.assign(form, createMedicationSignaForm(null))
      return
    }
    Object.assign(form, createMedicationSignaForm(targetSigna))
  },
  { immediate: true },
)

function handleSubmit() {
  if (props.saving) return
  setClientErrors(validateMedicationSignaForm(form))
  if (Object.keys(clientErrors.value).length > 0) return
  emit('submit', toMedicationSignaPayload(form))
}
</script>

<template>
  <BaseModal
    :open="open"
    :title="isEdit ? 'Edit Signa Obat' : 'Tambah Signa Obat'"
    size="sm"
    :persistent="saving"
    @close="emit('close')"
  >
    <form :id="formId" class="flex flex-col gap-5" novalidate @submit.prevent="handleSubmit">
      <BaseAlert v-if="generalError" tone="danger">
        {{ generalError }}
      </BaseAlert>

      <BaseField v-slot="field" label="Nama Signa Obat" required :error="errors.name">
        <BaseInput
          v-bind="field"
          v-model="form.name"
          placeholder="Contoh: 3 x 1 sehari sesudah makan"
          :maxlength="SIGNA_NAME_MAX_LENGTH"
          :disabled="saving"
        />
      </BaseField>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="saving" @click="emit('close')">Batal</BaseButton>
      <BaseButton type="submit" :form="formId" :loading="saving">
        {{ isEdit ? 'Simpan Perubahan' : 'Simpan' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
