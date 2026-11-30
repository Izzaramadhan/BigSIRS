<script setup>
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import { EMPTY } from './logistics.helpers'
import {
  formatPackageName,
  formatPackagePrice,
  formatPackageSummary,
  getPackageMedicineNames,
} from './medicine-package.helpers'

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
  { key: 'name', label: 'Nama', sortable: true, class: 'min-w-44' },
  { key: 'price', label: 'Harga', sortable: true, align: 'right', class: 'w-36 whitespace-nowrap' },
  { key: 'medicines', label: 'Obat', class: 'min-w-64' },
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
    caption="Daftar paket obat"
    @sort="emit('sort', $event)"
  >
    <template #cell-no="{ index }">
      <span class="text-fg-muted tabular-nums">{{ offset + index + 1 }}</span>
    </template>

    <template #cell-name="{ row }">
      <span class="font-medium text-fg">{{ formatPackageName(row) }}</span>
    </template>

    <template #cell-price="{ row }">
      <span class="font-medium text-fg tabular-nums">{{ formatPackagePrice(row) }}</span>
    </template>

    <template #cell-medicines="{ row }">
      <div class="flex flex-wrap items-center gap-1.5">
        <template v-if="getPackageMedicineNames(row).length > 0">
          <BaseBadge
            v-for="(medName, idx) in getPackageMedicineNames(row).slice(0, 3)"
            :key="`${medName}-${idx}`"
            tone="neutral"
          >
            {{ medName }}
          </BaseBadge>
          <BaseBadge v-if="getPackageMedicineNames(row).length > 3" tone="primary">
            +{{ getPackageMedicineNames(row).length - 3 }} lainnya
          </BaseBadge>
        </template>
        <span v-else class="text-fg-muted">{{ EMPTY }}</span>
      </div>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatPackageSummary(row)"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
