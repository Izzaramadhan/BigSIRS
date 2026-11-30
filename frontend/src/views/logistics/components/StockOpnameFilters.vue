<script setup>
import { computed, ref, watch } from 'vue';
import { RefreshCw, RotateCcw, Search, SlidersHorizontal } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { useDebouncedRef } from '@/composables/core/useDebouncedRef';

const PER_PAGE_OPTIONS = [10, 25, 50, 100];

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
  }
});

const emit = defineEmits(['apply', 'reset', 'retry-warehouses', 'update:perPage', 'refresh']);

const warehouseOptions = computed(() => {
  return props.warehouses.map((w) => {
    if (typeof w === 'object' && w !== null) {
      return { id: w.id, name: w.name };
    }
    return { id: w, name: String(w) };
  });
});

const localWarehouseId = ref(props.filters.warehouse_id ?? '');
const localHideZero = ref(props.filters.hide_zero_stock ?? true);
const searchInput = ref(props.filters.search || '');
const debouncedSearch = useDebouncedRef(searchInput, 350);

watch(
  () => props.filters,
  (newVal) => {
    localWarehouseId.value = newVal.warehouse_id ?? '';
    localHideZero.value = newVal.hide_zero_stock ?? true;
    const incomingSearch = newVal.search || '';
    if (searchInput.value.trim() !== incomingSearch.trim()) {
      searchInput.value = incomingSearch;
    }
  },
  { deep: true }
);

const buildFilterPayload = (searchValue = searchInput.value) => ({
  warehouse_id: localWarehouseId.value,
  hide_zero_stock: localHideZero.value,
  search: typeof searchValue === 'string' ? searchValue.trim() : ''
});

watch(debouncedSearch, (val) => {
  const normalized = val.trim();
  const applied = (props.filters.search || '').trim();
  if (normalized !== applied) {
    emit('apply', buildFilterPayload(normalized));
  }
});

const handleApply = () => {
  emit('apply', buildFilterPayload());
};

const handleReset = () => {
  localWarehouseId.value = '';
  localHideZero.value = true;
  searchInput.value = '';
  emit('reset');
};
</script>

<template>
  <section
    aria-label="Filter dan kontrol daftar stok opname"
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
        <h2 class="text-sm font-semibold text-fg">Filter Saldo Stok Logistik</h2>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <div class="flex items-center gap-2 text-sm text-fg-muted">
          <label for="records-per-page" class="font-medium text-fg">Tampilkan</label>
          <select
            id="records-per-page"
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
          class="btn-refresh"
          aria-label="Segarkan data stok"
          title="Segarkan data stok"
          :disabled="loading"
          @click="emit('refresh')"
        >
          <template #icon>
            <RefreshCw class="size-4" :class="{ 'animate-spin': loading }" aria-hidden="true" />
          </template>
          Segarkan
        </BaseButton>
      </div>
    </div>

    <form autocomplete="off" class="flex flex-col gap-4" @submit.prevent="handleApply">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
        <div class="flex flex-col gap-1.5 md:col-span-3">
          <label class="text-sm font-medium text-fg" for="filter-warehouse">Gudang</label>
          <select
            id="filter-warehouse"
            v-model="localWarehouseId"
            :disabled="warehouseLoading"
            :aria-invalid="Boolean(warehouseError) || undefined"
            :aria-describedby="warehouseError ? 'warehouse-lookup-error' : undefined"
            :class="fieldControlClass({ invalid: Boolean(warehouseError) })"
            @change="handleApply"
          >
            <option value="">Semua Gudang</option>
            <option v-for="wh in warehouseOptions" :key="wh.id" :value="wh.id">
              {{ wh.name }}
            </option>
          </select>
        </div>

        <div class="flex flex-col gap-1.5 md:col-span-3">
          <label class="text-sm font-medium text-fg" for="filter-hide-zero">Status Stok</label>
          <select
            id="filter-hide-zero"
            v-model="localHideZero"
            :disabled="loading"
            :class="fieldControlClass()"
            @change="handleApply"
          >
            <option :value="true">Sembunyikan stok 0</option>
            <option :value="false">Tampilkan stok 0</option>
          </select>
        </div>

        <div class="flex flex-col gap-1.5 md:col-span-6">
          <label class="text-sm font-medium text-fg" for="filter-search">Pencarian Sediaan</label>
          <div class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
            <BaseSearchInput
              id="filter-search"
              v-model="searchInput"
              label="Pencarian Sediaan"
              placeholder="Cari nama sediaan, kode, atau no. batch..."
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

      <BaseAlert v-if="warehouseError" id="warehouse-lookup-error" tone="danger">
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
