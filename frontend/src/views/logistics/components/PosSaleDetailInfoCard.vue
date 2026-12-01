<script setup>
import { LayoutGrid } from 'lucide-vue-next';
import PosSaleStatusBadge from './PosSaleStatusBadge.vue';
import { formatPosSaleDate, getPosSaleCustomerName } from './posSale.helpers';

defineProps({
  sale: {
    type: Object,
    required: true
  }
});
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface print:rounded-none print:border-0">
    <header class="flex items-center gap-2.5 border-b border-line bg-canvas px-4 py-3 print:border-b-2 print:border-fg print:bg-transparent print:px-0">
      <LayoutGrid class="size-4 text-primary-strong print:hidden" aria-hidden="true" />
      <h2 class="text-sm font-semibold text-fg">INFO</h2>
    </header>
    <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-3 print:px-0">
      <div class="flex flex-col gap-0.5">
        <span class="text-xs font-medium text-fg-muted">Tanggal</span>
        <span class="text-sm font-semibold text-fg tabular-nums">{{ formatPosSaleDate(sale) }}</span>
      </div>
      <div class="flex flex-col gap-0.5">
        <span class="text-xs font-medium text-fg-muted">Pembeli</span>
        <span class="text-sm font-semibold text-fg">{{ getPosSaleCustomerName(sale) }}</span>
      </div>
      <div v-if="sale.status" class="flex flex-col gap-1">
        <span class="text-xs font-medium text-fg-muted">Status</span>
        <div>
          <PosSaleStatusBadge :value="sale.status" type="status" />
        </div>
      </div>
    </div>
  </section>
</template>
