<script setup>
import { computed } from 'vue'
import { ClipboardList } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import {
  BILLING_READ_ONLY_MESSAGE,
  computeOrderLineTotal,
  formatRupiah,
  summarizeBillingItems,
  verifiedBillingPriceOrNull,
} from '@/composables/billing/billing.helpers'

const props = defineProps({
  title: {
    type: String,
    required: true,
  },
  jenis: {
    type: String,
    required: true,
  },
  orders: {
    type: Array,
    default: () => [],
  },
  readOnlyMode: {
    type: Boolean,
    default: true,
  },
})

const categoryOrders = computed(() =>
  props.orders.filter((item) => item.jenis === props.jenis),
)

const summary = computed(() => summarizeBillingItems(categoryOrders.value))
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
      <div class="flex items-center gap-2">
        <h3 class="text-base font-bold text-fg">{{ title }}</h3>
        <BaseBadge tone="primary">{{ categoryOrders.length }} Item</BaseBadge>
        <BaseBadge v-if="summary.unpricedCount > 0" tone="warning">
          {{ summary.unpricedCount }} Belum Bertarif
        </BaseBadge>
      </div>
      <div class="text-sm text-fg-muted">
        Total Terverifikasi {{ title }}:
        <strong class="font-mono text-fg">{{ formatRupiah(summary.verifiedSubtotal) }}</strong>
      </div>
    </div>

    <BaseAlert v-if="readOnlyMode" tone="info">
      <strong>Mode Baca Saja:</strong> {{ BILLING_READ_ONLY_MESSAGE }} Item kategori ini diambil langsung dari transaksi kunjungan di server.
    </BaseAlert>

    <BaseEmptyState
      v-if="categoryOrders.length === 0"
      :framed="false"
      :icon="ClipboardList"
      :title="`Belum ada item ${title.toLowerCase()}`"
      description="Belum ada transaksi tercatat pada kategori ini untuk kunjungan pasien."
    />

    <div v-else class="overflow-x-auto rounded-lg border border-line">
      <table class="w-full border-collapse text-sm">
        <thead class="bg-canvas text-xs uppercase text-fg-muted">
          <tr>
            <th class="w-12 border-b border-line px-3 py-2.5 text-center">No</th>
            <th class="border-b border-line px-3 py-2.5 text-left">Jenis</th>
            <th class="border-b border-line px-3 py-2.5 text-left">Nama Layanan / Order</th>
            <th class="border-b border-line px-3 py-2.5 text-center">Jumlah</th>
            <th class="border-b border-line px-3 py-2.5 text-right">Harga Satuan</th>
            <th class="border-b border-line px-3 py-2.5 text-right">Subtotal</th>
            <th class="border-b border-line px-3 py-2.5 text-center">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <tr v-for="(item, idx) in categoryOrders" :key="item.id">
            <td class="px-3 py-2.5 text-center font-mono text-xs text-fg-muted">{{ idx + 1 }}</td>
            <td class="px-3 py-2.5"><BaseBadge>{{ item.jenis }}</BaseBadge></td>
            <td class="px-3 py-2.5 font-medium text-fg">{{ item.name }}</td>
            <td class="px-3 py-2.5 text-center font-mono">{{ item.qty }}</td>
            <td class="px-3 py-2.5 text-right font-mono">
              <BaseBadge v-if="verifiedBillingPriceOrNull(item.price) === null || item.pricing_status === 'unpriced'" tone="warning">
                Tarif Belum Tersedia
              </BaseBadge>
              <span v-else>{{ formatRupiah(item.price) }}</span>
            </td>
            <td class="px-3 py-2.5 text-right font-mono font-semibold">
              <BaseBadge v-if="computeOrderLineTotal(item) === null" tone="warning">
                Tarif Belum Tersedia
              </BaseBadge>
              <span v-else>{{ formatRupiah(computeOrderLineTotal(item)) }}</span>
            </td>
            <td class="px-3 py-2.5 text-center">
              <BaseBadge :tone="item.status === 'Lunas' ? 'success' : 'danger'">
                {{ item.status === 'Lunas' ? 'sudah bayar' : 'belum bayar' }}
              </BaseBadge>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
