<script setup>
import { RefreshCw } from 'lucide-vue-next'
import BaseButton from './BaseButton.vue'
import BaseSearchInput from './BaseSearchInput.vue'

const model = defineModel({ type: String, default: '' })

defineProps({
  label: {
    type: String,
    default: 'Cari data',
  },
  placeholder: {
    type: String,
    default: 'Cari data...',
  },
  loading: {
    type: Boolean,
    default: false,
  },
  refreshDisabled: {
    type: Boolean,
    default: false,
  },
  refreshTitle: {
    type: String,
    default: 'Muat ulang data',
  },
})

const emit = defineEmits(['refresh'])
</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-3">
    <BaseSearchInput v-model="model" :label="label" :placeholder="placeholder" />
    <div class="flex flex-wrap items-center gap-3">
      <slot name="filters" />
      <BaseButton
        variant="secondary"
        size="icon"
        :aria-label="refreshTitle"
        :title="refreshTitle"
        :disabled="loading || refreshDisabled"
        @click="emit('refresh')"
      >
        <template #icon>
          <RefreshCw class="size-4" :class="{ 'animate-spin': loading }" aria-hidden="true" />
        </template>
      </BaseButton>
      <slot name="actions" />
    </div>
  </div>
</template>
