<script setup>
import { computed, ref, useId, watch } from 'vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import {
  GENERIC_NAME_MAX_LENGTH,
  normalizeGenericName,
  validateGenericName,
} from './medicine.helpers'

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  initialName: {
    type: String,
    default: '',
  },
  saving: {
    type: Boolean,
    default: false,
  },
  errorMessage: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['close', 'submit'])

const formId = useId()
const nameInput = ref('')
const clientError = ref('')

const fieldError = computed(() => clientError.value || props.errorMessage)

watch(
  () => [props.open, props.initialName],
  ([isOpen, newName]) => {
    clientError.value = ''
    nameInput.value = isOpen ? normalizeGenericName(newName) : ''
  },
  { immediate: true },
)

watch(nameInput, () => {
  if (clientError.value) clientError.value = ''
})

function handleConfirm() {
  if (props.saving) return
  const validationError = validateGenericName(nameInput.value)
  if (validationError) {
    clientError.value = validationError
    return
  }
  emit('submit', normalizeGenericName(nameInput.value))
}
</script>

<template>
  <BaseModal
    :open="open"
    title="Tambah Generik Baru"
    size="sm"
    :persistent="saving"
    @close="emit('close')"
  >
    <form :id="formId" class="flex flex-col gap-4" novalidate @submit.prevent="handleConfirm">
      <p class="text-sm text-fg-muted">
        Data generik &ldquo;<strong class="text-fg">{{ initialName }}</strong>&rdquo; belum tersedia.
        Tambahkan sebagai data generik baru?
      </p>

      <BaseAlert v-if="errorMessage && !clientError" tone="danger">
        {{ errorMessage }}
      </BaseAlert>

      <BaseField
        v-slot="field"
        label="Nama Generik"
        required
        :error="fieldError"
        :hint="`Maksimal ${GENERIC_NAME_MAX_LENGTH} karakter.`"
      >
        <BaseInput
          v-bind="field"
          v-model="nameInput"
          placeholder="Masukkan nama generik"
          :maxlength="GENERIC_NAME_MAX_LENGTH"
          :disabled="saving"
        />
      </BaseField>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="saving" @click="emit('close')">Batal</BaseButton>
      <BaseButton type="submit" :form="formId" :loading="saving">
        {{ saving ? 'Menyimpan…' : 'Tambah Generik' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
