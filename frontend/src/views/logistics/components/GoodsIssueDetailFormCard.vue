<script setup>
import { ChevronDown, PackagePlus, RotateCcw } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import GoodsIssueStockSelect from './GoodsIssueStockSelect.vue';
import { formatRupiah } from './goodsIssue.helpers';

defineProps({
  isDraft: {
    type: Boolean,
    default: false
  },
  isCompleted: {
    type: Boolean,
    default: false
  },
  isCollapsed: {
    type: Boolean,
    default: false
  },
  stockId: {
    type: [String, Number],
    default: ''
  },
  warehouseId: {
    type: [String, Number],
    default: ''
  },
  warehouseName: {
    type: String,
    default: ''
  },
  quantity: {
    type: [Number, String],
    default: 1
  },
  issueDate: {
    type: String,
    default: ''
  },
  warehouses: {
    type: Array,
    default: () => []
  },
  selectedMedicine: {
    type: Object,
    default: null
  },
  formErrors: {
    type: Object,
    default: () => ({})
  },
  optionsLoading: {
    type: Boolean,
    default: false
  },
  optionsError: {
    type: String,
    default: ''
  },
  submitting: {
    type: Boolean,
    default: false
  },
  maxAvailableStock: {
    type: Number,
    default: 0
  },
  previewSubtotal: {
    type: Number,
    default: 0
  },
  isFormValid: {
    type: Boolean,
    default: false
  },
  quantityErrorText: {
    type: String,
    default: ''
  },
  quantityHintText: {
    type: String,
    default: ''
  }
});

