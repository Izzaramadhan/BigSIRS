<script setup>
import { ListChecks, Printer } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseRowActions from '@/components/ui/BaseRowActions.vue';
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { PER_PAGE_OPTIONS, formatRupiah } from './goodsIssue.helpers';

const detailColumns = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'medicine_name', label: 'Nama Sediaan', class: 'min-w-48' },
  { key: 'unit_price', label: 'Harga Jual', align: 'right', class: 'w-32 whitespace-nowrap' },
  { key: 'quantity', label: 'Jumlah', align: 'center', class: 'w-24 whitespace-nowrap' },
  { key: 'subtotal', label: 'Sub Total', align: 'right', class: 'w-36 whitespace-nowrap' },
  { key: 'warehouse_name', label: 'Gudang', class: 'min-w-36' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28 print:hidden' }
];

defineProps({
  issue: {
    type: Object,
    required: true
  },
  isDraft: {
    type: Boolean,
    default: false
  },
  isCompleted: {
    type: Boolean,
    default: false
  },
  submitting: {
    type: Boolean,
    default: false
  },
  loading: {
    type: Boolean,
    default: false
  },
  canFinalize: {
    type: Boolean,
    default: false
  },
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
  from: {
    type: Number,
    default: 0
  },
  to: {
    type: Number,
    default: 0
  },
  calculatedTotal: {
    type: Number,
    default: 0
  }
});

const emit = defineEmits([
  'update:recordsPerPage',
  'update:searchQuery',
  'page-change',
  'edit-item',
  'delete-item',
  'back',
  'open-cancel',
  'finalize',
  'print'
]);
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface print:border-0">
    <header class="flex items-center gap-2 border-b border-line bg-canvas px-5 py-3.5 print:bg-transparent print:px-0">
      <ListChecks class="size-4 text-primary-strong print:hidden" aria-hidden="true" />
      <h3 class="text-sm font-semibold text-fg">DETAIL LIST DATA</h3>
    </header>

    <!-- Search & Per-Page Toolbar -->
    <div class="flex flex-col gap-3 border-b border-line px-5 py-3.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between print:hidden">
      <label for="detail-records-select" class="flex items-center gap-2 text-sm text-fg-muted">
        <span>Tampilkan</span>
        <select
          id="detail-records-select"
          :value="recordsPerPage"
          :class="[fieldControlClass(), 'w-auto']"
          @change="emit('update:recordsPerPage', Number($event.target.value))"
        >
          <option v-for="size in PER_PAGE_OPTIONS" :key="size" :value="size">
            {{ size }}
          </option>
        </select>
        <span>data</span>
      </label>

      <BaseSearchInput
        id="detail-search-input"
        :model-value="searchQuery"
        label="Cari sediaan detail"
        placeholder="Cari sediaan..."
        @update:model-value="emit('update:searchQuery', $event)"
      />
    </div>

    <BaseDataTable
      :columns="detailColumns"
      :rows="items"
      :loading="false"
      row-key="id"
      caption="Daftar detail sediaan pengeluaran barang"
    >
      <template #cell-no="{ index }">
        <span class="font-medium text-fg-muted tabular-nums">
          {{ (currentPage - 1) * recordsPerPage + index + 1 }}
        </span>
      </template>

      <template #cell-medicine_name="{ row }">
        <div class="font-semibold text-fg">
          {{ row.medicineName || row.medicine_name || row.name }}
        </div>
        <div class="text-xs text-fg-muted">
          {{ row.unit || row.medicineUnit || 'Unit' }}
        </div>
      </template>

      <template #cell-unit_price="{ row }">
        <span class="font-medium text-fg tabular-nums">
          {{ row.formattedPrice || formatRupiah(row.unitPrice || row.price || row.unit_price) }}
        </span>
      </template>

      <template #cell-quantity="{ row }">
        <span class="font-bold text-fg tabular-nums">
          {{ Number(row.quantity) }}
        </span>
      </template>

      <template #cell-subtotal="{ row }">
        <span class="font-bold text-fg tabular-nums">
          {{ row.formattedSubtotal || formatRupiah(row.subtotal) }}
        </span>
      </template>

      <template #cell-warehouse_name="{ row }">
        <span class="text-fg">
          {{ row.warehouseName || row.warehouse_name || '-' }}
        </span>
      </template>

      <template #cell-actions="{ row }">
        <BaseRowActions
          v-if="isDraft"
          :item-label="row.medicineName || row.medicine_name || row.name || 'Sediaan'"
          :show-edit="true"
          :show-delete="true"
          edit-title="Edit Jumlah"
          delete-title="Hapus Sediaan"
          @edit="emit('edit-item', row)"
          @delete="emit('delete-item', row)"
        />
        <span v-else class="text-xs text-fg-muted">Terkunci</span>
      </template>

      <template #empty>
        <p class="py-6 text-center text-sm text-fg-muted">
          Belum ada detail sediaan yang ditambahkan pada dokumen pengeluaran ini.
        </p>
      </template>
    </BaseDataTable>

    <!-- Total Summary Bar -->
    <div class="flex items-center justify-end gap-4 border-t border-line bg-canvas px-5 py-3.5 text-sm print:bg-transparent print:px-0">
      <span class="font-bold text-fg">Total :</span>
      <span class="text-base font-bold text-fg tabular-nums">
        {{ formatRupiah(calculatedTotal) }}
      </span>
    </div>

    <!-- Pagination -->
    <div v-if="totalItems > 0" class="border-t border-line px-5 py-3.5 print:hidden">
      <BasePagination
        :page="currentPage"
        :last-page="totalPages"
        :total="totalItems"
        :from="from"
        :to="to"
        @change="emit('page-change', $event)"
      />
    </div>

    <!-- Card Footer -->
    <div class="flex flex-col gap-3 border-t border-line bg-canvas px-5 py-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between print:hidden">
      <BaseButton variant="secondary" @click="emit('back')">
        Tutup
      </BaseButton>

      <div class="flex flex-wrap items-center gap-2.5">
        <BaseButton
          v-if="isDraft || isCompleted"
          variant="secondary"
          class="btn-cancel-doc"
          :disabled="submitting"
          @click="emit('open-cancel')"
        >
          Batalkan Pengeluaran
        </BaseButton>

        <BaseButton
          v-if="isDraft"
          class="btn-finalize"
          :loading="submitting"
          :disabled="!canFinalize"
          :title="issue.items?.length ? 'Finalisasi dokumen dan kurangi stok gudang' : 'Tambahkan minimal 1 item sediaan sebelum finalisasi'"
          @click="emit('finalize')"
        >
          {{ submitting ? 'Memproses...' : 'Finalisasi Pengeluaran' }}
        </BaseButton>

        <BaseButton
          variant="secondary"
          class="btn-print-nota"
          :disabled="loading || !issue"
          @click="emit('print')"
        >
          <template #icon><Printer class="size-4" aria-hidden="true" /></template>
          Print Bukti Pengeluaran
        </BaseButton>
      </div>
    </div>
  </section>
</template>
