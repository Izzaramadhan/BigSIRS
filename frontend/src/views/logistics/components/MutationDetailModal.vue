<script setup>
import { computed } from 'vue';
import { Layers, ListChecks, LoaderCircle, Printer } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import {
  calculateDetailTotalValue,
  calculateMutationItemSubtotal,
  formatMutationDate,
  formatMutationWarehouse,
  formatRupiah
} from './mutation.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  mutation: {
    type: Object,
    default: null
  },
  loading: {
    type: Boolean,
    default: false
  },
  error: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['close', 'retry']);

const detailColumns = [
  { key: 'medicineName', label: 'Nama', class: 'min-w-48' },
  { key: 'unit', label: 'Satuan', class: 'w-28 whitespace-nowrap' },
  { key: 'quantity', label: 'Jumlah', align: 'center', class: 'w-28 whitespace-nowrap' },
  { key: 'subtotal', label: 'Harga', align: 'right', class: 'w-40 whitespace-nowrap' }
];

const modalTitle = computed(() => props.mutation?.mutationNumber || 'Detail Mutasi Barang');

const detailItems = computed(() => (Array.isArray(props.mutation?.items) ? props.mutation.items : []));

const totalValue = computed(() => calculateDetailTotalValue(props.mutation));

const printMutation = () => {
  if (props.loading || props.error || !props.mutation) return;
  window.print();
};
</script>

<template>
  <BaseModal
    :open="isOpen"
    :title="modalTitle"
    description="Rincian data dan sediaan mutasi barang antarunit farmasi"
    size="lg"
    printable
    @close="emit('close')"
  >
    <div class="flex flex-col gap-5">
      <BaseAlert v-if="loading" tone="info">
        <span class="inline-flex items-center gap-2">
          <LoaderCircle class="size-4 animate-spin" aria-hidden="true" />
          Memuat detail mutasi barang...
        </span>
      </BaseAlert>

      <BaseAlert v-else-if="error" tone="danger">
        {{ error }}
        <template #action>
          <BaseButton variant="secondary" size="sm" @click="emit('retry')">
            Coba Lagi
          </BaseButton>
        </template>
      </BaseAlert>

      <template v-if="mutation">
        <!-- 1. Data Mutasi -->
        <section class="rounded-xl border border-line bg-surface">
          <header class="flex items-center justify-between gap-2 border-b border-line bg-canvas px-4 py-3">
            <div class="flex items-center gap-2">
              <Layers class="size-4 text-primary-strong" aria-hidden="true" />
              <h3 class="text-sm font-semibold text-fg">Data Mutasi</h3>
            </div>
            <BaseBadge tone="success" size="sm">Tervalidasi</BaseBadge>
          </header>

          <div class="grid grid-cols-1 gap-4 p-4 md:grid-cols-2">
            <div class="flex flex-col gap-3">
              <div>
                <div class="text-xs font-semibold tracking-wide text-fg-muted uppercase">
                  Tanggal Mutasi
                </div>
                <div class="mt-1 text-sm font-semibold text-fg">
                  {{ formatMutationDate(mutation) }}
                </div>
              </div>

              <div>
                <div class="text-xs font-semibold tracking-wide text-fg-muted uppercase">
                  Catatan
                </div>
                <p class="mt-1 whitespace-pre-wrap text-sm text-fg-muted">
                  {{ mutation.notes || '-' }}
                </p>
              </div>
            </div>

            <div class="flex flex-col gap-3">
              <div>
                <div class="text-xs font-semibold tracking-wide text-fg-muted uppercase">
                  Gudang Asal
                </div>
                <div class="mt-1">
                  <BaseBadge tone="primary" size="md">
                    {{ formatMutationWarehouse(mutation.sourceWarehouse) }}
                  </BaseBadge>
                </div>
              </div>

              <div>
                <div class="text-xs font-semibold tracking-wide text-fg-muted uppercase">
                  Gudang Tujuan
                </div>
                <div class="mt-1">
                  <BaseBadge tone="success" size="md">
                    {{ formatMutationWarehouse(mutation.targetWarehouse) }}
                  </BaseBadge>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- 2. List Sediaan -->
        <section class="rounded-xl border border-line bg-surface">
          <header class="flex items-center gap-2 border-b border-line bg-canvas px-4 py-3">
            <ListChecks class="size-4 text-primary-strong" aria-hidden="true" />
            <h3 class="text-sm font-semibold text-fg">List Sediaan</h3>
          </header>

          <div class="flex flex-col gap-3 p-4">
            <BaseDataTable
              :columns="detailColumns"
              :rows="detailItems"
              :loading="loading"
              row-key="id"
              caption="Rincian daftar sediaan mutasi barang"
            >
              <template #cell-medicineName="{ row }">
                <div class="font-semibold text-fg">{{ row.medicineName }}</div>
                <div v-if="row.medicineCode || row.batchNumber" class="text-xs text-fg-muted">
                  {{ row.medicineCode || '' }}<template v-if="row.medicineCode && row.batchNumber"> • </template><template v-if="row.batchNumber">Batch: {{ row.batchNumber }}</template>
                </div>
              </template>

              <template #cell-unit="{ row }">
                <span class="text-fg-muted">{{ row.unit || 'Unit' }}</span>
              </template>

              <template #cell-quantity="{ row }">
                <span class="font-semibold text-fg tabular-nums">
                  {{ (Number(row.quantity) || 0).toLocaleString('id-ID') }}
                </span>
              </template>

              <template #cell-subtotal="{ row }">
                <span class="font-semibold text-fg tabular-nums">
                  {{
                    formatRupiah(
                      row.subtotal !== undefined && row.subtotal !== null
                        ? row.subtotal
                        : calculateMutationItemSubtotal(row)
                    )
                  }}
                </span>
              </template>

              <template #empty>
                <p class="py-6 text-center text-sm text-fg-muted">
                  {{ error ? 'Detail item mutasi gagal dimuat.' : 'Tidak ada item sediaan tercatat.' }}
                </p>
              </template>
            </BaseDataTable>

            <div
              v-if="!loading && detailItems.length > 0"
              class="flex items-center justify-between rounded-xl border border-line bg-canvas px-4 py-3 text-sm"
            >
              <span class="font-semibold text-fg">TOTAL NILAI SEDIAAN</span>
              <span class="text-base font-bold text-primary-strong tabular-nums">
                {{ formatRupiah(totalValue) }}
              </span>
            </div>
          </div>
        </section>
      </template>
    </div>

    <template #footer>
      <BaseButton
        variant="secondary"
        :disabled="loading || Boolean(error) || !mutation"
        @click="printMutation"
      >
        <template #icon><Printer class="size-4" aria-hidden="true" /></template>
        Cetak Bukti Mutasi
      </BaseButton>
      <BaseButton variant="secondary" @click="emit('close')">Tutup</BaseButton>
    </template>
  </BaseModal>
</template>
