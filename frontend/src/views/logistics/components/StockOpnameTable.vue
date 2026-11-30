<script setup>
import { computed } from 'vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseRowActions from '@/components/ui/BaseRowActions.vue';
import {
  formatBatchNumber,
  formatExpirationDisplay,
  formatMedicineName,
  formatRupiah,
  formatStockQuantity,
  formatStockRowEditLabel,
  formatUnitName,
  formatWarehouseName,
  getExpirationBadgeTone
} from './stockOpname.helpers';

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

const emit = defineEmits(['edit']);

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'warehouse', label: 'Gudang', class: 'min-w-36 whitespace-nowrap' },
  { key: 'medicine', label: 'Nama Sediaan', class: 'min-w-48' },
  { key: 'unit', label: 'Satuan', class: 'min-w-28 whitespace-nowrap' },
  { key: 'batch_number', label: 'No. Batch', class: 'min-w-32 whitespace-nowrap' },
  { key: 'expiration_date', label: 'Tgl. Kadaluarsa', class: 'min-w-36 whitespace-nowrap' },
  { key: 'selling_price', label: 'Harga Jual', align: 'right', class: 'min-w-32 whitespace-nowrap' },
  { key: 'stock', label: 'Stok', align: 'right', class: 'min-w-24 whitespace-nowrap' },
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
    caption="Daftar saldo stok opname logistik"
  >
    <template #cell-no="{ index }">
      <span class="text-fg-muted tabular-nums">{{ rowOffset + index + 1 }}</span>
    </template>

    <template #cell-warehouse="{ row }">
      <span class="font-medium text-fg">
        {{ formatWarehouseName(row) }}
      </span>
    </template>

    <template #cell-medicine="{ row }">
      <div class="flex flex-col gap-0.5">
        <span class="font-medium text-fg">
          {{ formatMedicineName(row) }}
        </span>
        <span
          v-if="row.medicine?.code || row.medicine_code"
          class="font-mono text-xs text-fg-muted"
        >
          {{ row.medicine?.code || row.medicine_code }}
        </span>
      </div>
    </template>

    <template #cell-unit="{ row }">
      <BaseBadge tone="neutral" size="sm">
        {{ formatUnitName(row) }}
      </BaseBadge>
    </template>

    <template #cell-batch_number="{ row }">
      <span class="font-mono text-xs text-fg">
        {{ formatBatchNumber(row) }}
      </span>
    </template>

    <template #cell-expiration_date="{ row }">
      <BaseBadge :tone="getExpirationBadgeTone(row)" size="sm">
        {{ formatExpirationDisplay(row) }}
      </BaseBadge>
    </template>

    <template #cell-selling_price="{ row }">
      <span class="font-medium text-fg tabular-nums">
        {{ formatRupiah(row.selling_price ?? row.sellingPrice) }}
      </span>
    </template>

    <template #cell-stock="{ row }">
      <span class="font-semibold text-primary-strong tabular-nums">
        {{ formatStockQuantity(row.stock ?? row.quantity) }}
      </span>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatStockRowEditLabel(row)"
        :show-delete="false"
        edit-title="Edit Stok Opname"
        @edit="emit('edit', row)"
      />
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
