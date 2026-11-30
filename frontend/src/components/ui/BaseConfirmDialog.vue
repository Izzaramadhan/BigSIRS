<script setup>
import { useTypographyScope } from '@/composables/core/useTypographyScope'
import BaseButton from './BaseButton.vue'
import BaseModal from './BaseModal.vue'

const props = defineProps({
  open: {
    type: Boolean,
    required: true,
  },
  title: {
    type: String,
    required: true,
  },
  message: {
    type: String,
    required: true,
  },
  confirmText: {
    type: String,
    default: 'Ya, Lanjutkan',
  },
  /** `danger` untuk aksi destruktif (hapus). */
  tone: {
    type: String,
    default: 'danger',
    validator: (value) => ['primary', 'danger'].includes(value),
  },
  loading: {
    type: Boolean,
    default: false,
  },
  typography: {
    type: String,
    default: '',
    validator: (value) => ['', 'default', 'pilot'].includes(value),
  },
})

const emit = defineEmits(['close', 'confirm'])

const { isPilot, scope } = useTypographyScope(() => props.typography)
</script>

<template>
  <BaseModal
    :open="open"
    :title="title"
    size="sm"
    :persistent="loading"
    :typography="scope"
    @close="emit('close')"
  >
    <p :class="isPilot ? 'text-type-body font-normal text-fg' : 'text-sm text-fg'">
      {{ message }}
    </p>
    <p
      class="mt-2 text-fg-muted"
      :class="isPilot ? 'text-type-secondary font-normal' : 'text-xs'"
    >
      Tindakan ini tidak dapat dibatalkan.
    </p>

    <template #footer>
      <BaseButton variant="secondary" :typography="scope" :disabled="loading" @click="emit('close')">
        Batal
      </BaseButton>
      <BaseButton :variant="tone" :typography="scope" :loading="loading" @click="emit('confirm')">
        {{ confirmText }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
