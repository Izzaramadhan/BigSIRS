<script setup>
import { computed } from 'vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'

const props = defineProps({
  items: {
    type: Array,
    required: true,
  },
  pagination: {
    type: Object,
    required: true,
  },
  loading: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['edit', 'delete'])

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'name', label: 'Nama', class: 'min-w-48' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]

const offset = computed(() => {
  const currentPage = props.pagination?.current_page || props.pagination?.currentPage || 1
  const perPage =
    typeof props.pagination?.per_page === 'number'
      ? props.pagination.per_page
      : typeof props.pagination?.perPage === 'number'
        ? props.pagination.perPage
        : 10
  return (currentPage - 1) * perPage
})
</script>

<template>
  <BaseDataTable :columns="columns" :rows="items" :loading="loading" caption="Daftar penanganan lanjutan">
    <template #cell-no="{ index }">
      <span class="text-fg-muted">{{ offset + index + 1 }}</span>
    </template>

    <template #cell-name="{ row }">
      <span class="font-medium text-fg">{{ row.name }}</span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="row.name"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      />
    </template>
  </BaseDataTable>
</template>
