<script setup>
import { reactive, ref, watch } from 'vue';
import {
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  Filter,
  RotateCcw,
  Search,
  User
} from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';

const props = defineProps({
  filters: {
    type: Object,
    required: true
  },
  locations: {
    type: Array,
    default: () => []
  },
  paymentMethods: {
    type: Array,
    default: () => []
  },
  statuses: {
    type: Array,
    default: () => []
  },
  loading: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['apply', 'reset']);

const isFilterCollapsed = ref(false);

const toggleCollapse = () => {
  isFilterCollapsed.value = !isFilterCollapsed.value;
};

const localFilters = reactive({
  transactionNumber: props.filters.transactionNumber || '',
  customerName: props.filters.customerName || '',
  startDate: props.filters.startDate || '',
  endDate: props.filters.endDate || '',
  location: props.filters.location || 'Semua Lokasi',
  paymentMethod: props.filters.paymentMethod || 'Semua Metode',
  status: props.filters.status || 'Semua Status'
});

watch(
  () => props.filters,
  (newVal) => {
    Object.assign(localFilters, {
      transactionNumber: newVal.transactionNumber || '',
      customerName: newVal.customerName || '',
      startDate: newVal.startDate || '',
      endDate: newVal.endDate || '',
      location: newVal.location || 'Semua Lokasi',
      paymentMethod: newVal.paymentMethod || 'Semua Metode',
      status: newVal.status || 'Semua Status'
    });
  },
  { deep: true }
);

const handleApply = () => {
  emit('apply', { ...localFilters });
};

const handleReset = () => {
  localFilters.transactionNumber = '';
  localFilters.customerName = '';
  localFilters.startDate = '';
  localFilters.endDate = '';
  localFilters.location = 'Semua Lokasi';
  localFilters.paymentMethod = 'Semua Metode';
  localFilters.status = 'Semua Status';
  emit('reset');
};
</script>

<template>
  <section
    aria-label="Filter transaksi penjualan bebas"
    class="rounded-xl border border-line bg-surface p-5"
  >
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-3.5">
      <div class="flex items-start gap-2.5">
        <span
          class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <Filter class="size-4" />
        </span>
        <div>
          <h2 class="text-sm font-semibold text-fg">Filter Transaksi Penjualan Bebas</h2>
          <p class="text-xs text-fg-muted">
            Saring riwayat pembayaran kasir berdasarkan parameter transaksi
          </p>
        </div>
      </div>

      <BaseButton
        variant="ghost"
        size="sm"
        :aria-expanded="!isFilterCollapsed"
        @click="toggleCollapse"
      >
        <template #icon>
          <ChevronDown v-if="isFilterCollapsed" class="size-4" aria-hidden="true" />
          <ChevronUp v-else class="size-4" aria-hidden="true" />
        </template>
        {{ isFilterCollapsed ? 'Tampilkan Filter' : 'Sembunyikan Filter' }}
      </BaseButton>
    </div>

    <div v-show="!isFilterCollapsed" class="pt-4">
      <form autocomplete="off" class="flex flex-col gap-4" @submit.prevent="handleApply">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <!-- Field 1: Nomor Transaksi -->
          <div class="flex flex-col gap-1.5">
            <label class="text-sm font-medium text-fg" for="filter-trans-no">Nomor Transaksi</label>
            <div class="relative">
              <span
                class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-xs font-bold text-fg-muted"
                aria-hidden="true"
              >
                #
              </span>
              <input
                id="filter-trans-no"
                v-model="localFilters.transactionNumber"
                type="text"
                autocomplete="off"
                placeholder="TR-OTC-2026..."
                :class="fieldControlClass({ withIcon: true })"
              />
            </div>
          </div>

          <!-- Field 2: Nama Pembeli -->
          <div class="flex flex-col gap-1.5">
            <label class="text-sm font-medium text-fg" for="filter-cust-name">Nama Pembeli</label>
            <div class="relative">
              <User
                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-fg-muted"
                aria-hidden="true"
              />
              <input
                id="filter-cust-name"
                v-model="localFilters.customerName"
                type="text"
                autocomplete="off"
                placeholder="Nama pembeli / umum..."
                :class="fieldControlClass({ withIcon: true })"
              />
            </div>
          </div>

          <!-- Field 3: Rentang Tanggal -->
          <div class="flex flex-col gap-1.5">
            <span class="text-sm font-medium text-fg">Rentang Tanggal</span>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] sm:items-center">
              <BaseInput
                v-model="localFilters.startDate"
                type="date"
                aria-label="Tanggal Mulai"
              />
              <span class="hidden text-xs text-fg-muted sm:inline" aria-hidden="true">–</span>
              <BaseInput
                v-model="localFilters.endDate"
                type="date"
                aria-label="Tanggal Akhir"
              />
            </div>
          </div>

          <!-- Field 4: Gudang / Lokasi Kasir -->
          <div class="flex flex-col gap-1.5">
            <label class="text-sm font-medium text-fg" for="filter-location">
              Gudang / Lokasi Kasir
            </label>
            <select
              id="filter-location"
              v-model="localFilters.location"
              :class="fieldControlClass()"
            >
              <option v-if="!locations.includes('Semua Lokasi')" value="Semua Lokasi">
                Semua Lokasi
              </option>
              <option v-for="loc in locations" :key="loc" :value="loc">
                {{ loc }}
              </option>
            </select>
          </div>

          <!-- Field 5: Metode Pembayaran -->
          <div class="flex flex-col gap-1.5">
            <label class="text-sm font-medium text-fg" for="filter-payment">
              Metode Pembayaran
            </label>
            <select
              id="filter-payment"
              v-model="localFilters.paymentMethod"
              :class="fieldControlClass()"
            >
              <option v-if="!paymentMethods.includes('Semua Metode')" value="Semua Metode">
                Semua Metode
              </option>
              <option v-for="pm in paymentMethods" :key="pm" :value="pm">
                {{ pm }}
              </option>
            </select>
          </div>

          <!-- Field 6: Status Transaksi -->
          <div class="flex flex-col gap-1.5">
            <label class="text-sm font-medium text-fg" for="filter-status">Status Transaksi</label>
            <select
              id="filter-status"
              v-model="localFilters.status"
              :class="fieldControlClass()"
            >
              <option v-if="!statuses.includes('Semua Status')" value="Semua Status">
                Semua Status
              </option>
              <option v-for="st in statuses" :key="st" :value="st">
                {{ st }}
              </option>
            </select>
          </div>
        </div>

        <!-- Bottom Footer Bar -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
          <div class="flex items-center gap-2 text-xs text-fg-muted">
            <CheckCircle2 class="size-4 shrink-0 text-primary-strong" aria-hidden="true" />
            <span>Menampilkan transaksi kasir yang sinkron dengan inventori lokal</span>
          </div>

          <div class="flex flex-wrap items-center justify-end gap-2">
            <BaseButton
              variant="secondary"
              size="md"
              :disabled="loading"
              @click="handleReset"
            >
              <template #icon><RotateCcw class="size-4" aria-hidden="true" /></template>
              Reset Filter
            </BaseButton>
            <BaseButton
              type="submit"
              variant="primary"
              size="md"
              :loading="loading"
              :disabled="loading"
            >
              <template #icon><Search class="size-4" aria-hidden="true" /></template>
              Tampilkan Data
            </BaseButton>
          </div>
        </div>
      </form>
    </div>
  </section>
</template>
