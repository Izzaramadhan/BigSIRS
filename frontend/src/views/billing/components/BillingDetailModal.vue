<script setup>
import { CreditCard, ExternalLink, FileText, Printer, ShieldCheck } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import {
  BILLING_READ_ONLY_MESSAGE,
  computeOrderLineTotal,
  formatRupiah,
  getBillingPaymentTone,
  verifiedBillingPriceOrNull,
} from '@/composables/billing/billing.helpers'

defineProps({
  isOpen: {
    type: Boolean,
    default: false,
  },
  bill: {
    type: Object,
    default: null,
  },
  paymentEnabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['close', 'open-order', 'open-payment', 'open-verify', 'open-receipt'])
</script>

<template>
  <BaseModal
    :open="Boolean(isOpen && bill)"
    title="Rincian Tagihan Kunjungan"
    :description="bill ? `${bill.invoice_number || '—'} • ${bill.visit_number || ''}` : ''"
    size="lg"
    @close="emit('close')"
  >
    <div v-if="bill" class="space-y-5 text-sm">
      <div class="grid grid-cols-1 gap-3 rounded-lg border border-line bg-canvas p-4 sm:grid-cols-2">
        <div>
          <span class="block text-xs text-fg-muted">Pasien</span>
          <span class="font-semibold text-fg">{{ bill.patient_name }} ({{ bill.medical_record_number }})</span>
        </div>
        <div>
          <span class="block text-xs text-fg-muted">Poliklinik &amp; DPJP</span>
          <span class="text-fg">{{ bill.polyclinic }} &bull; {{ bill.doctor }}</span>
        </div>
        <div>
          <span class="block text-xs text-fg-muted">Penjamin</span>
          <span class="font-medium text-fg">{{ bill.guarantor_type }} ({{ bill.guarantor_detail }})</span>
        </div>
        <div>
          <span class="block text-xs text-fg-muted">Status Tagihan Server</span>
          <BaseBadge :tone="getBillingPaymentTone(bill.status)">{{ bill.status }}</BaseBadge>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="rounded-lg border border-line p-3">
          <span class="block text-xs text-fg-muted">Subtotal Terverifikasi</span>
          <span class="font-mono font-bold text-fg">{{ formatRupiah(bill.verified_subtotal ?? bill.total_amount) }}</span>
        </div>
        <div class="rounded-lg border border-line p-3">
          <span class="block text-xs text-fg-muted">Diskon Tercatat</span>
          <span class="font-mono font-semibold text-fg">{{ formatRupiah(bill.recorded_discount) }}</span>
        </div>
        <div class="rounded-lg border border-line p-3">
          <span class="block text-xs text-fg-muted">Sudah Dibayar</span>
          <span class="font-mono font-semibold text-success-strong">{{ formatRupiah(bill.paid_amount) }}</span>
        </div>
        <div class="rounded-lg border border-line p-3">
          <span class="block text-xs text-fg-muted">Sisa Tagihan</span>
          <span class="font-mono font-bold text-danger-strong">{{ formatRupiah(bill.remaining_balance) }}</span>
        </div>
      </div>

      <BaseAlert v-if="!paymentEnabled" tone="info">
        {{ BILLING_READ_ONLY_MESSAGE }}
      </BaseAlert>

      <div v-if="Array.isArray(bill.items) && bill.items.length > 0" class="overflow-x-auto rounded-lg border border-line">
        <table class="w-full border-collapse text-xs">
          <thead class="bg-canvas text-fg-muted">
            <tr>
              <th class="border-b border-line px-3 py-2 text-left">Jenis</th>
              <th class="border-b border-line px-3 py-2 text-left">Uraian Item</th>
              <th class="border-b border-line px-3 py-2 text-right">Qty</th>
              <th class="border-b border-line px-3 py-2 text-right">Subtotal</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <tr v-for="item in bill.items" :key="item.id">
              <td class="px-3 py-2 font-mono">{{ item.jenis }}</td>
              <td class="px-3 py-2 text-fg">{{ item.name }}</td>
              <td class="px-3 py-2 text-right font-mono">{{ item.qty }}</td>
              <td class="px-3 py-2 text-right font-mono">
                <BaseBadge v-if="verifiedBillingPriceOrNull(computeOrderLineTotal(item)) === null" tone="warning">
                  Tarif Belum Tersedia
                </BaseBadge>
                <span v-else>{{ formatRupiah(computeOrderLineTotal(item)) }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <BaseEmptyState
        v-else
        :framed="false"
        :icon="FileText"
        title="Ringkasan item dari API daftar"
        description="Buka halaman Billing Order untuk melihat rincian per item layanan kunjungan ini."
      />
    </div>

    <template #footer>
      <BaseButton variant="secondary" @click="emit('close')">Tutup</BaseButton>
      <BaseButton variant="secondary" @click="emit('open-receipt')">
        <Printer class="size-4" aria-hidden="true" />
        <span>Pratinjau Tagihan</span>
      </BaseButton>
      <BaseButton
        variant="secondary"
        :disabled="!paymentEnabled"
        :title="!paymentEnabled ? BILLING_READ_ONLY_MESSAGE : ''"
        @click="emit('open-verify')"
      >
        <ShieldCheck class="size-4" aria-hidden="true" />
        <span>Verifikasi Klaim</span>
      </BaseButton>
      <BaseButton
        variant="primary"
        :disabled="!paymentEnabled"
        :title="!paymentEnabled ? BILLING_READ_ONLY_MESSAGE : ''"
        @click="emit('open-payment')"
      >
        <CreditCard class="size-4" aria-hidden="true" />
        <span>Pembayaran</span>
      </BaseButton>
      <BaseButton variant="primary" @click="emit('open-order')">
        <ExternalLink class="size-4" aria-hidden="true" />
        <span>Halaman Rincian Order</span>
      </BaseButton>
    </template>
  </BaseModal>
</template>
