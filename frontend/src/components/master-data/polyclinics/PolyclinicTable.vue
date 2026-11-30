<script setup>
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import { provideTypographyScope } from '@/composables/core/useTypographyScope'
import {
  formatPolyclinicCode,
  formatPolyclinicName,
  formatPolyclinicQuota,
  formatPolyclinicServiceType,
  formatPolyclinicSummary,
  formatPolyclinicWarehouse,
} from './polyclinic.helpers'

provideTypographyScope('pilot')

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
  { key: 'code', label: 'Kode', class: 'w-32 whitespace-nowrap' },
  { key: 'name', label: 'Nama Poliklinik', class: 'min-w-44' },
  { key: 'service_type', label: 'Jenis Layanan', class: 'w-40 whitespace-nowrap' },
  { key: 'warehouse', label: 'Gudang Default', class: 'min-w-44' },
  { key: 'is_active', label: 'Status', align: 'center', class: 'w-28' },
  { key: 'quota', label: 'Kuota', align: 'right', class: 'w-24 whitespace-nowrap' },
  { key: 'jkn_quota', label: 'Kuota JKN', align: 'right', class: 'w-28 whitespace-nowrap' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]
</script>

<template>
  <BaseDataTable :columns="columns" :rows="items" :loading="loading" caption="Daftar poliklinik">
    <template #cell-no="{ index }">
      <span class="text-type-ui font-normal text-fg-muted tabular-nums">{{ offset + index + 1 }}</span>
    </template>

    <template #cell-code="{ row }">
      <span class="font-type-mono text-type-ui font-normal text-fg">{{
        formatPolyclinicCode(row)
      }}</span>
    </template>

    <template #cell-name="{ row }">
      <span class="text-type-ui font-normal text-fg">{{ formatPolyclinicName(row) }}</span>
    </template>

    <template #cell-service_type="{ row }">
      <span class="text-type-ui font-normal text-fg">{{ formatPolyclinicServiceType(row) }}</span>
    </template>

    <template #cell-warehouse="{ row }">
      <span class="text-type-ui font-normal text-fg-muted">{{
        formatPolyclinicWarehouse(row)
      }}</span>
    </template>

    <template #cell-is_active="{ row }">
      <BaseBadge :tone="row.is_active ? 'success' : 'danger'">
        {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
      </BaseBadge>
    </template>

    <template #cell-quota="{ row }">
      <span class="text-type-ui font-normal text-fg tabular-nums">{{
        formatPolyclinicQuota(row.quota)
      }}</span>
    </template>

    <template #cell-jkn_quota="{ row }">
      <span class="text-type-ui font-normal text-fg tabular-nums">{{
        formatPolyclinicQuota(row.jkn_quota)
      }}</span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatPolyclinicSummary(row)"
        delete-title="Arsipkan"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
