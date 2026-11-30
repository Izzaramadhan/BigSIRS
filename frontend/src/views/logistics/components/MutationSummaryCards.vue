<script setup>
import { computed } from 'vue';
import { ArrowLeftRight, PackagePlus, ShieldCheck, Warehouse } from 'lucide-vue-next';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import { getIntegrityBadgeTone } from './mutation.helpers';

const props = defineProps({
  summary: {
    type: Object,
    required: true
  }
});

const integrityTone = computed(() => getIntegrityBadgeTone(props.summary));
</script>

<template>
  <section aria-label="Ringkasan mutasi barang" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <!-- Card 1: Total Mutasi -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          TOTAL MUTASI BULAN INI
        </span>
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <ArrowLeftRight class="size-4" />
        </span>
      </div>
      <div class="mb-3 min-h-8 text-2xl font-bold text-fg tabular-nums">
        {{ summary.totalTransactions || '0 Transaksi' }}
      </div>
      <div class="flex items-center justify-between gap-2 border-t border-line pt-3 text-xs">
        <span class="text-fg-muted">Estimasi Nilai:</span>
        <span class="font-semibold text-fg tabular-nums">{{ summary.estimatedValue || 'Rp0' }}</span>
      </div>
    </article>

    <!-- Card 2: Gudang Asal Teraktif -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          GUDANG ASAL TERAKTIF
        </span>
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <Warehouse class="size-4" />
        </span>
      </div>
      <div class="mb-3 min-h-8 text-lg font-bold text-fg">
        {{ summary.topSource || '-' }}
      </div>
      <div class="flex flex-wrap items-center gap-2 border-t border-line pt-3 text-xs">
        <BaseBadge tone="primary" size="sm">{{ summary.topSourceCount ?? 0 }}</BaseBadge>
        <span class="text-fg-muted">{{ summary.topSourceSubtitle }}</span>
      </div>
    </article>

    <!-- Card 3: Unit Penerima Terbanyak -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          UNIT PENERIMA TERBANYAK
        </span>
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-success-subtle text-success-strong"
          aria-hidden="true"
        >
          <PackagePlus class="size-4" />
        </span>
      </div>
      <div class="mb-3 min-h-8 text-lg font-bold text-fg">
        {{ summary.topTarget || '-' }}
      </div>
      <div class="flex flex-wrap items-center gap-2 border-t border-line pt-3 text-xs">
        <BaseBadge tone="success" size="sm">{{ summary.topTargetCount ?? 0 }}</BaseBadge>
        <span class="text-fg-muted">{{ summary.topTargetSubtitle }}</span>
      </div>
    </article>

    <!-- Card 4: Integritas Kartu Stok -->
    <article class="flex flex-col justify-between rounded-xl border border-line bg-surface p-5">
      <div class="mb-3 flex items-start justify-between gap-3">
        <span class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          INTEGRITAS KARTU STOK
        </span>
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-canvas text-fg-muted"
          aria-hidden="true"
        >
          <ShieldCheck class="size-4" />
        </span>
      </div>
      <div class="mb-3 flex min-h-8 flex-wrap items-center gap-2">
        <span class="text-xl font-bold text-fg">{{ summary.integrity || 'Belum Tersedia' }}</span>
        <BaseBadge :tone="integrityTone" size="sm">
          {{ summary.integrityBadge || 'Belum Tersedia' }}
        </BaseBadge>
      </div>
      <div class="border-t border-line pt-3 text-xs text-fg-muted">
        {{ summary.integritySubtitle || 'Status audit sinkronisasi belum tersedia' }}
      </div>
    </article>
  </section>
</template>
