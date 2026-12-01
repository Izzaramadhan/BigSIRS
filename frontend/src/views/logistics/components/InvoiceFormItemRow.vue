<script setup>
import { computed } from 'vue';
import { Trash2 } from 'lucide-vue-next';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import {
  STANDARD_MARGINS,
  calculateInvoiceItemSubtotal,
  formatNumberID,
  getInvoiceItemError
} from './invoice.helpers';

const props = defineProps({
  item: {
    type: Object,
    required: true
  },
  index: {
    type: Number,
    required: true
  },
  errors: {
    type: Object,
    default: () => ({})
  },
  disabled: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['update-field', 'remove']);

const fieldError = (field) => getInvoiceItemError(props.errors, props.index, field);

const formattedSubtotal = computed(() => formatNumberID(calculateInvoiceItemSubtotal(props.item)));

const updateField = (field, value) => {
  emit('update-field', { index: props.index, field, value });
};

const parseNumericInput = (rawValue) => {
  if (rawValue === '') return 0;
  const parsed = Number(rawValue);
  return Number.isNaN(parsed) ? 0 : parsed;
};
</script>

<template>
  <div class="rounded-xl border border-line bg-canvas p-4">
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,2.4fr)_auto]">
      <!-- Medicine Name & Badges -->
      <div class="flex flex-col gap-1.5">
        <h4 class="text-sm font-semibold text-fg">
          {{ item.medicineName || 'Pilih Obat' }}
        </h4>
        <div class="flex flex-wrap items-center gap-1.5">
          <BaseBadge tone="neutral" size="sm">{{ item.unit || 'Box' }}</BaseBadge>
          <BaseBadge v-if="item.medicineCode" tone="primary" size="sm">
            {{ item.medicineCode }}
          </BaseBadge>
        </div>
        <p v-if="fieldError('medicineId')" role="alert" class="text-xs text-danger-strong">
          {{ fieldError('medicineId') }}
        </p>
      </div>

      <!-- Item Details Subgrid -->
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <!-- No Batch -->
        <div class="flex flex-col gap-1">
          <label :for="`invoice-item-${index}-batch`" class="text-xs font-medium text-fg-muted">No Batch</label>
          <input
            :id="`invoice-item-${index}-batch`"
            :value="item.batchNumber"
            type="text"
            aria-label="Nomor Batch"
            placeholder="No Batch"
            :disabled="disabled"
            :aria-invalid="Boolean(fieldError('batchNumber')) || undefined"
            :aria-describedby="fieldError('batchNumber') ? `invoice-item-${index}-batch-error` : undefined"
            :class="fieldControlClass({ invalid: Boolean(fieldError('batchNumber')) })"
            @input="updateField('batchNumber', $event.target.value)"
          />
          <span
            v-if="fieldError('batchNumber')"
            :id="`invoice-item-${index}-batch-error`"
            class="text-xs text-danger-strong"
          >
            {{ fieldError('batchNumber') }}
          </span>
        </div>

        <!-- Harga Beli/@ -->
        <div class="flex flex-col gap-1">
          <label :for="`invoice-item-${index}-price`" class="text-xs font-medium text-fg-muted">Harga Beli/@</label>
          <div
            class="flex items-center overflow-hidden rounded-lg border bg-surface"
            :class="fieldError('price') ? 'border-danger' : 'border-line-strong'"
          >
            <span class="border-r border-line bg-canvas px-2.5 py-2 text-xs font-semibold text-fg-muted">
              Rp.
            </span>
            <input
              :id="`invoice-item-${index}-price`"
              :value="item.price"
              type="number"
              min="0"
              step="any"
              aria-label="Harga Beli Satuan"
              placeholder="0"
              :disabled="disabled"
              :aria-invalid="Boolean(fieldError('price')) || undefined"
              :aria-describedby="fieldError('price') ? `invoice-item-${index}-price-error` : undefined"
              class="min-w-0 flex-1 border-0 bg-transparent px-3 py-2 font-sans text-sm text-fg tabular-nums focus:outline-none"
              @input="updateField('price', parseNumericInput($event.target.value))"
            />
          </div>
          <span
            v-if="fieldError('price')"
            :id="`invoice-item-${index}-price-error`"
            class="text-xs text-danger-strong"
          >
            {{ fieldError('price') }}
          </span>
        </div>

        <!-- Expired Date -->
        <div class="flex flex-col gap-1">
          <label :for="`invoice-item-${index}-expired`" class="text-xs font-medium text-fg-muted">Expired Date</label>
          <input
            :id="`invoice-item-${index}-expired`"
            :value="item.expiredDate"
            type="date"
            aria-label="Tanggal Kedaluwarsa"
            :disabled="disabled"
            :aria-invalid="Boolean(fieldError('expiredDate')) || undefined"
            :aria-describedby="fieldError('expiredDate') ? `invoice-item-${index}-expired-error` : undefined"
            :class="fieldControlClass({ invalid: Boolean(fieldError('expiredDate')) })"
            @input="updateField('expiredDate', $event.target.value)"
          />
          <span
            v-if="fieldError('expiredDate')"
            :id="`invoice-item-${index}-expired-error`"
            class="text-xs text-danger-strong"
          >
            {{ fieldError('expiredDate') }}
          </span>
        </div>

        <!-- Diskon -->
        <div class="flex flex-col gap-1">
          <label :for="`invoice-item-${index}-discount`" class="text-xs font-medium text-fg-muted">Diskon</label>
          <div class="flex items-center gap-1.5">
            <input
              :id="`invoice-item-${index}-discount`"
              :value="item.discount"
              type="number"
              min="0"
              step="any"
              aria-label="Diskon Item"
              placeholder="0"
              :disabled="disabled"
              :aria-invalid="Boolean(fieldError('discount')) || undefined"
              :aria-describedby="fieldError('discount') ? `invoice-item-${index}-discount-error` : undefined"
              :class="fieldControlClass({ invalid: Boolean(fieldError('discount')) })"
              @input="updateField('discount', parseNumericInput($event.target.value))"
            />
            <select
              :value="item.discountType"
              aria-label="Tipe Diskon"
              :disabled="disabled"
              :class="[fieldControlClass(), 'w-20 shrink-0']"
              @change="updateField('discountType', $event.target.value)"
            >
              <option value="percentage">%</option>
              <option value="nominal">Rp</option>
            </select>
          </div>
          <span
            v-if="fieldError('discount')"
            :id="`invoice-item-${index}-discount-error`"
            class="text-xs text-danger-strong"
          >
            {{ fieldError('discount') }}
          </span>
        </div>

        <!-- QTY -->
        <div class="flex flex-col gap-1">
          <label :for="`invoice-item-${index}-quantity`" class="text-xs font-medium text-fg-muted">QTY</label>
          <input
            :id="`invoice-item-${index}-quantity`"
            :value="item.quantity"
            type="number"
            min="1"
            step="any"
            aria-label="Jumlah Kuantitas"
            placeholder="0"
            required
            :disabled="disabled"
            :aria-invalid="Boolean(fieldError('quantity')) || undefined"
            :aria-describedby="fieldError('quantity') ? `invoice-item-${index}-quantity-error` : undefined"
            :class="fieldControlClass({ invalid: Boolean(fieldError('quantity')) })"
            @input="updateField('quantity', parseNumericInput($event.target.value))"
          />
          <span
            v-if="fieldError('quantity')"
            :id="`invoice-item-${index}-quantity-error`"
            class="text-xs text-danger-strong"
          >
            {{ fieldError('quantity') }}
          </span>
        </div>

        <!-- Sub Total -->
        <div class="flex flex-col gap-1">
          <label :for="`invoice-item-${index}-subtotal`" class="text-xs font-semibold text-fg">Sub Total</label>
          <div class="flex items-center overflow-hidden rounded-lg border border-line bg-surface">
            <span class="border-r border-line bg-canvas px-2.5 py-2 text-xs font-semibold text-fg-muted">
              Rp.
            </span>
            <input
              :id="`invoice-item-${index}-subtotal`"
              type="text"
              readonly
              aria-label="Subtotal Item"
              :value="formattedSubtotal"
              class="min-w-0 flex-1 border-0 bg-transparent px-3 py-2 font-sans text-sm font-bold text-fg tabular-nums focus:outline-none"
            />
          </div>
        </div>

        <!-- Repack -->
        <div class="flex flex-col gap-1">
          <label :for="`invoice-item-${index}-repack`" class="text-xs font-medium text-fg-muted">Repack</label>
          <select
            :id="`invoice-item-${index}-repack`"
            :value="item.isRepack ? 'true' : 'false'"
            aria-label="Pilihan Repack"
            :disabled="disabled"
            :class="fieldControlClass()"
            @change="updateField('isRepack', $event.target.value === 'true')"
          >
            <option value="false">Tidak</option>
            <option value="true">Ya</option>
          </select>
        </div>

        <!-- Margin -->
        <div class="flex flex-col gap-1">
          <label :for="`invoice-item-${index}-margin`" class="text-xs font-medium text-fg-muted">Margin</label>
          <select
            :id="`invoice-item-${index}-margin`"
            :value="item.margin"
            aria-label="Margin Keuntungan"
            :disabled="disabled"
            :aria-invalid="Boolean(fieldError('margin')) || undefined"
            :aria-describedby="fieldError('margin') ? `invoice-item-${index}-margin-error` : undefined"
            :class="fieldControlClass({ invalid: Boolean(fieldError('margin')) })"
            @change="updateField('margin', Number($event.target.value))"
          >
            <option v-for="m in STANDARD_MARGINS" :key="m.value" :value="m.value">
              {{ m.label }}
            </option>
          </select>
          <span
            v-if="fieldError('margin')"
            :id="`invoice-item-${index}-margin-error`"
            class="text-xs text-danger-strong"
          >
            {{ fieldError('margin') }}
          </span>
        </div>
      </div>

      <!-- Delete Action -->
      <div class="flex items-start justify-end lg:justify-center">
        <BaseButton
          variant="ghost-danger"
          size="icon"
          title="Hapus Obat Ini"
          :aria-label="`Hapus ${item.medicineName || 'Obat'}`"
          :disabled="disabled"
          @click="emit('remove', index)"
        >
          <template #icon><Trash2 class="size-4" aria-hidden="true" /></template>
        </BaseButton>
      </div>
    </div>
  </div>
</template>
