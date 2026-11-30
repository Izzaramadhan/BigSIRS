<script setup>
import { computed, reactive, useId, watch } from 'vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'

const props = defineProps({
  isOpen: {
    type: Boolean,
    default: false,
  },
  item: {
    type: Object,
    default: null,
  },
  handling: {
    type: Object,
    default: null,
  },
  initialData: {
    type: Object,
    default: null,
  },
  isSubmitting: {
    type: Boolean,
    default: false,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
})

const emit = defineEmits(['close', 'submit'])

const formId = useId()
const activeItem = computed(() => props.item || props.handling || props.initialData)
const isEditing = computed(() => Boolean(activeItem.value?.id || activeItem.value?.name))
const isBusy = computed(() => props.isSubmitting || props.loading)

const form = reactive({
  name: '',
})

const clientErrors = reactive({
  name: '',
})

function populateForm(data) {
  form.name = data?.name || ''
  clientErrors.name = ''
}

function resetForm() {
  form.name = ''
  clientErrors.name = ''
}

watch(
  () => props.isOpen,
  (isOpen) => {
    if (!isOpen) {
      resetForm()
      return
    }

    if (activeItem.value) {
      populateForm(activeItem.value)
    } else {
      resetForm()
    }
  },
  { immediate: true },
)

const nameError = computed(() => clientErrors.name || props.errors?.name?.[0] || '')

function handleSubmit() {
  if (isBusy.value) return
  clientErrors.name = ''

  const trimmedName = form.name.trim()
  if (!trimmedName) {
    clientErrors.name = 'Nama penanganan lanjutan wajib diisi.'
    return
  }

  emit('submit', { name: trimmedName })
}
</script>

<template>
  <BaseModal
    :open="isOpen"
    :title="isEditing ? 'Edit Penanganan Lanjutan' : 'Tambah Penanganan Lanjutan'"
    size="md"
    :persistent="isBusy"
    @close="emit('close')"
  >
    <form :id="formId" class="flex flex-col gap-5" novalidate @submit.prevent="handleSubmit">
      <BaseAlert v-if="errors?.general" tone="danger">
        {{ errors.general }}
      </BaseAlert>

      <BaseField id="name" v-slot="field" label="Nama" required :error="nameError">
        <BaseInput
          v-bind="field"
          v-model="form.name"
          placeholder="Masukkan nama penanganan lanjutan"
          :disabled="isBusy"
          required
        />
      </BaseField>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isBusy" @click="emit('close')">Batal</BaseButton>
      <BaseButton type="submit" :form="formId" :loading="isBusy">
        {{ isEditing ? 'Simpan Perubahan' : 'Simpan' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
