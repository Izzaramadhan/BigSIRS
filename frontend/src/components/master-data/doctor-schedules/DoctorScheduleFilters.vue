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
    label="Cari dokter atau poliklinik"
    placeholder="Cari dokter atau poliklinik..."
    :loading="loading"
    @refresh="emit('refresh')"
  />
</template>
