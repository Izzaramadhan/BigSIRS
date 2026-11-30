<script setup>
import { ref, watch } from 'vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { useDebouncedRef } from '@/composables/core/useDebouncedRef'

const props = defineProps({
  search: {
    type: String,
    default: '',
  },
  loading: {
    type: Boolean,
    default: false,
  },
  label: {
    type: String,
    required: true,
  },
  placeholder: {
    type: String,
    required: true,
  },
})

const emit = defineEmits(['update:search', 'refresh'])

const term = ref(props.search)
const debouncedTerm = useDebouncedRef(term, 400)

watch(debouncedTerm, (value) => {
  const normalized = value.trim()
  if (normalized !== props.search) emit('update:search', normalized)
})

watch(
  () => props.search,
  (value) => {
    if (term.value.trim() !== value) term.value = value
  },
)
</script>

<template>
  <BaseSearchToolbar
    v-model="term"
    :label="label"
    :placeholder="placeholder"
    :loading="loading"
    @refresh="emit('refresh')"
  />
</template>
