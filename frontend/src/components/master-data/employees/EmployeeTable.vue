<script setup>
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import {
  formatEmployeeCode,
  formatEmployeeName,
  formatEmployeePosition,
  resolveEmployeeDisplayName,
} from './employee.helpers'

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
  { key: 'code', label: 'NIP / ID', class: 'w-44 min-w-36' },
  { key: 'name', label: 'Nama Pegawai', class: 'min-w-48' },
  { key: 'position', label: 'Jabatan', class: 'min-w-40' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]
</script>

<template>
  <BaseDataTable :columns="columns" :rows="items" :loading="loading" caption="Daftar pegawai">
    <template #cell-no="{ index }">
      <span class="text-fg-muted">{{ offset + index + 1 }}</span>
    </template>

    <template #cell-code="{ row }">
      <span class="font-medium text-fg">{{ formatEmployeeCode(row) }}</span>
    </template>

    <template #cell-name="{ row }">
      <span class="font-medium text-fg">{{ formatEmployeeName(row) }}</span>
    </template>

    <template #cell-position="{ row }">
      <span class="text-fg-muted">{{ formatEmployeePosition(row) }}</span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="resolveEmployeeDisplayName(row)"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
