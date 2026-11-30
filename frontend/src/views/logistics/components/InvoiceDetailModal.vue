<script setup>
import { computed } from 'vue';
import { Printer } from 'lucide-vue-next';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import InvoiceStatusBadge from './InvoiceStatusBadge.vue';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  invoice: {
    type: Object,
    default: null
  },
  formatRupiah: {
    type: Function,
    required: true
  },
  formatDateIndo: {
    type: Function,
    required: true
  },
  isOverdue: {
    type: Function,
    required: true
  },
  getDueStatusText: {
    type: Function,
    required: true
  }
});

const emit = defineEmits(['close']);

const detailColumns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-12' },
  { key: 'medicineName', label: 'Nama Obat / Sediaan', class: 'min-w-44' },
  { key: 'batchExp', label: 'No. Batch / Exp', class: 'min-w-36' },
  { key: 'quantity', label: 'Jumlah', align: 'right', class: 'w-20 whitespace-nowrap' },
  { key: 'unit', label: 'Satuan', class: 'w-24 whitespace-nowrap' },
  { key: 'price', label: 'Harga Satuan', align: 'right', class: 'w-32 whitespace-nowrap' },
  { key: 'discount', label: 'Diskon', align: 'right', class: 'w-24 whitespace-nowrap' },
  { key: 'subtotal', label: 'Subtotal', align: 'right', class: 'w-32 whitespace-nowrap' }
];

const detailItems = computed(() => (Array.isArray(props.invoice?.items) ? props.invoice.items : []));

const modalTitle = computed(() => props.invoice?.invoiceNumber || 'Detail Faktur');

const printInvoice = () => {
  window.print();
};
</script>

