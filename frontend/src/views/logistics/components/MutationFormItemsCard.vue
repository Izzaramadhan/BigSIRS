<script setup>
import { ListChecks, Search, Trash2 } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { calculateMutationItemSubtotal, formatRupiah } from './mutation.helpers';

const sediaanColumns = [
  { key: 'name', label: 'Nama', class: 'min-w-48' },
  { key: 'unit', label: 'Satuan', class: 'w-28 whitespace-nowrap' },
  { key: 'quantity', label: 'Jumlah', class: 'w-44' },
  { key: 'price', label: 'Harga', class: 'w-36 whitespace-nowrap' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' }
];

defineProps({
  hasSourceWarehouse: {
    type: Boolean,
    default: false
  },
  searchQuery: {
    type: String,
    default: ''
  },
  isSearchFocused: {
    type: Boolean,
    default: false
  },
  loadingStocks: {
    type: Boolean,
    default: false
  },
  stockLoadError: {
    type: String,
    default: ''
  },
  itemWarningMessage: {
    type: String,
    default: ''
  },
  searchResults: {
    type: Array,
    default: () => []
  },
  items: {
    type: Array,
    default: () => []
  },
  itemsError: {
    type: String,
    default: ''
  },
  totalValue: {
    type: Number,
    default: 0
  },
  isSubmitting: {
    type: Boolean,
    default: false
  },
  getRowQuantityError: {
    type: Function,
    required: true
  }
});

const emit = defineEmits([
  'update:searchQuery',
  'update:isSearchFocused',
  'retry-stocks',
  'select-stock',
  'qty-change',
  'remove-item'
]);

const qtyInputId = (rowKey) => `mutation-qty-${rowKey}`;
const qtyErrorId = (rowKey) => `mutation-qty-err-${rowKey}`;
</script>

<template>
  <section class="rounded-xl border border-line bg-surface">
    <header class="flex items-center justify-between gap-2 border-b border-line bg-canvas px-4 py-3">
      <div class="flex items-center gap-2">
        <ListChecks class="size-4 text-primary-strong" aria-hidden="true" />
        <h3 class="text-sm font-semibold text-fg">List Sediaan</h3>
      </div>
      <BaseBadge tone="neutral" size="sm">{{ items.length }} sediaan</BaseBadge>
    </header>

    <div class="flex flex-col gap-4 p-4">
      <div class="relative">
        <BaseField
          id="search-sediaan"
          v-slot="field"
          label="Cari Sediaan"
          :hint="
            hasSourceWarehouse
              ? 'Ketik nama obat, kode sediaan, atau nomor batch pada gudang asal.'
              : 'Pilih Gudang Asal terlebih dahulu untuk mencari sediaan.'
          "
        >
          <div class="relative">
            <Search
              class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-fg-muted"
              aria-hidden="true"
            />
            <input
              :id="field.id"
              :value="searchQuery"
              type="text"
              autocomplete="off"
              placeholder="Masukkan Data Sediaan"
              :disabled="!hasSourceWarehouse || loadingStocks || isSubmitting"
              :aria-describedby="field['aria-describedby']"
              :aria-labelledby="field['aria-labelledby']"
              :class="fieldControlClass({ withIcon: true })"
              @input="emit('update:searchQuery', $event.target.value)"
              @focus="emit('update:isSearchFocused', true)"
            />
          </div>
        </BaseField>

        <BaseAlert v-if="stockLoadError" tone="danger" class="mt-2">
          {{ stockLoadError }}
          <template #action>
            <BaseButton
              variant="secondary"
              size="sm"
              :disabled="loadingStocks"
              @click="emit('retry-stocks')"
            >
              Coba Lagi
            </BaseButton>
          </template>
        </BaseAlert>

        <BaseAlert v-if="itemWarningMessage" tone="warning" class="mt-2">
          {{ itemWarningMessage }}
        </BaseAlert>

        <!-- Dropdown Search Results -->
        <div
          v-if="hasSourceWarehouse && (isSearchFocused || searchQuery) && searchQuery.trim()"
          class="mt-2 max-h-60 overflow-y-auto rounded-lg border border-line bg-surface shadow-lg"
        >
          <div v-if="loadingStocks" class="px-4 py-3 text-sm text-fg-muted">
            Memuat data stok sediaan...
          </div>
          <div v-else-if="searchResults.length === 0" class="px-4 py-3 text-sm text-fg-muted">
            Sediaan "{{ searchQuery }}" tidak ditemukan atau stok kosong di gudang ini.
          </div>
          <button
            v-for="stk in searchResults"
            v-else
            :key="stk.warehouseStockId || stk.id || `${stk.medicineId}-${stk.batchNumber || ''}`"
            type="button"
            class="dropdown-result-item flex w-full cursor-pointer flex-col items-start justify-between gap-2 border-0 border-b border-line bg-transparent px-4 py-2.5 text-left transition-colors last:border-b-0 hover:bg-canvas sm:flex-row sm:items-center sm:gap-3"
            @click="emit('select-stock', stk)"
          >
            <div class="min-w-0">
              <div class="truncate text-sm font-semibold text-fg">{{ stk.medicineName }}</div>
              <div class="text-xs text-fg-muted">
                {{ stk.medicineCode || '-' }} • Satuan: {{ stk.unit }}<template v-if="stk.batchNumber"> • Batch: {{ stk.batchNumber }}</template>
              </div>
            </div>
            <div class="flex shrink-0 items-center gap-2">
              <span class="text-xs font-semibold text-fg tabular-nums">
                {{ formatRupiah(stk.unitPrice) }}
              </span>
              <BaseBadge tone="primary" size="sm">
                Stok: {{ stk.availableStock }} {{ stk.unit }}
              </BaseBadge>
            </div>
          </button>
        </div>
      </div>

      <p v-if="itemsError" role="alert" class="text-xs text-danger-strong">
        {{ itemsError }}
      </p>

      <BaseDataTable
        :columns="sediaanColumns"
        :rows="items"
        row-key="id"
        caption="Daftar sediaan obat yang akan dimutasi"
      >
        <template #cell-name="{ row }">
          <div class="font-medium text-fg">{{ row.medicineName }}</div>
          <div class="text-xs text-fg-muted">
            {{ row.medicineCode ? row.medicineCode + ' • ' : '' }}Stok: {{ row.availableStock }} {{ row.unit }}<template v-if="row.batchNumber"> • Batch: {{ row.batchNumber }}</template>
          </div>
        </template>

        <template #cell-unit="{ row }">
          <BaseBadge tone="neutral" size="sm">{{ row.unit }}</BaseBadge>
        </template>

        <template #cell-quantity="{ row }">
          <div class="flex flex-col gap-1">
            <BaseInput
              :id="qtyInputId(row.id)"
              v-model.number="row.quantity"
              type="number"
              min="1"
              :max="row.availableStock"
              class="qty-input text-center tabular-nums"
              :aria-label="`Jumlah ${row.medicineName}${row.batchNumber ? ` Batch ${row.batchNumber}` : ''}`"
              :aria-describedby="getRowQuantityError(row) ? qtyErrorId(row.id) : undefined"
              :invalid="Boolean(getRowQuantityError(row))"
              :disabled="isSubmitting"
              @update:model-value="emit('qty-change', row)"
            />
            <p
              v-if="getRowQuantityError(row)"
              :id="qtyErrorId(row.id)"
              class="text-xs text-danger-strong"
            >
              {{ getRowQuantityError(row) }}
            </p>
          </div>
        </template>

        <template #cell-price="{ row }">
          <span class="font-semibold text-fg tabular-nums">
            {{ formatRupiah(calculateMutationItemSubtotal(row)) }}
          </span>
        </template>

        <template #cell-actions="{ row, index }">
          <BaseButton
            variant="ghost-danger"
            size="icon"
            :disabled="isSubmitting"
            :aria-label="`Hapus ${row.medicineName}${row.batchNumber ? ` Batch ${row.batchNumber}` : ''}`"
            title="Hapus Sediaan"
            @click="emit('remove-item', index)"
          >
            <template #icon><Trash2 class="size-4" aria-hidden="true" /></template>
          </BaseButton>
        </template>

        <template #empty>
          <div class="py-6 text-center">
            <p class="text-sm font-medium text-fg">Belum ada sediaan yang ditambahkan.</p>
            <p class="mt-1 text-xs text-fg-muted">
              Pilih Gudang Asal, lalu cari dan tambahkan sediaan.
            </p>
          </div>
        </template>
      </BaseDataTable>

      <div
        v-if="items.length > 0"
        class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-canvas px-4 py-3 text-sm"
      >
        <span class="font-semibold text-fg">TOTAL NILAI SEDIAAN</span>
        <span class="text-base font-bold text-primary-strong tabular-nums">
          {{ formatRupiah(totalValue) }}
        </span>
      </div>
    </div>
  </section>
</template>
