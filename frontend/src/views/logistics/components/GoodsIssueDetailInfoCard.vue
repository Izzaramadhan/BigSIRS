<script setup>
import { FileText } from 'lucide-vue-next';
import GoodsIssueStatusBadge from './GoodsIssueStatusBadge.vue';
import { formatGoodsIssueDate } from './goodsIssue.helpers';

defineProps({
  issue: {
    type: Object,
    required: true
  },
  isCancelled: {
    type: Boolean,
    default: false
  }
});
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface print:border-0">
    <header class="flex items-center gap-2 border-b border-line bg-canvas px-5 py-3.5 print:bg-transparent print:px-0">
      <FileText class="size-4 text-primary-strong print:hidden" aria-hidden="true" />
      <h3 class="text-sm font-semibold text-fg">INFO</h3>
    </header>

    <div class="p-5 print:px-0 print:py-3">
      <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div class="min-w-0">
          <dt class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Tanggal</dt>
          <dd class="mt-1 font-semibold text-fg tabular-nums">
            {{ formatGoodsIssueDate(issue) }}
          </dd>
        </div>

        <div class="min-w-0">
          <dt class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Petugas</dt>
          <dd class="mt-1 font-semibold break-words text-fg">
            {{ issue.officer_name || issue.officerName || '-' }}
          </dd>
        </div>

        <div class="min-w-0">
          <dt class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Keperluan</dt>
          <dd class="mt-1 font-semibold break-words text-fg">
            {{ issue.keperluan || issue.notes || (issue.purpose !== 'Kebutuhan Internal' ? issue.purpose : '-') || '-' }}
          </dd>
        </div>

        <div v-if="issue.status" class="min-w-0">
          <dt class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Status</dt>
          <dd class="mt-1">
            <GoodsIssueStatusBadge :value="issue.status" type="status" />
          </dd>
        </div>

        <div
          v-if="isCancelled && (issue.cancellationReason || issue.cancellation_reason)"
          class="min-w-0 sm:col-span-2 lg:col-span-4"
        >
          <dt class="text-xs font-semibold tracking-wide text-danger-strong uppercase">Alasan Batal</dt>
          <dd class="mt-1 font-medium break-words text-danger-strong">
            {{ issue.cancellationReason || issue.cancellation_reason }}
          </dd>
        </div>
      </dl>
    </div>
  </section>
</template>
