<script setup>
import { ref, watch } from 'vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { ACTIVE_STATUS_FILTER_OPTIONS } from '@/constants/status'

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
    label="Cari kategori radiologi"
    placeholder="Cari kategori radiologi..."
    :loading="loading"
    @refresh="emit('refresh')"
  >
    <template #filters>
      <select
        :value="filters.is_active === null ? '' : String(filters.is_active)"
        :disabled="loading"
        aria-label="Filter status aktif"
        :class="[fieldControlClass(), 'w-44']"
        @change="
          emit('filter', {
            key: 'is_active',
            value: $event.target.value === '' ? null : $event.target.value === 'true',
          })
        "
      >
        <option value="">Semua Status</option>
        <option v-for="opt in ACTIVE_STATUS_FILTER_OPTIONS" :key="opt.value" :value="opt.value">
          {{ opt.label }}
        </option>
      </select>
    </template>
  </BaseSearchToolbar>
</template>
