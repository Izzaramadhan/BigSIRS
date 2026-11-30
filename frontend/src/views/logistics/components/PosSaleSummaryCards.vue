<script setup>
import { Ban, CreditCard, Package, ShoppingBag, TrendingUp } from 'lucide-vue-next';
import BaseBadge from '@/components/ui/BaseBadge.vue';

defineProps({
  summary: {
    type: Object,
    required: true
  }
});
</script>

<template>
  <section
    aria-label="Ringkasan transaksi penjualan bebas"
    class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
  >
    <!-- Card 1: Transaksi Hari Ini -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          TRANSAKSI HARI INI
        </span>
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <ShoppingBag class="size-4" />
        </span>
      </div>

      <div class="mb-3 flex items-baseline gap-1.5">
        <span class="text-2xl font-bold text-fg tabular-nums">
          {{ summary.todayTransactions }}
        </span>
        <span class="text-xs font-medium text-fg-muted">{{ summary.todayUnit }}</span>
      </div>

      <div class="flex flex-wrap items-center gap-2 border-t border-line pt-3 text-xs text-fg-muted">
        <BaseBadge tone="success" size="sm">
          <TrendingUp class="mr-1 size-3" aria-hidden="true" />
          {{ summary.todayChange }}
        </BaseBadge>
        <span v-if="summary.todayCashier" class="truncate">{{ summary.todayCashier }}</span>
      </div>
    </article>

    <!-- Card 2: Produk Terjual -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          PRODUK TERJUAL
        </span>
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <Package class="size-4" />
        </span>
      </div>

      <div class="mb-3 flex items-baseline gap-1.5">
        <span class="text-2xl font-bold text-fg tabular-nums">
          {{ summary.productsSold }}
        </span>
        <span class="text-xs font-medium text-fg-muted">{{ summary.productsUnit }}</span>
      </div>

      <div class="flex items-center gap-2 border-t border-line pt-3 text-xs text-fg-muted">
        <span class="h-3 w-1 rounded-full bg-primary" aria-hidden="true" />
        <span class="truncate">{{ summary.productsSubtitle }}</span>
      </div>
    </article>

    <!-- Card 3: Total Penjualan -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          TOTAL PENJUALAN
        </span>
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-success-subtle text-success-strong"
          aria-hidden="true"
        >
          <CreditCard class="size-4" />
        </span>
      </div>

      <div class="mb-3 flex items-baseline gap-1.5">
        <span class="text-sm font-semibold text-fg-muted">{{ summary.totalSalesCurrency }}</span>
        <span class="text-2xl font-bold text-fg tabular-nums">
          {{ summary.totalSalesValue }}
        </span>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs text-fg-muted">
        <span class="flex items-center gap-1.5 font-medium text-primary-strong">
          <span class="h-3 w-1 rounded-full bg-primary" aria-hidden="true" />
          {{ summary.totalSalesNet }}
        </span>
        <span class="tabular-nums">{{ summary.totalSalesAverage }}</span>
      </div>
    </article>

    <!-- Card 4: Transaksi Dibatalkan -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          TRANSAKSI DIBATALKAN
        </span>
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-danger-subtle text-danger-strong"
          aria-hidden="true"
        >
          <Ban class="size-4" />
        </span>
      </div>

      <div class="mb-3 flex items-baseline gap-1.5">
        <span class="text-2xl font-bold text-danger-strong tabular-nums">
          {{ summary.cancelledTransactions }}
        </span>
        <span class="text-xs font-medium text-danger-strong">{{ summary.cancelledUnit }}</span>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs text-fg-muted">
        <span class="flex items-center gap-1.5 font-medium text-danger-strong">
          <span class="h-3 w-1 rounded-full bg-danger" aria-hidden="true" />
          Total: {{ summary.cancelledTotal }}
        </span>
        <span>{{ summary.cancelledNote }}</span>
      </div>
    </article>
  </section>
</template>