<template>
  <BaseModal
    :open="Boolean(isOpen && invoice)"
    :title="modalTitle"
    description="Rincian lengkap data faktur pembelian farmasi"
    size="xl"
    printable
    @close="emit('close')"
  >
    <div v-if="invoice" class="flex flex-col gap-5">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
        <span class="text-xs font-semibold tracking-wide text-fg-muted uppercase">
          Status Pembayaran Faktur
        </span>
        <InvoiceStatusBadge
          :status="invoice.status"
          :is-overdue="isOverdue(invoice.dueDate, invoice.status)"
        />
      </div>

      <!-- Information Grid -->
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div class="flex flex-col gap-1 rounded-lg border border-line bg-canvas p-3.5">
          <span class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Supplier</span>
          <strong class="text-sm font-semibold text-fg">{{ invoice.supplierName }}</strong>
          <span v-if="invoice.supplierCity || invoice.supplierNpwp" class="text-xs text-fg-muted">
            {{ invoice.supplierCity }}
            <template v-if="invoice.supplierNpwp">• NPWP: {{ invoice.supplierNpwp }}</template>
          </span>
        </div>

        <div class="flex flex-col gap-1 rounded-lg border border-line bg-canvas p-3.5">
          <span class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Nomor Referensi / PO</span>
          <strong class="text-sm font-semibold text-fg">{{ invoice.referenceNumber || '-' }}</strong>
        </div>

        <div class="flex flex-col gap-1 rounded-lg border border-line bg-canvas p-3.5">
          <span class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Tanggal Faktur</span>
          <strong class="text-sm font-semibold text-fg">{{ formatDateIndo(invoice.invoiceDate) }}</strong>
        </div>

        <div class="flex flex-col gap-1 rounded-lg border border-line bg-canvas p-3.5">
          <span class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Tanggal Jatuh Tempo</span>
          <div class="flex flex-wrap items-center gap-2">
            <template v-if="invoice.status === 'Lunas' || !invoice.dueDate">
              <strong class="text-sm font-semibold text-fg-muted">-</strong>
            </template>
            <template v-else>
              <strong
                class="text-sm font-semibold"
                :class="isOverdue(invoice.dueDate, invoice.status) ? 'text-danger-strong' : 'text-fg'"
              >
                {{ formatDateIndo(invoice.dueDate) }}
              </strong>
              <BaseBadge
                v-if="getDueStatusText(invoice)"
                :tone="isOverdue(invoice.dueDate, invoice.status) ? 'danger' : 'warning'"
                size="sm"
              >
                {{ getDueStatusText(invoice) }}
              </BaseBadge>
            </template>
          </div>
        </div>

        <div class="flex flex-col gap-1 rounded-lg border border-line bg-canvas p-3.5">
          <span class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Gudang Tujuan</span>
          <strong class="text-sm font-semibold text-fg">{{ invoice.warehouseName || 'Gudang Utama' }}</strong>
        </div>

        <div class="flex flex-col gap-1 rounded-lg border border-line bg-canvas p-3.5">
          <span class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Pajak (PPN)</span>
          <strong class="text-sm font-semibold text-fg">
            {{ invoice.taxType === 'ppn_11' ? 'PPN (11%)' : 'Non PPN' }}
          </strong>
        </div>
      </div>

      <div v-if="invoice.notes" class="rounded-lg border border-line bg-canvas p-3.5">
        <span class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Catatan</span>
        <p class="mt-1 whitespace-pre-wrap text-sm text-fg">{{ invoice.notes }}</p>
      </div>

      <!-- Items Table -->
      <section class="flex flex-col gap-3">
        <h3 class="text-sm font-semibold text-fg">Item Obat / Sediaan Terdaftar</h3>

        <BaseDataTable
          :columns="detailColumns"
          :rows="detailItems"
          caption="Item obat atau sediaan terdaftar dalam faktur"
        >
          <template #cell-no="{ index }">
            <span class="text-fg-muted tabular-nums">{{ index + 1 }}</span>
          </template>

          <template #cell-medicineName="{ row }">
            <div class="font-medium text-fg">{{ row.medicineName }}</div>
            <span v-if="row.isRepack" class="text-xs text-fg-muted">(Repack: Ya)</span>
          </template>

          <template #cell-batchExp="{ row }">
            <div class="text-xs text-fg-muted">
              <div v-if="row.batchNumber">Batch: {{ row.batchNumber }}</div>
              <div v-if="row.expiredDate">Exp: {{ formatDateIndo(row.expiredDate) }}</div>
              <div v-if="!row.batchNumber && !row.expiredDate">-</div>
            </div>
          </template>

          <template #cell-quantity="{ row }">
            <span class="tabular-nums">{{ row.quantity }}</span>
          </template>

          <template #cell-unit="{ row }">
            <span class="text-fg-muted">{{ row.unit }}</span>
          </template>

          <template #cell-price="{ row }">
            <span class="tabular-nums">{{ formatRupiah(row.price) }}</span>
          </template>

          <template #cell-discount="{ row }">
            <span class="text-fg-muted tabular-nums">
              {{ row.discount ? (row.discountType === 'nominal' ? formatRupiah(row.discount) : `${row.discount}%`) : '-' }}
            </span>
          </template>

          <template #cell-subtotal="{ row }">
            <span class="font-semibold text-fg tabular-nums">{{ formatRupiah(row.subtotal) }}</span>
          </template>
        </BaseDataTable>

        <div class="flex items-center justify-between rounded-lg border border-line bg-canvas px-4 py-3">
          <span class="text-sm font-semibold text-fg">Total Nilai Faktur</span>
          <span class="text-lg font-bold text-primary-strong tabular-nums">
            {{ formatRupiah(invoice.totalAmount) }}
          </span>
        </div>
      </section>
    </div>

    <template #footer>
      <BaseButton variant="secondary" @click="printInvoice">
        <template #icon><Printer class="size-4" aria-hidden="true" /></template>
        Cetak Faktur
      </BaseButton>
      <BaseButton variant="secondary" @click="emit('close')">
        Tutup
      </BaseButton>
    </template>
  </BaseModal>
</template>
