<script setup>
import { computed, ref } from 'vue'
import { CheckSquare, ChevronDown, ChevronRight, FileText } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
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
})

const emit = defineEmits(['complete-examination'])

const isDateGroupOpen = ref(true)

const formatCellPrice = (val) => (val === null || val === undefined ? 'Tarif Belum Tersedia' : formatCurrencyIDR(val))

const billingItems = computed(() => {
  const items = []
  props.procedures.forEach((proc) => {
    const unitPrice = verifiedPriceOrNull(proc.tariff ?? proc.price)
    const qty = Math.max(1, Number(proc.quantity ?? proc.qty) || 1)
    const verifiedSubtotal = verifiedPriceOrNull(proc.subtotal)
    items.push({
      id: proc.id,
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
      id: rx.id,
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
      id: rck.id,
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
      id: lab.id,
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
      id: rad.id,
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

        <div v-if="isDateGroupOpen" class="overflow-x-auto border-t border-line">
          <BaseEmptyState
            v-if="billingItems.length === 0"
            :framed="false"
            :icon="FileText"
            title="Belum ada rincian tagihan"
            description="Tindakan, obat resep, lab, atau radiologi akan tercatat di sini."
          />
          <table v-else class="w-full border-collapse text-sm">
            <thead class="bg-canvas/60 text-xs uppercase text-fg-muted">
              <tr>
                <th class="w-12 border-b border-line px-3 py-2 text-center">No</th>
                <th class="border-b border-line px-3 py-2 text-left">Kategori</th>
                <th class="border-b border-line px-3 py-2 text-left">Uraian Layanan / Item</th>
                <th class="border-b border-line px-3 py-2 text-right">Qty</th>
                <th class="border-b border-line px-3 py-2 text-right">Tarif Satuan</th>
                <th class="border-b border-line px-3 py-2 text-right">Subtotal</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <tr v-for="(row, idx) in billingItems" :key="row.id">
                <td class="px-3 py-2 text-center font-mono text-xs text-fg-muted">{{ idx + 1 }}</td>
                <td class="px-3 py-2"><BaseBadge>{{ row.category }}</BaseBadge></td>
                <td class="px-3 py-2 text-fg">{{ row.name }}</td>
                <td class="px-3 py-2 text-right font-mono">{{ row.qty }}</td>
                <td class="px-3 py-2 text-right font-mono">{{ formatCellPrice(row.unitPrice) }}</td>
                <td class="px-3 py-2 text-right font-mono font-bold">{{ formatCellPrice(row.subtotal) }}</td>
              </tr>
            </tbody>
            <tfoot class="border-t border-line bg-canvas font-bold">
              <tr>
                <td colspan="5" class="px-3 py-2.5 text-right text-fg">Total Tagihan Terverifikasi</td>
                <td class="px-3 py-2.5 text-right font-mono text-primary-strong">{{ formatCurrencyIDR(totalBill) }}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <div class="flex justify-center">
        <BaseButton variant="primary" :loading="saving" @click="emit('complete-examination')">
          <CheckSquare class="size-4" aria-hidden="true" />
          <span>Selesaikan Pemeriksaan</span>
        </BaseButton>
      </div>
    </div>
  </section>
</template>
