<script setup>
import { computed } from 'vue';
import { Ban } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseRowActions from '@/components/ui/BaseRowActions.vue';
import GoodsIssueStatusBadge from './GoodsIssueStatusBadge.vue';
import {
  formatGoodsIssueDate,
  formatGoodsIssueRowLabel,
  getGoodsIssuePurposeDisplay,
  resolveGoodsIssueStatusCode
} from './goodsIssue.helpers';

const props = defineProps({
  items: {
    type: Array,
    required: true
  },
  paginationInfo: {
    type: Object,
    default: null
  },
  loading: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['view', 'edit', 'cancel', 'delete']);

const columns = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-16' },
  { key: 'issue_date', label: 'Tanggal', class: 'min-w-36 whitespace-nowrap' },
  { key: 'officer_name', label: 'Petugas', class: 'min-w-44' },
  { key: 'purpose', label: 'Keperluan', class: 'min-w-52' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-32' }
];

const rowOffset = computed(() => {
  if (props.paginationInfo && Number(props.paginationInfo.from) > 0) {
    return Number(props.paginationInfo.from) - 1;
  }
  const page = Number(props.paginationInfo?.current_page) || 1;
  const perPage = Number(props.paginationInfo?.per_page) || 10;
  return (page - 1) * perPage;
});
</script>

<template>
  <BaseDataTable
    :columns="columns"
    :rows="items"
    :loading="loading"
    caption="Daftar pengeluaran barang nonpenjualan logistik"
  >
    <template #cell-no="{ index }">
      <span class="font-medium text-fg-muted tabular-nums">
        {{ rowOffset + index + 1 }}
      </span>
    </template>

    <template #cell-issue_date="{ row }">
      <span class="font-medium whitespace-nowrap text-fg tabular-nums">
        {{ formatGoodsIssueDate(row) }}
      </span>
    </template>

    <template #cell-officer_name="{ row }">
      <span class="font-semibold text-fg">
        {{ row.officerName || row.officer_name || '-' }}
      </span>
    </template>

    <template #cell-purpose="{ row }">
      <div class="flex items-center justify-between gap-2">
        <span class="text-fg-muted">
          {{ getGoodsIssuePurposeDisplay(row) }}
        </span>
        <GoodsIssueStatusBadge
          v-if="row.status"
          :value="row.status"
          type="status"
        />
      </div>
    </template>

    <template #cell-actions="{ row }">
      <BaseRowActions
        :item-label="formatGoodsIssueRowLabel(row)"
        :show-view="true"
        :show-edit="resolveGoodsIssueStatusCode(row) === 'draft'"
        :show-delete="resolveGoodsIssueStatusCode(row) === 'draft'"
        view-title="Lihat Detail Pengeluaran"
        edit-title="Edit Pengeluaran"
        delete-title="Hapus Pengeluaran"
        @view="emit('view', row)"
        @edit="emit('edit', row)"
        @delete="emit('delete', row)"
      >
        <template v-if="resolveGoodsIssueStatusCode(row) === 'completed'" #append>
          <BaseButton
            variant="ghost"
            size="icon"
            :aria-label="`Batalkan Pengeluaran ${formatGoodsIssueRowLabel(row)}`"
            title="Batalkan Pengeluaran"
            @click="emit('cancel', row)"
          >
            <template #icon>
              <Ban class="size-4 text-warning-strong" aria-hidden="true" />
            </template>
          </BaseButton>
        </template>
      </BaseRowActions>
    </template>

    <template #empty>
      <slot name="empty" />
    </template>
  </BaseDataTable>
</template>
