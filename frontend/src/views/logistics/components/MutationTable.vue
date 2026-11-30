<script setup>
import { computed } from 'vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseRowActions from '@/components/ui/BaseRowActions.vue';
import {
  formatMutationDate,
  formatMutationRowLabel,
  formatMutationWarehouse
} from './mutation.helpers';

const props = defineProps({
  items: {
    type: Array,
    required: true
  },
  paginationInfo: {
    type: Object,
    default: null
  },
  offset: {
    type: Number,
    default: 0
  },
  loading: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['view']);

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'mutation_date', label: 'Tanggal', class: 'min-w-44 whitespace-nowrap' },
  { key: 'source_warehouse', label: 'Gudang Asal', class: 'min-w-36 whitespace-nowrap' },
  { key: 'target_warehouse', label: 'Gudang Tujuan', class: 'min-w-36 whitespace-nowrap' },
  { key: 'notes', label: 'Catatan', class: 'min-w-52' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-24' }
];

const rowOffset = computed(() => {
  if (props.paginationInfo) {
    const page = props.paginationInfo.current_page || 1;
    const perPage = props.paginationInfo.per_page || 10;
    return (page - 1) * perPage;
  }
  return props.offset;
});
</script>

<template>
  <BaseDataTable
    :columns="columns"
    :rows="items"
    :loading="loading"
    caption="Daftar mutasi barang antar gudang logistik"
  >
    <template #cell-no="{ index }">
      <span class="text-fg-muted tabular-nums">{{ rowOffset + index + 1 }}</span>
    </template>

    <template #cell-mutation_date="{ row }">
      <span class="text-fg-muted whitespace-nowrap">
        {{ formatMutationDate(row) }}
      </span>
    </template>

    <template #cell-source_warehouse="{ row }">
      <BaseBadge tone="primary" size="sm">
        {{ formatMutationWarehouse(row.sourceWarehouse) }}
      </BaseBadge>
    </template>

    <template #cell-target_warehouse="{ row }">
      <BaseBadge tone="success" size="sm">
        {{ formatMutationWarehouse(row.targetWarehouse) }}
      </BaseBadge>
    </template>

    <template #cell-notes="{ row }">
      <span class="block max-w-xs truncate text-fg-muted" :title="row.notes || '-'">
        {{ row.notes || '-' }}
      </span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatMutationRowLabel(row)"
        :show-view="true"
        :show-edit="false"
        :show-delete="false"
        view-title="Lihat Detail"
        @view="emit('view', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
