<script setup>
import { computed, ref } from 'vue';
import { Info, Package, PackagePlus, Search } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import InvoiceFormItemRow from './InvoiceFormItemRow.vue';

const props = defineProps({
  items: {
    type: Array,
    default: () => []
  },
  medicines: {
    type: Array,
    default: () => []
  },
  taxType: {
    type: String,
    default: 'non_tax'
  },
  summaryTotals: {
    type: Object,
    required: true
  },
  errors: {
    type: Object,
    default: () => ({})
  },
  itemNotice: {
    type: String,
    default: ''
  },
  disabled: {
    type: Boolean,
    default: false
  },
  formatRupiah: {
    type: Function,
    required: true
  }
});

const emit = defineEmits(['select-medicine', 'update-item-field', 'remove-item', 'update:taxType']);

const medicineSearchQuery = ref('');
const showMedicineDropdown = ref(false);

const filteredMedicines = computed(() => {
  const q = (medicineSearchQuery.value || '').toLowerCase().trim();
  if (!q) return [];
  return props.medicines
    .filter(
      (m) =>
        (m.name && m.name.toLowerCase().includes(q)) ||
        (m.code && m.code.toLowerCase().includes(q)) ||
        (m.generic_name && m.generic_name.toLowerCase().includes(q)) ||
        (m.kfa_code && m.kfa_code.toLowerCase().includes(q))
    )
    .slice(0, 20);
});

const handleSelectMedicine = (med) => {
  medicineSearchQuery.value = '';
  showMedicineDropdown.value = false;
  emit('select-medicine', med);
};
</script>

