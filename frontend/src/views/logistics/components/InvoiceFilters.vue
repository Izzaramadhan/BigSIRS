<script setup>
import { reactive, watch } from 'vue';
import { Filter, RotateCcw, Search } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';

const props = defineProps({
  filters: {
    type: Object,
    required: true
  },
  suppliers: {
    type: Array,
    default: () => []
  },
  loading: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['apply', 'reset']);

const localFilters = reactive({
  invoiceNumber: props.filters.invoiceNumber || '',
  supplierId: props.filters.supplierId || '',
  status: props.filters.status || '',
  invoiceDateStart: props.filters.invoiceDateStart || '',
  invoiceDateEnd: props.filters.invoiceDateEnd || '',
  dueDateStart: props.filters.dueDateStart || '',
  dueDateEnd: props.filters.dueDateEnd || ''
});

watch(
  () => props.filters,
  (newVal) => {
    Object.assign(localFilters, {
      invoiceNumber: newVal.invoiceNumber || '',
      supplierId: newVal.supplierId || '',
      status: newVal.status || '',
      invoiceDateStart: newVal.invoiceDateStart || '',
      invoiceDateEnd: newVal.invoiceDateEnd || '',
      dueDateStart: newVal.dueDateStart || '',
      dueDateEnd: newVal.dueDateEnd || ''
    });
  },
  { deep: true }
);

const handleApply = () => {
  emit('apply', { ...localFilters });
};

const handleReset = () => {
  localFilters.invoiceNumber = '';
  localFilters.supplierId = '';
  localFilters.status = '';
  localFilters.invoiceDateStart = '';
  localFilters.invoiceDateEnd = '';
  localFilters.dueDateStart = '';
  localFilters.dueDateEnd = '';
  emit('reset');
};
</script>

<template>
  <section
    aria-label="Filter dan pencarian faktur"
    class="rounded-xl border border-line bg-surface p-5"
  >
    <div class="mb-4 flex items-center gap-2.5 border-b border-line pb-3.5">
      <span
        class="flex size-8 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
        aria-hidden="true"
      >
        <Filter class="size-4" />
      </span>
      <h2 class="text-sm font-semibold text-fg">Pencarian Faktur</h2>
    </div>

    <form autocomplete="off" class="flex flex-col gap-4" @submit.prevent="handleApply">
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <!-- Field 1: Nomor Faktur -->
        <div class="flex flex-col gap-1.5">
          <label class="text-sm font-medium text-fg" for="filter-invoice-number">Nomor Faktur</label>
          <BaseInput
            id="filter-invoice-number"
            v-model="localFilters.invoiceNumber"
            type="text"
            placeholder="Contoh: FKT-2026/09/..."
            autocomplete="off"
          />
        </div>

        <!-- Field 2: Supplier -->
        <div class="flex flex-col gap-1.5">
          <label class="text-sm font-medium text-fg" for="filter-supplier">Supplier</label>
          <select
            id="filter-supplier"
            v-model="localFilters.supplierId"
            :class="fieldControlClass()"
          >
            <option value="">Semua Supplier</option>
            <option v-for="sup in suppliers" :key="sup.id" :value="sup.id">
              {{ sup.name }}
            </option>
          </select>
        </div>

        <!-- Field 3: Status Faktur -->
        <div class="flex flex-col gap-1.5">
          <label class="text-sm font-medium text-fg" for="filter-status">Status Faktur</label>
          <select
            id="filter-status"
            v-model="localFilters.status"
            :class="fieldControlClass()"
          >
            <option value="">Semua Status</option>
            <option value="Lunas">Lunas</option>
            <option value="Belum Lunas">Belum Lunas</option>
          </select>
        </div>

        <!-- Field 4: Rentang Tanggal Faktur -->
        <div class="flex flex-col gap-1.5">
          <span class="text-sm font-medium text-fg">Tanggal Faktur</span>
          <div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] sm:items-center">
            <BaseInput
              v-model="localFilters.invoiceDateStart"
              type="date"
              aria-label="Tanggal Faktur Mulai"
              title="Tanggal Faktur Mulai"
            />
            <span class="hidden text-sm text-fg-muted sm:inline" aria-hidden="true">-</span>
            <BaseInput
              v-model="localFilters.invoiceDateEnd"
              type="date"
              aria-label="Tanggal Faktur Selesai"
              title="Tanggal Faktur Selesai"
            />
          </div>
        </div>

        <!-- Field 5: Rentang Tanggal Jatuh Tempo -->
        <div class="flex flex-col gap-1.5">
          <span class="text-sm font-medium text-fg">Tanggal Jatuh Tempo</span>
          <div class="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] sm:items-center">
            <BaseInput
              v-model="localFilters.dueDateStart"
              type="date"
              aria-label="Tanggal Jatuh Tempo Mulai"
              title="Tanggal Jatuh Tempo Mulai"
            />
            <span class="hidden text-sm text-fg-muted sm:inline" aria-hidden="true">-</span>
            <BaseInput
              v-model="localFilters.dueDateEnd"
              type="date"
              aria-label="Tanggal Jatuh Tempo Selesai"
              title="Tanggal Jatuh Tempo Selesai"
            />
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-end gap-2 border-t border-line pt-4">
        <BaseButton
          type="button"
          variant="secondary"
          :disabled="loading"
          @click="handleReset"
        >
          <template #icon><RotateCcw class="size-4" aria-hidden="true" /></template>
          Reset Filter
        </BaseButton>
        <BaseButton
          type="submit"
          variant="primary"
          :loading="loading"
        >
          <template #icon><Search class="size-4" aria-hidden="true" /></template>
          Tampilkan Data
        </BaseButton>
      </div>
    </form>
  </section>
</template>
