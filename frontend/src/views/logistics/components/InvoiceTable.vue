<script setup>
import { computed } from 'vue';
import { Download } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseRowActions from '@/components/ui/BaseRowActions.vue';
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import InvoiceStatusBadge from './InvoiceStatusBadge.vue';
import { PER_PAGE_OPTIONS, formatInvoiceRowLabel } from './invoice.helpers';

const props = defineProps({
  items: {
    type: Array,
    required: true
  },
  paginationInfo: {
    type: Object,
    required: true
  },
  sort: {
    type: Object,
    required: true
  },
  searchQuery: {
    type: String,
    default: ''
  },
  loading: {
    type: Boolean,
    default: false
  },
  error: {
    type: String,
    default: ''
  },
  formatRupiah: {
    type: Function,
    required: true
  },
  formatDateIndo: {
    type: Function,
    required: true
  },
  isOverdue: {
    type: Function,
    required: true
  },
  getDueStatusText: {
    type: Function,
    required: true
  }
});

const emit = defineEmits([
  'view',
  'edit',
  'delete',
  'sort',
  'page-change',
  'per-page-change',
  'search-change',
  'reset-filter',
  'export',
  'add',
  'retry'
]);

const columns = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'invoiceDate', label: 'Tanggal Faktur', sortable: true, class: 'min-w-32 whitespace-nowrap' },
  { key: 'invoiceNumber', label: 'Nomor Faktur', sortable: true, class: 'min-w-44' },
  { key: 'supplierName', label: 'Supplier', class: 'min-w-48' },
  { key: 'totalAmount', label: 'Total (IDR)', sortable: true, align: 'right', class: 'w-36 whitespace-nowrap' },
  { key: 'status', label: 'Status', class: 'w-36 whitespace-nowrap' },
  { key: 'dueDate', label: 'Jatuh Tempo', sortable: true, class: 'min-w-40 whitespace-nowrap' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-32' }
];

const rowOffset = computed(() => {
  const currentPage = props.paginationInfo?.current_page || 1;
  const perPage = props.paginationInfo?.per_page || 10;
  return (currentPage - 1) * perPage;
});

const handlePerPageChange = (event) => {
  emit('per-page-change', Number(event.target.value));
};
</script>