<template>
  <section class="rounded-xl border border-line bg-surface">
    <header class="flex items-center gap-2.5 border-b border-line bg-canvas px-4 py-3">
      <PackagePlus class="size-4 text-primary-strong" aria-hidden="true" />
      <div>
        <h3 class="text-sm font-semibold text-fg">FORM DETAIL DATA FAKTUR (OBAT)</h3>
        <p class="text-xs text-fg-muted">
          Cari obat dan lengkapi kuantitas, no batch, expired date, harga, diskon, dan margin
        </p>
      </div>
    </header>

    <div class="flex flex-col gap-4 p-4">
      <!-- Medicine Search -->
      <div class="relative">
        <div class="relative">
          <Search
            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-fg-muted"
            aria-hidden="true"
          />
          <input
            v-model="medicineSearchQuery"
            type="text"
            aria-label="Cari Nama atau Kode Obat"
            placeholder="Masukkan Nama atau Kode Obat..."
            :disabled="disabled"
            :class="fieldControlClass({ withIcon: true })"
            @focus="showMedicineDropdown = true"
          />
        </div>

        <div
          v-if="showMedicineDropdown && medicineSearchQuery.trim()"
          role="listbox"
          aria-label="Pilihan Obat"
          class="absolute right-0 left-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
          @mousedown.prevent
        >
          <button
            v-for="med in filteredMedicines"
            :key="med.id"
            type="button"
            role="option"
            class="flex w-full cursor-pointer flex-col gap-0.5 rounded-md border-0 bg-transparent px-3 py-2 text-left text-sm transition-colors hover:bg-canvas"
            @click="handleSelectMedicine(med)"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="font-medium text-fg">{{ med.name }}</span>
              <BaseBadge v-if="med.code" tone="primary" size="sm">{{ med.code }}</BaseBadge>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs text-fg-muted">
              <span v-if="med.generic_name">({{ med.generic_name }})</span>
              <span>Satuan: <strong class="text-fg">{{ med.unit || 'Box' }}</strong></span>
              <span class="font-semibold text-primary-strong tabular-nums">{{ formatRupiah(med.price) }}</span>
            </div>
          </button>
          <p v-if="filteredMedicines.length === 0" class="px-3 py-2 text-xs text-fg-muted">
            Obat tidak ditemukan. Periksa kata kunci pencarian.
          </p>
        </div>
      </div>

      <BaseAlert v-if="itemNotice" tone="info">
        {{ itemNotice }}
      </BaseAlert>

      <p v-if="errors.items" role="alert" class="text-xs font-medium text-danger-strong">
        {{ errors.items }}
      </p>

      <!-- Items List -->
      <div v-if="items.length > 0" class="flex flex-col gap-3">
        <InvoiceFormItemRow
          v-for="(item, idx) in items"
          :key="item.id"
          :item="item"
          :index="idx"
          :errors="errors"
          :disabled="disabled"
          @update-field="emit('update-item-field', $event)"
          @remove="emit('remove-item', $event)"
        />
      </div>

      <div
        v-else
        class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-line-strong bg-canvas px-4 py-8 text-center"
      >
        <Package class="size-8 text-fg-muted" aria-hidden="true" />
        <p class="text-sm font-medium text-fg">Belum ada obat yang ditambahkan ke detail faktur.</p>
        <p class="text-xs text-fg-muted">Gunakan kolom pencarian di atas untuk menambahkan obat.</p>
      </div>

      <!-- Summary & Info -->
      <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <BaseAlert tone="info">
          <div class="flex items-start gap-2">
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div class="flex flex-col gap-1 text-xs">
              <strong class="text-sm">Petunjuk Pengisian Faktur</strong>
              <ul class="list-disc space-y-0.5 pl-4">
                <li>Pastikan seluruh data sesuai lembar faktur fisik dari Supplier.</li>
                <li>Periksa nomor batch, tanggal kedaluwarsa, jumlah, harga beli, diskon, dan pajak.</li>
                <li>Diskon dihitung otomatis sesuai persentase (%) atau nominal rupiah (Rp).</li>
              </ul>
            </div>
          </div>
        </BaseAlert>

        <div class="flex flex-col gap-3 rounded-xl border border-line bg-canvas p-4">
          <div class="flex flex-wrap items-center gap-4 border-b border-line pb-3">
            <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-fg">
              <input
                type="radio"
                name="tax_type"
                value="non_tax"
                :checked="taxType === 'non_tax'"
                class="size-4 accent-primary"
                :disabled="disabled"
                @change="emit('update:taxType', 'non_tax')"
              />
              <span>NON PPN</span>
            </label>
            <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-fg">
              <input
                type="radio"
                name="tax_type"
                value="ppn_11"
                :checked="taxType === 'ppn_11'"
                class="size-4 accent-primary"
                :disabled="disabled"
                @change="emit('update:taxType', 'ppn_11')"
              />
              <span>PPN (11%)</span>
            </label>
          </div>

          <div class="flex flex-col gap-2 text-sm">
            <div class="flex items-center justify-between">
              <span class="text-fg-muted">SUB TOTAL :</span>
              <span aria-label="Subtotal Keseluruhan" class="font-medium text-fg tabular-nums">
                Rp. {{ summaryTotals.subtotalGross.toLocaleString('id-ID') }}
              </span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-fg-muted">DISKON :</span>
              <span aria-label="Total Diskon" class="font-medium text-fg tabular-nums">
                Rp. {{ summaryTotals.totalDiscount.toLocaleString('id-ID') }}
              </span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-fg-muted">PPN 11% :</span>
              <span aria-label="Nilai PPN" class="font-medium text-fg tabular-nums">
                Rp. {{ summaryTotals.ppnAmount.toLocaleString('id-ID') }}
              </span>
            </div>
            <div class="flex items-center justify-between border-t border-line pt-2 font-bold">
              <span class="text-fg">TOTAL :</span>
              <span aria-label="Total Faktur" class="text-base text-primary-strong tabular-nums">
                Rp. {{ summaryTotals.totalAmount.toLocaleString('id-ID') }}
              </span>
            </div>
            <div class="flex items-center justify-between text-xs font-semibold">
              <span class="text-fg-muted">SISA TAGIHAN :</span>
              <span
                aria-label="Sisa Tagihan"
                class="tabular-nums"
                :class="summaryTotals.remainingBill === 0 ? 'text-success-strong' : 'text-danger-strong'"
              >
                Rp. {{ summaryTotals.remainingBill.toLocaleString('id-ID') }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
