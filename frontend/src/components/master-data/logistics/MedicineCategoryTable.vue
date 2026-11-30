<script setup>
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import {
  formatCategoryDescription,
  formatCategoryName,
  formatCategorySummary,
} from './medicine-category.helpers'

defineProps({
  items: {
    type: Array,
    required: true,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  /** Nomor urut baris pertama dikurangi 1, untuk kolom "No" lintas halaman. */
  offset: {
    type: Number,
    default: 0,
  },
  sort: {
    type: Object,
    default: () => ({ column: 'name', direction: 'asc' }),
  },
})

const emit = defineEmits(['edit', 'delete', 'sort'])

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'name', label: 'Nama', sortable: true, class: 'min-w-48' },
  { key: 'description', label: 'Deskripsi', class: 'min-w-56 max-w-96' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]
</script>

<template>
  <BaseDataTable
    :columns="columns"
    :rows="items"
    :loading="loading"
    :sort-column="sort?.column || ''"
    :sort-direction="sort?.direction || 'asc'"
    caption="Daftar kategori obat"
    @sort="emit('sort', $event)"
  >
    <template #cell-no="{ index }">
      <span class="text-fg-muted tabular-nums">{{ offset + index + 1 }}</span>
    </template>

    <template #cell-name="{ row }">
      <span class="font-medium text-fg">{{ formatCategoryName(row) }}</span>
    </template>

    <template #cell-description="{ row }">
      <span class="block truncate text-fg-muted" :title="row.description || ''">
        {{ formatCategoryDescription(row) }}
      </span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatCategorySummary(row)"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
