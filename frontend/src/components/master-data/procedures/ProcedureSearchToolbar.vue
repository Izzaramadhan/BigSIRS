<script setup>
import { ref, watch } from 'vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { useDebouncedRef } from '@/composables/core/useDebouncedRef'

const props = defineProps({
  search: { type: String, default: '' },
  placeholder: { type: String, required: true },
  loading: { type: Boolean, default: false },
  refreshDisabled: { type: Boolean, default: false },
})
const emit = defineEmits(['filter', 'refresh'])
const term = ref(props.search)
const debounced = useDebouncedRef(term, 400)
watch(debounced, (value) => {
  if (value === term.value && value !== props.search) emit('filter', { key: 'search', value })
})
watch(
  () => props.search,
  (value) => {
    if (term.value !== value) term.value = value
  },
)
</script>

<template>
  <BaseSearchToolbar
    v-model="term"
    :label="placeholder"
    :placeholder="placeholder"
    :loading="loading"
    :refresh-disabled="refreshDisabled"
    @refresh="emit('refresh')"
  >
    <template #filters><slot name="before-refresh" /></template>
    <template #actions><slot name="after-refresh" /></template>
  </BaseSearchToolbar>
</template>
