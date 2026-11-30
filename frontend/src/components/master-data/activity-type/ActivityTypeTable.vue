<script setup>
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import {
  formatActivityTypeName,
  formatActivityTypeParent,
  formatActivityTypeSummary,
  hasParentActivityType,
} from './activity-type.helpers'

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
})

const emit = defineEmits(['edit', 'delete'])

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'name', label: 'Nama Jenis Kegiatan', class: 'min-w-56' },
  { key: 'parent', label: 'Induk', class: 'min-w-48' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]
</script>

<template>
  <BaseDataTable :columns="columns" :rows="items" :loading="loading" caption="Daftar jenis kegiatan">
    <template #cell-no="{ index }">
      <span class="text-fg-muted">{{ offset + index + 1 }}</span>
    </template>

    <template #cell-name="{ row }">
      <span
        class="inline-block font-medium text-fg"
        :class="{ 'pl-5': hasParentActivityType(row) }"
      >
        {{ formatActivityTypeName(row) }}
      </span>
    </template>

    <template #cell-parent="{ row }">
      <span class="text-fg-muted">{{ formatActivityTypeParent(row) }}</span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatActivityTypeSummary(row)"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
