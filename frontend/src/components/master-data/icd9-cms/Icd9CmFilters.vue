<script setup>
import { ref, watch } from 'vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'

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
let searchTimeout = null

watch(localSearch, (newVal) => {
  if (searchTimeout) clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    emit('filter', { key: 'search', value: newVal })
  }, 400)
})

watch(
  () => props.filters.search,
  (newVal) => {
    if (localSearch.value !== newVal) {
      localSearch.value = newVal || ''
    }
  },
)
</script>

<template>
  <BaseSearchToolbar
    v-model="localSearch"
    label="Cari kode, nama prosedur, atau INACBG"
    placeholder="Cari kode, nama prosedur, atau INACBG..."
    :loading="loading"
    @refresh="emit('refresh')"
  />
</template>