<template>
  <section aria-label="Daftar data faktur" class="flex flex-col gap-4">
    <!-- Toolbar: Per page, counter, search in results, and export -->
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-3">
      <div class="flex flex-wrap items-center gap-3 text-sm text-fg-muted">
        <div class="flex items-center gap-2">
          <label for="per-page-select" class="font-medium text-fg">Baris per halaman:</label>
          <select
            id="per-page-select"
            :value="paginationInfo.per_page || 10"
            aria-label="Jumlah baris per halaman"
            :disabled="loading"
            :class="[fieldControlClass(), 'w-auto py-2 pr-8 pl-3']"
            @change="handlePerPageChange"
          >
            <option v-for="size in PER_PAGE_OPTIONS" :key="size" :value="size">
              {{ size }}
            </option>
          </select>
        </div>

        <span class="text-xs sm:text-sm tabular-nums">
          Menampilkan {{ paginationInfo.from || 0 }}–{{ paginationInfo.to || 0 }} dari {{ paginationInfo.total || 0 }} faktur
        </span>
      </div>

      <div class="flex w-full flex-wrap items-center justify-end gap-2 sm:w-auto">
        <div class="w-full sm:w-64">
          <BaseSearchInput
            :model-value="searchQuery"
            label="Cari dalam hasil"
            placeholder="Cari dalam hasil..."
            @update:model-value="emit('search-change', $event)"
          />
        </div>

        <BaseButton
          variant="secondary"
          size="md"
          title="Ekspor Data Faktur"
          :disabled="loading"
          @click="emit('export')"
        >
          <template #icon><Download class="size-4" aria-hidden="true" /></template>
          Ekspor
        </BaseButton>
      </div>
    </div>

    <!-- BaseDataTable -->
    <BaseDataTable
      :columns="columns"
      :rows="error ? [] : items"
      :loading="loading"
      :sort-column="sort.column"
      :sort-direction="sort.direction"
      caption="Daftar faktur pembelian obat dan sediaan farmasi"
      @sort="emit('sort', $event)"
    >
      <template #cell-no="{ index }">
        <span class="font-medium text-fg-muted tabular-nums">{{ rowOffset + index + 1 }}</span>
      </template>

      <template #cell-invoiceDate="{ row }">
        <span class="font-medium text-fg whitespace-nowrap">{{ formatDateIndo(row.invoiceDate) }}</span>
      </template>

      <template #cell-invoiceNumber="{ row }">
        <div class="flex flex-col">
          <span class="font-semibold text-fg">{{ row.invoiceNumber }}</span>
          <span class="text-xs text-fg-muted">Ref: {{ row.referenceNumber || '-' }}</span>
        </div>
      </template>

      <template #cell-supplierName="{ row }">
        <div class="flex flex-col">
          <span class="font-medium text-fg">{{ row.supplierName }}</span>
          <span v-if="row.supplierCity || row.supplierNpwp" class="text-xs text-fg-muted">
            <template v-if="row.supplierCity">{{ row.supplierCity }}</template>
            <template v-if="row.supplierCity && row.supplierNpwp"> • </template>
            <template v-if="row.supplierNpwp">NPWP: {{ row.supplierNpwp }}</template>
          </span>
        </div>
      </template>

      <template #cell-totalAmount="{ row }">
        <span class="font-bold text-fg tabular-nums whitespace-nowrap">{{ formatRupiah(row.totalAmount) }}</span>
      </template>

      <template #cell-status="{ row }">
        <InvoiceStatusBadge
          :status="row.status"
          :is-overdue="isOverdue(row.dueDate, row.status)"
        />
      </template>

      <template #cell-dueDate="{ row }">
        <template v-if="row.status === 'Lunas' || !row.dueDate">
          <span class="text-fg-muted">-</span>
        </template>
        <template v-else>
          <div class="flex flex-col gap-0.5">
            <span
              class="font-medium whitespace-nowrap"
              :class="isOverdue(row.dueDate, row.status) ? 'text-danger-strong' : 'text-fg'"
            >
              {{ formatDateIndo(row.dueDate) }}
            </span>
            <span
              v-if="getDueStatusText(row)"
              class="text-xs"
              :class="isOverdue(row.dueDate, row.status) ? 'text-danger-strong' : 'text-fg-muted'"
            >
              {{ getDueStatusText(row) }}
            </span>
          </div>
        </template>
      </template>

      <template #cell-actions="{ row }">
        <BaseRowActions
          :item-label="formatInvoiceRowLabel(row)"
          :show-view="true"
          :show-edit="true"
          :show-delete="true"
          view-title="Lihat Detail"
          edit-title="Edit"
          delete-title="Hapus"
          @view="emit('view', row)"
          @edit="emit('edit', row)"
          @delete="emit('delete', row)"
        />
      </template>

      <template #empty>
        <BaseListState
          :error="error"
          :filtered="Boolean(searchQuery && searchQuery.trim())"
          :framed="false"
          empty-title="Data Faktur Tidak Ditemukan"
          empty-description="Belum ada data faktur yang tercatat."
          empty-search-title="Data Faktur Tidak Ditemukan"
          empty-search-description="Tidak ada data faktur yang sesuai dengan kriteria filter atau pencarian."
          add-text="Tambah Faktur Baru"
          @retry="emit('retry')"
          @reset="emit('reset-filter')"
          @add="emit('add')"
        />
      </template>
    </BaseDataTable>

    <BasePagination
      :page="paginationInfo.current_page || 1"
      :last-page="paginationInfo.last_page || 1"
      :total="paginationInfo.total || 0"
      :from="paginationInfo.from || 0"
      :to="paginationInfo.to || 0"
      :disabled="loading"
      @change="emit('page-change', $event)"
    />
  </section>
</template>