const emit = defineEmits([
  'toggle-collapse',
  'update:warehouseId',
  'update:quantity',
  'stock-select',
  'stock-clear',
  'retry-options',
  'submit',
  'reset'
]);
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface print:hidden">
    <header class="form-card-header flex items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3.5">
      <div class="flex items-center gap-2">
        <PackagePlus class="size-4 text-primary-strong" aria-hidden="true" />
        <h3 class="text-sm font-semibold text-fg">FORM DETAIL</h3>
      </div>
      <button
        v-if="isDraft"
        type="button"
        class="btn-collapse inline-flex size-8 cursor-pointer items-center justify-center rounded-lg border border-line bg-surface text-fg-muted transition-colors hover:text-fg"
        :aria-expanded="!isCollapsed"
        :aria-label="isCollapsed ? 'Buka Form Detail' : 'Tutup Form Detail'"
        :title="isCollapsed ? 'Buka Form Detail' : 'Tutup Form Detail'"
        @click="emit('toggle-collapse')"
      >
        <ChevronDown
          class="size-4 transition-transform"
          :class="{ 'rotate-180': isCollapsed }"
          aria-hidden="true"
        />
      </button>
    </header>

    <div v-if="!isDraft" class="p-5">
      <BaseAlert tone="info" role="status">
        <strong>Dokumen Terkunci ({{ isCompleted ? 'Selesai' : 'Dibatalkan' }}).</strong>
        {{
          isCompleted
            ? 'Pengeluaran sudah difinalisasi sehingga daftar sediaan tidak dapat ditambah, diubah, atau dihapus.'
            : 'Dokumen ini telah dibatalkan dan hanya dapat dilihat atau dicetak.'
        }}
      </BaseAlert>
    </div>

    <div v-else v-show="!isCollapsed" class="p-5">
      <BaseAlert v-if="optionsError" tone="warning" class="mb-4">
        <span>{{ optionsError }}</span>
        <template #action>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="optionsLoading"
            @click="emit('retry-options')"
          >
            Coba Lagi
          </BaseButton>
        </template>
      </BaseAlert>

      <form class="flex flex-col gap-4" @submit.prevent="emit('submit')">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
          <!-- Nama Sediaan -->
          <div class="md:col-span-6">
            <BaseField
              id="detail-input-medicine"
              v-slot="field"
              label="Nama Sediaan"
              required
              :disabled="submitting || optionsLoading || warehouses.length === 0"
              :error="formErrors.medicineId"
            >
              <GoodsIssueStockSelect
                :id="field.id"
                :model-value="stockId"
                :warehouse-id="warehouseId"
                :warehouse-name="warehouseName"
                :issue-date="issueDate"
                :disabled="submitting || optionsLoading || warehouses.length === 0"
                :error="formErrors.medicineId"
                :aria-describedby="field['aria-describedby']"
                :aria-labelledby="field['aria-labelledby']"
                @select="emit('stock-select', $event)"
                @clear="emit('stock-clear')"
              />
            </BaseField>
          </div>

          <!-- Gudang -->
          <div class="md:col-span-4">
            <BaseField
              id="detail-input-warehouse"
              v-slot="field"
              label="Gudang"
              required
              :disabled="submitting || optionsLoading || warehouses.length === 0"
              :error="formErrors.warehouseId"
            >
              <select
                v-bind="field"
                :value="warehouseId"
                :disabled="submitting || optionsLoading || warehouses.length === 0"
                :class="fieldControlClass({ invalid: field.invalid })"
                @change="emit('update:warehouseId', $event.target.value ? Number($event.target.value) : '')"
              >
                <option v-if="optionsLoading" value="" disabled>Memuat pilihan gudang...</option>
                <option v-else-if="warehouses.length === 0" value="" disabled>
                  Pilihan gudang tidak tersedia
                </option>
                <option v-for="wh in warehouses" :key="wh.id" :value="wh.id">
                  {{ wh.name }}
                </option>
              </select>
            </BaseField>
          </div>

          <!-- Jumlah -->
          <div class="md:col-span-2">
            <BaseField
              id="detail-input-qty"
              v-slot="field"
              label="Jumlah"
              required
              :disabled="!selectedMedicine || submitting"
              :error="quantityErrorText"
              :hint="quantityHintText"
            >
              <BaseInput
                v-bind="field"
                :model-value="quantity"
                type="number"
                min="1"
                step="any"
                :max="selectedMedicine ? maxAvailableStock : undefined"
                :disabled="!selectedMedicine || submitting"
                placeholder="Jumlah"
                @update:model-value="emit('update:quantity', $event === '' ? '' : Number($event))"
              />
            </BaseField>
          </div>
        </div>

        <!-- Readonly Stock Metadata Badges -->
        <div
          v-if="selectedMedicine"
          class="flex flex-wrap items-center gap-2 rounded-lg border border-line bg-canvas px-4 py-3 text-xs text-fg-muted"
        >
          <span class="rounded border border-line bg-surface px-2.5 py-1">
            <strong class="text-fg">Satuan:</strong> {{ selectedMedicine.unit_name || selectedMedicine.unit }}
          </span>
          <span v-if="selectedMedicine.batch_number" class="rounded border border-line bg-surface px-2.5 py-1">
            <strong class="text-fg">No. Batch:</strong> {{ selectedMedicine.batch_number }}
          </span>
          <span
            v-if="selectedMedicine.expiry_date || selectedMedicine.expired_date"
            class="rounded border border-line bg-surface px-2.5 py-1"
          >
            <strong class="text-fg">Tgl. Kadaluarsa:</strong> {{ selectedMedicine.expiry_date || selectedMedicine.expired_date }}
          </span>
          <span class="rounded border border-line bg-surface px-2.5 py-1">
            <strong class="text-fg">Harga Jual:</strong>
            {{ formatRupiah(selectedMedicine.selling_price ?? selectedMedicine.price ?? selectedMedicine.unitPrice) }}
          </span>
          <span class="rounded border border-line bg-surface px-2.5 py-1">
            <strong class="text-fg">Stok Tersedia:</strong>
            {{ selectedMedicine.available_stock ?? selectedMedicine.availableStock }}
            {{ selectedMedicine.unit_name || selectedMedicine.unit }}
          </span>
          <span class="rounded bg-primary-subtle px-2.5 py-1 font-semibold text-primary-strong">
            Sub Total: {{ formatRupiah(previewSubtotal) }}
          </span>
        </div>

        <div class="form-actions-row flex flex-wrap items-center gap-2.5 border-t border-line pt-4">
          <BaseButton
            type="submit"
            class="btn-save-blue"
            :loading="submitting"
            :disabled="!isFormValid || submitting"
          >
            {{ submitting ? 'Menyimpan...' : 'Simpan' }}
          </BaseButton>
          <BaseButton variant="secondary" :disabled="submitting" @click="emit('reset')">
            <template #icon><RotateCcw class="size-4" aria-hidden="true" /></template>
            Reset
          </BaseButton>
        </div>
      </form>
    </div>
  </section>
</template>
