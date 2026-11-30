<script setup>
import { computed, reactive, watch } from 'vue';
import {
  Download,
  Printer,
  RefreshCw,
  RotateCcw,
  Search,
  SlidersHorizontal
} from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { useDebouncedRef } from '@/composables/core/useDebouncedRef';
import {
  PER_PAGE_OPTIONS,
  normalizeWarehouseOptions
} from './mutation.helpers';

const props = defineProps({
  filters: {
    type: Object,
    required: true
  },
  warehouses: {
    type: Array,
    default: () => []
  },
  perPage: {
    type: Number,
    default: 10
  },
  loading: {
    type: Boolean,
    default: false
  },
  warehouseError: {
    type: String,
    default: ''
  },
  warehouseLoading: {
    type: Boolean,
    default: false
  },
  exporting: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits([
  'apply',
  'reset',
  'retry-warehouses',
  'update:perPage',
  'refresh',
  'print',
  'export'
]);

const normalizedWarehouses = computed(() => normalizeWarehouseOptions(props.warehouses));

const localFilters = reactive({
  startDate: props.filters.startDate || '',
  endDate: props.filters.endDate || '',
  sourceWarehouseId: props.filters.sourceWarehouseId || props.filters.sourceWarehouse || '',
  targetWarehouseId: props.filters.targetWarehouseId || props.filters.targetWarehouse || '',
  keyword: props.filters.keyword || ''
});

const debouncedKeyword = useDebouncedRef(
  computed({
    get: () => localFilters.keyword,
    set: (val) => {
      localFilters.keyword = val;
    }
  }),
  350
);

watch(
  () => props.filters,
  (newVal) => {
    Object.assign(localFilters, {
      startDate: newVal.startDate || '',
      endDate: newVal.endDate || '',
      sourceWarehouseId: newVal.sourceWarehouseId || newVal.sourceWarehouse || '',
      targetWarehouseId: newVal.targetWarehouseId || newVal.targetWarehouse || '',
      keyword: newVal.keyword || ''
    });
  },
  { deep: true }
);

const buildFilterPayload = (keywordOverride = localFilters.keyword) => ({
  startDate: localFilters.startDate,
  endDate: localFilters.endDate,
  sourceWarehouseId: localFilters.sourceWarehouseId,
  targetWarehouseId: localFilters.targetWarehouseId,
  keyword: typeof keywordOverride === 'string' ? keywordOverride.trim() : ''
});

watch(debouncedKeyword, (val) => {
  const normalized = (val || '').trim();
  const applied = (props.filters.keyword || '').trim();
  if (normalized !== applied) {
    emit('apply', buildFilterPayload(normalized));
  }
});

const handleApply = () => {
  emit('apply', buildFilterPayload());
};

const handleReset = () => {
  localFilters.startDate = '';
  localFilters.endDate = '';
  localFilters.sourceWarehouseId = '';
  localFilters.targetWarehouseId = '';
  localFilters.keyword = '';
  emit('reset');
};
</script>

<template>
  <section
    aria-label="Filter dan kontrol daftar mutasi barang"
    class="rounded-xl border border-line bg-surface p-5"
  >
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-line pb-3.5">
      <div class="flex items-center gap-2.5">
        <span
          class="flex size-8 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <SlidersHorizontal class="size-4" />
        </span>
        <h2 class="text-sm font-semibold text-fg">Pencarian & Filter Mutasi</h2>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <div class="flex items-center gap-2 text-sm text-fg-muted">
          <label for="mutation-per-page" class="font-medium text-fg">Tampilkan</label>
          <select
            id="mutation-per-page"
            :value="perPage"
            aria-label="Jumlah data per halaman"
            :disabled="loading"
            :class="[fieldControlClass(), 'w-auto py-2 pr-8 pl-3']"
            @change="emit('update:perPage', Number($event.target.value))"
          >
            <option v-for="opt in PER_PAGE_OPTIONS" :key="opt" :value="opt">
              {{ opt }} data
            </option>
          </select>
        </div>

        <BaseButton
          variant="secondary"
          size="sm"
          aria-label="Segarkan daftar mutasi"
          title="Segarkan daftar mutasi"
          :disabled="loading"
          @click="emit('refresh')"
        >
          <template #icon>
            <RefreshCw class="size-4" :class="{ 'animate-spin': loading }" aria-hidden="true" />
          </template>
          Segarkan
        </BaseButton>

        <BaseButton
          variant="secondary"
          size="sm"
          title="Cetak Daftar Mutasi"
          @click="emit('print')"
        >
          <template #icon>
            <Printer class="size-4" aria-hidden="true" />
          </template>
          Cetak
        </BaseButton>

        <BaseButton
          variant="secondary"
          size="sm"
          :loading="exporting"
          title="Ekspor Data ke CSV"
          @click="emit('export')"
        >
          <template #icon>
            <Download class="size-4" aria-hidden="true" />
          </template>
          Ekspor CSV
        </BaseButton>
      </div>
    </div>

    <form autocomplete="off" class="flex flex-col gap-4" @submit.prevent="handleApply">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
        <!-- Rentang Tanggal Mutasi -->
        <div class="flex flex-col gap-1.5 md:col-span-4">
          <span class="text-sm font-medium text-fg">Rentang Tanggal Mutasi</span>
          <div class="flex items-center gap-2">
            <input
              id="filter-start-date"
              v-model="localFilters.startDate"
              type="date"
              autocomplete="off"
              aria-label="Tanggal Mutasi Mulai"
              title="Tanggal Mutasi Mulai"
              :class="fieldControlClass()"
              @change="handleApply"
            />
            <span class="text-fg-muted" aria-hidden="true">-</span>
            <input
              id="filter-end-date"
              v-model="localFilters.endDate"
              type="date"
              autocomplete="off"
              aria-label="Tanggal Mutasi Selesai"
              title="Tanggal Mutasi Selesai"
              :class="fieldControlClass()"
              @change="handleApply"
            />
          </div>
        </div>

        <!-- Gudang Asal -->
        <div class="flex flex-col gap-1.5 md:col-span-2">
          <label class="text-sm font-medium text-fg" for="filter-source">Gudang Asal</label>
          <select
            id="filter-source"
            v-model="localFilters.sourceWarehouseId"
            :disabled="warehouseLoading"
            :aria-invalid="Boolean(warehouseError) || undefined"
            :aria-describedby="warehouseError ? 'mutation-warehouse-error' : undefined"
            :class="fieldControlClass({ invalid: Boolean(warehouseError) })"
            @change="handleApply"
          >
            <option value="">Semua Gudang Asal</option>
            <option v-for="warehouse in normalizedWarehouses" :key="warehouse.id" :value="warehouse.id">
              {{ warehouse.name }}
            </option>
          </select>
        </div>

        <!-- Gudang Tujuan -->
        <div class="flex flex-col gap-1.5 md:col-span-2">
          <label class="text-sm font-medium text-fg" for="filter-target">Gudang Tujuan</label>
          <select
            id="filter-target"
            v-model="localFilters.targetWarehouseId"
            :disabled="warehouseLoading"
            :aria-invalid="Boolean(warehouseError) || undefined"
            :aria-describedby="warehouseError ? 'mutation-warehouse-error' : undefined"
            :class="fieldControlClass({ invalid: Boolean(warehouseError) })"
            @change="handleApply"
          >
            <option value="">Semua Gudang Tujuan</option>
            <option
              v-for="warehouse in normalizedWarehouses"
              :key="warehouse.id"
              :value="warehouse.id"
              :disabled="
                Boolean(
                  localFilters.sourceWarehouseId &&
                    String(warehouse.id) === String(localFilters.sourceWarehouseId)
                )
              "
            >
              {{ warehouse.name }}
            </option>
          </select>
        </div>

        <!-- Kata Kunci -->
        <div class="flex flex-col gap-1.5 md:col-span-4">
          <label class="text-sm font-medium text-fg" for="filter-keyword">Kata Kunci</label>
          <div class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
            <BaseSearchInput
              id="filter-keyword"
              v-model="localFilters.keyword"
              label="Kata Kunci Mutasi"
              placeholder="Cari nomor mutasi, obat, atau catatan..."
            />
            <BaseButton type="submit" :disabled="loading">
              <template #icon><Search class="size-4" aria-hidden="true" /></template>
              Cari
            </BaseButton>
            <BaseButton variant="secondary" :disabled="loading" @click="handleReset">
              <template #icon><RotateCcw class="size-4" aria-hidden="true" /></template>
              Reset Filter
            </BaseButton>
          </div>
        </div>
      </div>

      <BaseAlert v-if="warehouseError" id="mutation-warehouse-error" tone="danger">
        Pilihan gudang gagal dimuat: {{ warehouseError }}
        <template #action>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="warehouseLoading"
            @click="emit('retry-warehouses')"
          >
            {{ warehouseLoading ? 'Memuat...' : 'Muat Ulang Gudang' }}
          </BaseButton>
        </template>
      </BaseAlert>
    </form>
  </section>
</template>
