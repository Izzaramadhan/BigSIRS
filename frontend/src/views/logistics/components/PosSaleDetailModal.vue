<script setup>
import { Printer } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import PosSaleStatusBadge from './PosSaleStatusBadge.vue';
import { formatRupiah } from './posSale.helpers';

defineProps({
  isOpen: {
    type: Boolean,
    default: false
  },
  sale: {
    type: Object,
    default: null
  }
});

const emit = defineEmits(['close', 'print']);

const columns = [
  { key: 'no', label: 'NO', align: 'center', class: 'w-12' },
  { key: 'name', label: 'NAMA PRODUK', class: 'min-w-44' },
  { key: 'price', label: 'HARGA SATUAN', align: 'right', class: 'whitespace-nowrap' },
  { key: 'qty', label: 'QTY', align: 'center', class: 'w-28 whitespace-nowrap' },
  { key: 'subtotal', label: 'SUBTOTAL', align: 'right', class: 'whitespace-nowrap' }
];
</script>

<template>
  <BaseModal
    :open="Boolean(isOpen && sale)"
    title="Struk Transaksi Penjualan OTC"
    :description="sale?.transactionNumber ? `No. Transaksi: ${sale.transactionNumber}` : ''"
    size="lg"
    printable
    @close="emit('close')"
  >
    <div v-if="sale" class="flex flex-col gap-5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="font-mono text-sm font-semibold text-fg">{{ sale.transactionNumber }}</span>
        <PosSaleStatusBadge type="status" :value="sale.status" />
      </div>

      <BaseAlert v-if="sale.status === 'Dibatalkan'" tone="danger" role="alert">
        <strong class="block">Transaksi Dibatalkan (Void Kasir)</strong>
        <span class="text-xs">
          {{ sale.voidReason || 'Transaksi dibatalkan dan stok dikembalikan ke inventori.' }}
        </span>
      </BaseAlert>

      <!-- Meta Grid -->
      <div class="grid grid-cols-1 gap-4 rounded-xl border border-line bg-canvas p-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="flex flex-col gap-0.5">
          <span class="text-xs font-medium text-fg-muted">Tanggal &amp; Waktu</span>
          <span class="text-sm font-medium text-fg">{{ sale.dateDisplay }} {{ sale.timeDisplay }}</span>
        </div>
        <div class="flex flex-col gap-0.5">
          <span class="text-xs font-medium text-fg-muted">Lokasi Kasir</span>
          <span class="text-sm font-medium text-fg">{{ sale.location }}</span>
        </div>
        <div class="flex flex-col gap-0.5">
          <span class="text-xs font-medium text-fg-muted">Petugas Kasir</span>
          <span class="text-sm font-medium text-fg">{{ sale.cashier }}</span>
        </div>
        <div class="flex flex-col gap-1">
          <span class="text-xs font-medium text-fg-muted">Nama Pembeli</span>
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm font-semibold text-fg">{{ sale.customerName }}</span>
            <PosSaleStatusBadge v-if="sale.customerType" type="customer" :value="sale.customerType" />
          </div>
        </div>
        <div class="flex flex-col gap-1">
          <span class="text-xs font-medium text-fg-muted">Metode Pembayaran</span>
          <div>
            <PosSaleStatusBadge
              type="payment"
              :value="sale.paymentMethodDisplay || sale.paymentMethod"
            />
          </div>
        </div>
      </div>

      <!-- Items Table -->
      <section class="flex flex-col gap-2">
        <h4 class="text-xs font-semibold tracking-wider text-fg-muted uppercase">
          Rincian Obat &amp; BMHP
        </h4>
        <BaseDataTable
          :columns="columns"
          :rows="sale.items || []"
          caption="Rincian item transaksi penjualan OTC"
        >
          <template #cell-no="{ index }">
            <span class="font-mono text-fg-muted tabular-nums">{{ index + 1 }}</span>
          </template>
          <template #cell-name="{ row }">
            <span class="font-medium text-fg">{{ row.name }}</span>
            <span v-if="row.category" class="ml-1 text-xs text-fg-muted">({{ row.category }})</span>
          </template>
          <template #cell-price="{ row }">
            <span class="font-mono tabular-nums">{{ formatRupiah(row.price) }}</span>
          </template>
          <template #cell-qty="{ row }">
            <BaseBadge tone="neutral" size="sm">{{ row.qty }} {{ row.unit || 'Unit' }}</BaseBadge>
          </template>
          <template #cell-subtotal="{ row }">
            <span class="font-mono font-semibold tabular-nums">
              {{ formatRupiah(row.subtotal || (row.price * row.qty)) }}
            </span>
          </template>
        </BaseDataTable>
      </section>

      <!-- Payment Breakdown -->
      <div class="flex flex-col gap-2 rounded-xl border border-line bg-canvas p-4 text-sm">
        <div class="flex items-center justify-between">
          <span class="text-fg-muted">Total Belanja (Bruto)</span>
          <span class="font-mono font-medium text-fg tabular-nums">{{ formatRupiah(sale.totalAmount) }}</span>
        </div>
        <div class="flex items-center justify-between border-t border-line pt-2 font-bold">
          <span class="text-fg">Total Pembayaran</span>
          <span class="font-mono text-base text-primary-strong tabular-nums">
            {{ formatRupiah(sale.totalAmount) }}
          </span>
        </div>
        <div v-if="sale.paidAmount" class="flex items-center justify-between">
          <span class="text-fg-muted">Nominal Diterima</span>
          <span class="font-mono text-fg tabular-nums">{{ formatRupiah(sale.paidAmount) }}</span>
        </div>
        <div v-if="sale.changeAmount !== undefined" class="flex items-center justify-between">
          <span class="text-fg-muted">Kembalian</span>
          <span class="font-mono font-semibold text-success-strong tabular-nums">
            {{ formatRupiah(sale.changeAmount) }}
          </span>
        </div>
      </div>
    </div>

    <template #footer>
      <BaseButton variant="primary" @click="emit('print', sale)">
        <template #icon><Printer class="size-4" aria-hidden="true" /></template>
        Cetak Struk Kasir
      </BaseButton>
      <BaseButton variant="secondary" @click="emit('close')">
        Tutup
      </BaseButton>
    </template>
  </BaseModal>
</template>
