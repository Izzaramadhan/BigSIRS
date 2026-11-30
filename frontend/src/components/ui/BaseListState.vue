<script setup>
import { CircleAlert, Inbox, Plus, SearchX } from 'lucide-vue-next'
import BaseButton from './BaseButton.vue'
import BaseEmptyState from './BaseEmptyState.vue'

defineProps({
  error: {
    type: String,
    default: '',
  },
  filtered: {
    type: Boolean,
    default: false,
  },
  framed: {
    type: Boolean,
    default: true,
  },
  errorTitle: {
    type: String,
    default: 'Gagal memuat data',
  },
  emptySearchTitle: {
    type: String,
    default: 'Pencarian tidak ditemukan',
  },
  emptySearchDescription: {
    type: String,
    default: 'Tidak ada data yang sesuai dengan pencarian atau filter.',
  },
  emptyTitle: {
    type: String,
    default: 'Belum ada data',
  },
  emptyDescription: {
    type: String,
    default: 'Tambahkan data pertama untuk mulai mengelola master data.',
  },
  emptyIcon: {
    type: [Object, Function],
    default: () => Inbox,
  },
  retryText: {
    type: String,
    default: 'Coba Lagi',
  },
  resetText: {
    type: String,
    default: 'Reset Pencarian',
  },
  addText: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['retry', 'reset', 'add'])
</script>

<template>
  <BaseEmptyState
    v-if="error"
    :framed="framed"
    :icon="CircleAlert"
    tone="danger"
    :title="errorTitle"
    :description="error"
  >
    <template v-if="retryText || $slots['error-action']" #action>
      <slot name="error-action">
        <BaseButton variant="secondary" @click="emit('retry')">{{ retryText }}</BaseButton>
      </slot>
    </template>
  </BaseEmptyState>

  <BaseEmptyState
    v-else-if="filtered"
    :framed="framed"
    :icon="SearchX"
    :title="emptySearchTitle"
    :description="emptySearchDescription"
  >
    <template v-if="resetText || $slots['search-action']" #action>
      <slot name="search-action">
        <BaseButton variant="secondary" @click="emit('reset')">{{ resetText }}</BaseButton>
      </slot>
    </template>
  </BaseEmptyState>

  <BaseEmptyState
    v-else
    :framed="framed"
    :icon="emptyIcon"
    :title="emptyTitle"
    :description="emptyDescription"
  >
    <template v-if="addText || $slots['empty-action']" #action>
      <slot name="empty-action">
        <BaseButton @click="emit('add')">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          {{ addText }}
        </BaseButton>
      </slot>
    </template>
  </BaseEmptyState>
</template>
