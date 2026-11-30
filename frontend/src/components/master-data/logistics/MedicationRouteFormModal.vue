<script setup>
import { computed, reactive, useId, watch } from 'vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useModalFormErrors } from '@/composables/master-data/logistics/useModalFormErrors'
import {
  createMedicationRouteForm,
  ROUTE_NAME_MAX_LENGTH,
  ROUTE_OBJECT_CODE_MAX_LENGTH,
  toMedicationRoutePayload,
  validateMedicationRouteForm,
} from './medication-route.helpers'

const props = defineProps({
  open: {
    type: Boolean,
    required: true,
  },
  /** null = mode tambah, object = mode edit. */
  route: {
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
const form = reactive(createMedicationRouteForm())
const { clientErrors, errors, clearErrors, setClientErrors } = useModalFormErrors(
  form,
  () => props.serverErrors,
)

const isEdit = computed(() => Boolean(props.route))

watch(
  [() => props.open, () => props.route],
  ([isOpen, targetRoute]) => {
    clearErrors()
    if (!isOpen) {
      Object.assign(form, createMedicationRouteForm(null))
      return
    }
    Object.assign(form, createMedicationRouteForm(targetRoute))
  },
  { immediate: true },
)

function handleSubmit() {
  if (props.saving) return
  setClientErrors(validateMedicationRouteForm(form))
  if (Object.keys(clientErrors.value).length > 0) return
  emit('submit', toMedicationRoutePayload(form))
}
</script>

<template>
  <BaseModal
    :open="open"
    :title="isEdit ? 'Edit Jalur Masuk Obat' : 'Tambah Jalur Masuk Obat'"
    size="md"
    :persistent="saving"
    @close="emit('close')"
  >
    <form :id="formId" class="flex flex-col gap-5" novalidate @submit.prevent="handleSubmit">
      <BaseAlert v-if="generalError" tone="danger">
        {{ generalError }}
      </BaseAlert>

      <BaseField v-slot="field" label="Nama Jalur Masuk Obat" required :error="errors.name">
        <BaseInput
          v-bind="field"
          v-model="form.name"
          placeholder="Contoh: ORAL, INTRAVENOUS"
          :maxlength="ROUTE_NAME_MAX_LENGTH"
          :disabled="saving"
        />
      </BaseField>

      <BaseField v-slot="field" label="Objek" :error="errors.object_code">
        <BaseInput
          v-bind="field"
          v-model="form.object_code"
          placeholder="Contoh: MDCTx000000002"
          :maxlength="ROUTE_OBJECT_CODE_MAX_LENGTH"
          :disabled="saving"
          class="font-mono"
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
