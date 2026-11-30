<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Ban } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseRowActions from '@/components/ui/BaseRowActions.vue';
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import PosSaleStatusBadge from './PosSaleStatusBadge.vue';
import {
  PER_PAGE_OPTIONS,
  formatPosSaleDate,
  formatPosSaleRowLabel,
  getPosSaleCustomerName
} from './posSale.helpers';

const props = defineProps({
  items: {
    type: Array,
    required: true
  },
  paginationInfo: {
    type: Object,
    required: true
  },
  loading: {
    type: Boolean,
    default: false
  },
  error: {
    type: String,
    default: ''
  },
  search: {
    type: String,
    default: ''
  }
});

const emit = defineEmits([
  'view',
  'edit',
  'void',
  'delete',
  'search',
  'retry',
  'page-change',
  'per-page-change',
  'reset-filter'
]);

const columns = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'date', label: 'Tanggal', class: 'min-w-32 whitespace-nowrap' },
  { key: 'customer', label: 'Pembeli', class: 'min-w-52' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-40' }
];

const localSearch = ref(props.search);
let searchTimeout = null;

onBeforeUnmount(() => {
  if (searchTimeout) {
    clearTimeout(searchTimeout);
    searchTimeout = null;
  }
});

watch(
  () => props.search,
  (newVal) => {
    localSearch.value = newVal;
  }
);

const rowOffset = computed(() => {
  if (props.paginationInfo && Number(props.paginationInfo.from) > 0) {
    return Number(props.paginationInfo.from) - 1;
  }
  const page = Number(props.paginationInfo?.current_page) || 1;
  const perPage = Number(props.paginationInfo?.per_page) || 10;
  return (page - 1) * perPage;
});

const handleSearchUpdate = (value) => {
  localSearch.value = value;
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    emit('search', value);
  }, 300);
};

const handlePerPageChange = (event) => {
  emit('per-page-change', Number(event.target.value));
};
</script>

<template>
  <section aria-label="Daftar transaksi penjualan bebas" class="flex flex-col gap-4">
    <!-- Toolbar -->
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-3">
      <div class="flex flex-wrap items-center gap-3 text-sm text-fg-muted">
        <div class="flex items-center gap-2">
          <label for="records-select" class="font-medium text-fg">Baris per halaman:</label>
          <select
            id="records-select"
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
          Menampilkan {{ paginationInfo.from || 0 }}–{{ paginationInfo.to || 0 }} dari {{ paginationInfo.total || 0 }} transaksi
        </span>
      </div>

      <div class="w-full sm:w-64">
        <BaseSearchInput
          :model-value="localSearch"
          label="Cari transaksi penjualan"
          placeholder="Cari pembeli atau keterangan..."
          @update:model-value="handleSearchUpdate"
        />
      </div>
    </div>

    <!-- BaseDataTable -->
    <BaseDataTable
      :columns="columns"
      :rows="error ? [] : items"
      :loading="loading"
      caption="Daftar transaksi penjualan bebas obat dan sediaan farmasi"
    >
      <template #cell-no="{ index }">
        <span class="font-medium text-fg-muted tabular-nums">
          {{ rowOffset + index + 1 }}
        </span>
      </template>

      <template #cell-date="{ row }">
        <span class="font-medium whitespace-nowrap text-fg tabular-nums">
          {{ formatPosSaleDate(row) }}
        </span>
      </template>

      <template #cell-customer="{ row }">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="font-semibold text-fg">
            {{ getPosSaleCustomerName(row) }}
          </span>
          <PosSaleStatusBadge
            v-if="row.status"
            :value="row.status"
            type="status"
          />
        </div>
      </template>

      <template #cell-actions="{ row }">
        <BaseRowActions
          :item-label="formatPosSaleRowLabel(row)"
          :show-view="true"
          :show-edit="true"
          :show-delete="true"
          view-title="Lihat Detail Penjualan"
          edit-title="Edit Penjualan Bebas"
          delete-title="Hapus Penjualan Bebas"
          @view="emit('view', row)"
          @edit="emit('edit', row)"
          @delete="emit('delete', row)"
        >
          <template v-if="row.status !== 'Dibatalkan'" #append>
            <BaseButton
              variant="ghost"
              size="icon"
              :aria-label="`Batalkan Transaksi ${formatPosSaleRowLabel(row)}`"
              title="Batalkan Transaksi"
              @click="emit('void', row)"
            >
              <template #icon>
                <Ban class="size-4 text-warning-strong" aria-hidden="true" />
              </template>
            </BaseButton>
          </template>
        </BaseRowActions>
      </template>

      <template #empty>
        <BaseListState
          :error="error"
          :filtered="Boolean(localSearch && localSearch.trim())"
          :framed="false"
          empty-title="Data Penjualan Bebas Tidak Ditemukan"
          empty-description="Belum ada transaksi penjualan bebas yang tercatat."
          empty-search-title="Data Penjualan Bebas Tidak Ditemukan"
          empty-search-description="Belum ada transaksi penjualan bebas yang tersimpan atau cocok dengan pencarian Anda."
          @retry="emit('retry')"
          @reset="emit('reset-filter')"
        >
          <template #empty-action>
            <BaseButton variant="secondary" @click="emit('reset-filter')">
              Reset Filter
            </BaseButton>
          </template>
        </BaseListState>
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
