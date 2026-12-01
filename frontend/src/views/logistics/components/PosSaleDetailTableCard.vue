<script setup>
import { List, Printer, X } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseRowActions from '@/components/ui/BaseRowActions.vue';
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { getPosSaleItemUnitPrice } from './posSale.helpers';

const detailColumns = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'medicine', label: 'Nama Sediaan', class: 'min-w-48' },
  { key: 'price', label: 'Harga Jual', align: 'right', class: 'whitespace-nowrap' },
  { key: 'quantity', label: 'Jumlah', align: 'center', class: 'w-24 whitespace-nowrap' },
  { key: 'subtotal', label: 'Sub Total', align: 'right', class: 'whitespace-nowrap' },
  { key: 'warehouse', label: 'Gudang', class: 'min-w-36' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28 print:hidden' }
];

defineProps({
  items: {
    type: Array,
    default: () => []
  },
  totalItems: {
    type: Number,
    default: 0
  },
  recordsPerPage: {
    type: Number,
    default: 10
  },
  searchQuery: {
    type: String,
    default: ''
  },
  currentPage: {
    type: Number,
    default: 1
  },
  totalPages: {
    type: Number,
    default: 1
  },
  offset: {
    type: Number,
    default: 0
  },
  calculatedTotal: {
    type: Number,
    default: 0
  },
  formatRupiah: {
    type: Function,
    required: true
  }
});

const emit = defineEmits([
  'update:recordsPerPage',
  'update:searchQuery',
  'page-change',
  'edit-item',
  'delete-item',
  'back',
  'print'
]);
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface print:rounded-none print:border-0">
    <header class="flex items-center gap-2.5 border-b border-line bg-canvas px-4 py-3 print:border-b-2 print:border-fg print:bg-transparent print:px-0">
      <List class="size-4 text-primary-strong print:hidden" aria-hidden="true" />
      <h2 class="text-sm font-semibold text-fg">DETAIL LIST DATA</h2>
    </header>

    <div class="flex flex-col gap-4 p-4 print:px-0">
      <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <div class="flex items-center gap-2 text-sm text-fg-muted">
          <label for="detail-records-select" class="font-medium text-fg">Baris per halaman:</label>
          <select
            id="detail-records-select"
            :value="recordsPerPage"
            aria-label="Jumlah baris detail per halaman"
            :class="[fieldControlClass(), 'w-auto py-2 pr-8 pl-3']"
            @change="emit('update:recordsPerPage', Number($event.target.value))"
          >
            <option :value="10">10</option>
            <option :value="25">25</option>
            <option :value="50">50</option>
          </select>
        </div>

        <div class="w-full sm:w-64">
          <BaseSearchInput
            :model-value="searchQuery"
            label="Cari sediaan"
            placeholder="Cari sediaan..."
            @update:model-value="emit('update:searchQuery', $event)"
          />
        </div>
      </div>

      <BaseDataTable
        :columns="detailColumns"
        :rows="items"
        caption="Daftar detail sediaan penjualan bebas"
      >
        <template #cell-no="{ index }">
          <span class="font-medium text-fg-muted tabular-nums">{{ offset + index + 1 }}</span>
        </template>

        <template #cell-medicine="{ row }">
          <div class="flex flex-col">
            <span class="font-semibold text-fg">
              {{ row.medicineName || row.medicine_name || row.name }}
            </span>
            <span class="text-xs text-fg-muted">{{ row.unit || 'Unit' }}</span>
          </div>
        </template>

        <template #cell-price="{ row }">
          <span class="font-medium text-fg tabular-nums whitespace-nowrap">
            {{ row.formattedPrice || formatRupiah(getPosSaleItemUnitPrice(row)) }}
          </span>
        </template>

        <template #cell-quantity="{ row }">
          <span class="font-bold text-fg tabular-nums">{{ Number(row.quantity) }}</span>
        </template>

        <template #cell-subtotal="{ row }">
          <span class="font-bold text-fg tabular-nums whitespace-nowrap">
            {{ row.formattedSubtotal || formatRupiah(row.subtotal) }}
          </span>
        </template>

        <template #cell-warehouse="{ row }">
          <span class="text-fg">{{ row.warehouseName || row.warehouse_name || 'Gudang Utama' }}</span>
        </template>

        <template #cell-actions="{ row }">
          <div class="print:hidden">
            <BaseRowActions
              :item-label="row.medicineName || row.medicine_name || row.name || 'Sediaan'"
              :show-view="false"
              :show-edit="true"
              :show-delete="true"
              edit-title="Edit Jumlah"
              delete-title="Hapus Sediaan"
              @edit="emit('edit-item', row)"
              @delete="emit('delete-item', row)"
            />
          </div>
        </template>

        <template #empty>
          <BaseListState
            :filtered="Boolean(searchQuery && searchQuery.trim())"
            :framed="false"
            empty-title="Belum ada detail sediaan"
            empty-description="Belum ada detail sediaan yang ditambahkan pada transaksi ini."
            empty-search-title="Sediaan tidak ditemukan"
            empty-search-description="Tidak ada sediaan yang sesuai dengan kata kunci pencarian."
            @reset="emit('update:searchQuery', '')"
          />
        </template>
      </BaseDataTable>

      <div class="flex items-center justify-between rounded-xl border border-line bg-canvas px-4 py-3 print:rounded-none print:border-t-2 print:border-r-0 print:border-b-0 print:border-l-0 print:border-fg print:bg-transparent">
        <span class="text-sm font-bold text-fg">Total :</span>
        <span class="text-base font-bold text-primary-strong tabular-nums print:text-lg print:text-fg">
          {{ formatRupiah(calculatedTotal) }}
        </span>
      </div>

      <div class="print:hidden">
        <BasePagination
          :page="currentPage"
          :last-page="totalPages"
          :total="totalItems"
          :from="totalItems > 0 ? (currentPage - 1) * recordsPerPage + 1 : 0"
          :to="Math.min(currentPage * recordsPerPage, totalItems)"
          @change="emit('page-change', $event)"
        />
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4 print:hidden">
        <BaseButton variant="secondary" @click="emit('back')">
          <template #icon><X class="size-4" aria-hidden="true" /></template>
          Tutup
        </BaseButton>

        <BaseButton variant="primary" @click="emit('print')">
          <template #icon><Printer class="size-4" aria-hidden="true" /></template>
          Print Nota
        </BaseButton>
      </div>
    </div>
  </section>
</template>
