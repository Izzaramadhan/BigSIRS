<script setup>
import { computed, ref } from 'vue'
import { CheckSquare, ChevronDown, ChevronRight, FileText } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import {
  formatCurrencyIDR,
  formatLongIndoDate,
  verifiedPriceOrNull,
} from '@/composables/examination/examination.helpers'

const props = defineProps({
  patient: {
    type: Object,
    required: true,
  },
  procedures: {
    type: Array,
    default: () => [],
  },
  orders: {
    type: Object,
    required: true,
  },
  saving: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['complete-examination'])

const isDateGroupOpen = ref(true)

const BILLING_COLUMNS = [
  { key: 'no', label: 'No', align: 'center', class: 'w-12' },
  { key: 'category', label: 'Kategori' },
  { key: 'name', label: 'Uraian Layanan / Item' },
  { key: 'qty', label: 'Qty', align: 'right', class: 'font-mono' },
  { key: 'unitPrice', label: 'Tarif Satuan', align: 'right', class: 'font-mono' },
  { key: 'subtotal', label: 'Subtotal', align: 'right', class: 'font-mono font-bold' },
]

const formatCellPrice = (val) => (val === null || val === undefined ? 'Tarif Belum Tersedia' : formatCurrencyIDR(val))

const billingItems = computed(() => {
  const items = []
  props.procedures.forEach((proc) => {
    const unitPrice = verifiedPriceOrNull(proc.tariff ?? proc.price)
    const qty = Math.max(1, Number(proc.quantity ?? proc.qty) || 1)
    const verifiedSubtotal = verifiedPriceOrNull(proc.subtotal)
    items.push({
      id: `proc-${proc.id}`,
      category: proc.mode === 'Paket' ? 'Tindakan Paket' : 'Tindakan Medis',
      name: proc.name,
      qty,
      unitPrice,
      subtotal: verifiedSubtotal ?? (unitPrice !== null ? unitPrice * qty : null),
    })
  })
  ;(props.orders.pharmacy || []).forEach((rx) => {
    const unitPrice = verifiedPriceOrNull(rx.price)
    const qty = Math.max(1, Number(rx.qty ?? rx.quantity) || 1)
    const rxName = rx.name || rx.medicine_name || '-'
    items.push({
      id: `rx-${rx.id}`,
      category: rx.mode === 'Paket' ? 'Farmasi / Paket Resep' : 'Farmasi / Obat',
      name: rx.signa ? `${rxName} (${rx.signa})` : rxName,
      qty,
      unitPrice,
      subtotal: unitPrice !== null ? qty * unitPrice : null,
    })
  })
  ;(props.orders.racikan || []).forEach((rck) => {
    const total = verifiedPriceOrNull(rck.total_price)
    const qty = Math.max(1, Number(rck.qty ?? rck.quantity) || 1)
    items.push({
      id: `rck-${rck.id}`,
      category: 'Obat Racikan',
      name: `${rck.name} (${rck.signa})`,
      qty,
      unitPrice: total !== null ? Math.round(total / qty) : null,
      subtotal: total,
    })
  })
  ;(props.orders.lab || []).forEach((lab) => {
    const unitPrice = verifiedPriceOrNull(lab.price)
    const labName = lab.item || lab.name || '-'
    items.push({
      id: `lab-${lab.id}`,
      category: 'Laboratorium',
      name: lab.category ? `${labName} (${lab.category})` : labName,
      qty: 1,
      unitPrice,
      subtotal: unitPrice,
    })
  })
  ;(props.orders.radiology || []).forEach((rad) => {
    const unitPrice = verifiedPriceOrNull(rad.price)
    const radName = rad.item || rad.name || '-'
    items.push({
      id: `rad-${rad.id}`,
      category: 'Radiologi',
      name: rad.category ? `${radName} (${rad.category} - ${rad.note || 'Umum/Residen'})` : radName,
      qty: 1,
      unitPrice,
      subtotal: unitPrice,
    })
  })
  return items
})

const totalBill = computed(() =>
  billingItems.value.reduce((acc, item) => acc + (item.subtotal ?? 0), 0),
)
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
      <h3 class="text-sm font-bold tracking-wide text-fg">TAGIHAN</h3>
      <BaseBadge tone="primary">Penjamin: {{ patient.guarantor_type || 'UMUM' }}</BaseBadge>
    </header>

    <div class="space-y-4 p-5">
      <div class="overflow-hidden rounded-lg border border-line">
        <button
          type="button"
          :aria-expanded="isDateGroupOpen"
          class="flex w-full cursor-pointer items-center justify-between bg-canvas px-4 py-3 text-sm font-bold text-fg"
          @click="isDateGroupOpen = !isDateGroupOpen"
        >
          <span>{{ formatLongIndoDate(patient.admission_date) }}</span>
          <span class="flex items-center gap-2 font-mono text-primary-strong">
            <span>{{ formatCurrencyIDR(totalBill) }}</span>
            <component :is="isDateGroupOpen ? ChevronDown : ChevronRight" class="size-4" aria-hidden="true" />
          </span>
        </button>

        <div v-if="isDateGroupOpen" class="border-t border-line">
          <BaseDataTable
            size="sm"
            :columns="BILLING_COLUMNS"
            :rows="billingItems"
            caption="Rincian tagihan kunjungan pasien"
          >
            <template #empty>
              <BaseEmptyState
                :framed="false"
                :icon="FileText"
                title="Belum ada rincian tagihan"
                description="Tindakan, obat resep, lab, atau radiologi akan tercatat di sini."
              />
            </template>
            <template #cell-no="{ index }">
              <span class="font-mono text-xs text-fg-muted">{{ index + 1 }}</span>
            </template>
            <template #cell-category="{ row }">
              <BaseBadge>{{ row.category }}</BaseBadge>
            </template>
            <template #cell-unitPrice="{ row }">
              {{ formatCellPrice(row.unitPrice) }}
            </template>
            <template #cell-subtotal="{ row }">
              {{ formatCellPrice(row.subtotal) }}
            </template>
            <template #footer>
              <tr>
                <td colspan="5" class="px-3 py-2.5 text-right text-fg">Total Tagihan Terverifikasi</td>
                <td class="px-3 py-2.5 text-right font-mono text-primary-strong">{{ formatCurrencyIDR(totalBill) }}</td>
              </tr>
            </template>
          </BaseDataTable>
        </div>
      </div>

      <div class="flex justify-center">
        <BaseButton variant="primary" :loading="saving" :disabled="disabled" @click="emit('complete-examination')">
          <CheckSquare class="size-4" aria-hidden="true" />
          <span>Selesaikan Pemeriksaan</span>
        </BaseButton>
      </div>
    </div>
  </section>
</template>
