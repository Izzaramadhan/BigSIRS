<script setup>
import { Eye, Pencil, Trash2 } from 'lucide-vue-next'
import BaseButton from './BaseButton.vue'

const props = defineProps({
  /** Nama item untuk melengkapi aria-label agar unik bagi pembaca layar. */
  itemLabel: {
    type: String,
    default: '',
  },
  showView: {
    type: Boolean,
    default: false,
  },
  showEdit: {
    type: Boolean,
    default: true,
  },
  showDelete: {
    type: Boolean,
    default: true,
  },
  viewTitle: {
    type: String,
    default: 'Lihat Detail',
  },
  editTitle: {
    type: String,
    default: 'Edit',
  },
  deleteTitle: {
    type: String,
    default: 'Hapus',
  },
})

const emit = defineEmits(['view', 'edit', 'delete'])

function buildAriaLabel(actionTitle) {
  return props.itemLabel ? `${actionTitle} ${props.itemLabel}` : actionTitle
}
</script>

<template>
  <div class="flex justify-center gap-1">
    <slot name="prepend" />
    <BaseButton
      v-if="showView"
      variant="ghost"
      size="icon"
      :aria-label="buildAriaLabel(viewTitle)"
      :title="viewTitle"
      @click="emit('view')"
    >
      <template #icon><Eye class="size-4" aria-hidden="true" /></template>
    </BaseButton>
    <BaseButton
      v-if="showEdit"
      variant="ghost"
      size="icon"
      :aria-label="buildAriaLabel(editTitle)"
      :title="editTitle"
      @click="emit('edit')"
    >
      <template #icon><Pencil class="size-4" aria-hidden="true" /></template>
    </BaseButton>
    <BaseButton
      v-if="showDelete"
      variant="ghost-danger"
      size="icon"
      :aria-label="buildAriaLabel(deleteTitle)"
      :title="deleteTitle"
      @click="emit('delete')"
    >
      <template #icon><Trash2 class="size-4" aria-hidden="true" /></template>
    </BaseButton>
    <slot name="append" />
  </div>
</template>
