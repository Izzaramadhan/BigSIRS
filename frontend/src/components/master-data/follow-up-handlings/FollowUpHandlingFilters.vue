<script setup>
import { ref, watch } from 'vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { useDebouncedRef } from '@/composables/core/useDebouncedRef'

const props = defineProps({
  filters: {
    type: Object,
    required: true,
  },
  loading: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['filter', 'refresh'])

const localSearch = ref(props.filters.search || '')
const debouncedSearch = useDebouncedRef(localSearch, 400)

watch(debouncedSearch, (newVal) => {
  if (newVal !== (props.filters.search || '')) {
    emit('filter', { key: 'search', value: newVal })
  }
})

watch(
  () => props.filters.search,
  (newVal) => {
    const normalized = newVal || ''
    if (localSearch.value !== normalized) {
      localSearch.value = normalized
    }
  },
)
</script>

<template>
  <BaseSearchToolbar
    v-model="localSearch"
    label="Cari penanganan lanjutan"
    placeholder="Cari penanganan lanjutan..."
    :loading="loading"
    refresh-title="Refresh Data"
    @refresh="emit('refresh')"
  />
</template>
