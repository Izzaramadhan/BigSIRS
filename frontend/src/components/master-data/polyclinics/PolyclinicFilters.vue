<script setup>
import { computed, ref, watch } from 'vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { useDebouncedRef } from '@/composables/core/useDebouncedRef'
import { provideTypographyScope } from '@/composables/core/useTypographyScope'
import { ACTIVE_STATUS_FILTER_OPTIONS } from '@/constants/status'

provideTypographyScope('pilot')

const props = defineProps({
  search: {
    type: String,
    default: '',
  },
  isActive: {
    type: Boolean,
    default: null,
  },
  loading: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:search', 'update:isActive', 'refresh'])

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

const statusValue = computed({
  get: () => {
    if (props.isActive === null || props.isActive === undefined) return ''
    return String(props.isActive)
  },
  set: (value) => {
    emit('update:isActive', value === '' ? null : value === 'true')
  },
})
</script>

<template>
  <BaseSearchToolbar
    v-model="term"
    label="Cari kode atau nama poliklinik"
    placeholder="Cari kode atau nama poliklinik..."
    :loading="loading"
    @refresh="emit('refresh')"
  >
    <template #filters>
      <select
        v-model="statusValue"
        aria-label="Filter status aktif"
        :disabled="loading"
        :class="[fieldControlClass({ typography: 'pilot' }), 'w-full min-w-0 sm:w-44']"
      >
        <option value="">Semua Status</option>
        <option v-for="opt in ACTIVE_STATUS_FILTER_OPTIONS" :key="opt.value" :value="opt.value">
          {{ opt.label }}
        </option>
      </select>
    </template>
  </BaseSearchToolbar>
</template>
