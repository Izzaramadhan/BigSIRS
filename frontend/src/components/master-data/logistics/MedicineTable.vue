<script setup>
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import {
  formatMedicineCode,
  formatMedicineDescription,
  formatMedicineKfaCode,
  formatMedicineName,
  formatMedicineRelation,
} from './medicine.helpers'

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
  { key: 'code', label: 'Kode', sortable: true, class: 'w-28 whitespace-nowrap' },
  { key: 'name', label: 'Nama', sortable: true, class: 'min-w-44' },
  { key: 'unit', label: 'Satuan', class: 'min-w-28 whitespace-nowrap' },
  { key: 'category', label: 'Kategori', class: 'min-w-32 whitespace-nowrap' },
  { key: 'classification', label: 'Golongan', class: 'min-w-32 whitespace-nowrap' },
  { key: 'route', label: 'Rute', class: 'min-w-28 whitespace-nowrap' },
  { key: 'generic', label: 'Generik', class: 'min-w-32 whitespace-nowrap' },
  { key: 'kfa_code', label: 'Kode KFA', class: 'w-28 whitespace-nowrap' },
  { key: 'description', label: 'Deskripsi', class: 'min-w-40 max-w-64' },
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
    caption="Daftar obat"
    @sort="emit('sort', $event)"
  >
    <template #cell-no="{ index }">
      <span class="text-fg-muted tabular-nums">{{ offset + index + 1 }}</span>
    </template>

    <template #cell-code="{ row }">
      <span class="font-mono text-xs font-medium text-fg">{{ formatMedicineCode(row) }}</span>
    </template>

    <template #cell-name="{ row }">
      <span class="font-medium text-fg">{{ formatMedicineName(row) }}</span>
    </template>

    <template #cell-unit="{ row }">
      <span class="text-fg">{{ formatMedicineRelation(row, 'unit') }}</span>
    </template>

    <template #cell-category="{ row }">
      <span class="text-fg-muted">{{ formatMedicineRelation(row, 'category') }}</span>
    </template>

    <template #cell-classification="{ row }">
      <span class="text-fg-muted">{{ formatMedicineRelation(row, 'classification') }}</span>
    </template>

    <template #cell-route="{ row }">
      <span class="text-fg-muted">{{ formatMedicineRelation(row, 'route') }}</span>
    </template>

    <template #cell-generic="{ row }">
      <span class="text-fg-muted">{{ formatMedicineRelation(row, 'generic') }}</span>
    </template>

    <template #cell-kfa_code="{ row }">
      <span class="font-mono text-xs text-fg-muted">{{ formatMedicineKfaCode(row) }}</span>
    </template>

    <template #cell-description="{ row }">
      <span class="block truncate text-fg-muted" :title="row.description || ''">
        {{ formatMedicineDescription(row) }}
      </span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatMedicineName(row)"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
