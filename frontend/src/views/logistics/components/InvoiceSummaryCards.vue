<script setup>
import { AlertTriangle, CheckCircle2, FileText } from 'lucide-vue-next';
import BaseBadge from '@/components/ui/BaseBadge.vue';

defineProps({
  summary: {
    type: Object,
    required: true
  },
  formatRupiah: {
    type: Function,
    required: true
  }
});
</script>

<template>
  <section aria-label="Ringkasan statistik faktur" class="grid grid-cols-1 gap-4 md:grid-cols-3">
    <!-- Card 1: Total Faktur -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-bold tracking-wider text-fg-muted uppercase">
          TOTAL FAKTUR
        </span>
        <span
          class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <FileText class="size-5" />
        </span>
      </div>

      <div class="mb-3 flex items-baseline gap-2">
        <span class="text-2xl font-bold text-fg tabular-nums">{{ summary.totalCount }}</span>
        <span class="text-sm font-medium text-fg-muted">Faktur</span>
      </div>

      <div class="flex items-center justify-between gap-2 border-t border-line pt-3 text-xs">
        <span class="text-fg-muted">Total Nilai Tagihan</span>
        <span class="font-bold text-fg tabular-nums">{{ formatRupiah(summary.totalAmount) }}</span>
      </div>
    </article>

    <!-- Card 2: Faktur Lunas -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-xs font-bold tracking-wider text-fg-muted uppercase">
            FAKTUR LUNAS
          </span>
          <BaseBadge tone="success" size="sm">{{ summary.paidPercentage }}%</BaseBadge>
        </div>
        <span
          class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-success-subtle text-success-strong"
          aria-hidden="true"
        >
          <CheckCircle2 class="size-5" />
        </span>
      </div>

      <div class="mb-3 flex items-baseline gap-2">
        <span class="text-2xl font-bold text-fg tabular-nums">{{ summary.paidCount }}</span>
        <span class="text-sm font-medium text-fg-muted">Faktur</span>
      </div>

      <div class="flex items-center justify-between gap-2 border-t border-line pt-3 text-xs">
        <span class="text-fg-muted">Nilai Terbayar</span>
        <span class="font-bold text-primary-strong tabular-nums">{{ formatRupiah(summary.paidAmount) }}</span>
      </div>
    </article>

    <!-- Card 3: Faktur Belum Lunas -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-xs font-bold tracking-wider text-fg-muted uppercase">
            FAKTUR BELUM LUNAS
          </span>
          <BaseBadge v-if="summary.overdueCount > 0" tone="danger" size="sm">
            {{ summary.overdueCount }} Lewat Jatuh Tempo
          </BaseBadge>
        </div>
        <span
          class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-danger-subtle text-danger-strong"
          aria-hidden="true"
        >
          <AlertTriangle class="size-5" />
        </span>
      </div>

      <div class="mb-3 flex items-baseline gap-2">
        <span class="text-2xl font-bold text-fg tabular-nums">{{ summary.unpaidCount }}</span>
        <span class="text-sm font-medium text-fg-muted">Faktur ({{ summary.unpaidPercentage }}%)</span>
      </div>

      <div class="flex items-center justify-between gap-2 border-t border-line pt-3 text-xs">
        <span class="text-fg-muted">Sisa Tagihan</span>
        <span class="font-bold text-danger-strong tabular-nums">{{ formatRupiah(summary.unpaidAmount) }}</span>
      </div>
    </article>
  </section>
</template>
