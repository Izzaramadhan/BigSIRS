<script setup>
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import { formatDoctorName, formatDoctorSpecialization } from './doctor.helpers'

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

const emit = defineEmits(['view', 'edit', 'delete'])

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'name', label: 'Nama Dokter', class: 'min-w-48' },
  { key: 'specialization', label: 'Spesialisasi', class: 'min-w-44' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-36' },
]
</script>

<template>
  <BaseDataTable :columns="columns" :rows="items" :loading="loading" caption="Daftar dokter">
    <template #cell-no="{ index }">
      <span class="text-fg-muted">{{ offset + index + 1 }}</span>
    </template>

    <template #cell-name="{ row }">
      <span class="font-medium text-fg">{{ formatDoctorName(row) }}</span>
    </template>

    <template #cell-specialization="{ row }">
      <span class="text-fg-muted">{{ formatDoctorSpecialization(row) }}</span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatDoctorName(row)"
        show-view
        view-title="Lihat detail"
        @view="emit('view', row)"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
