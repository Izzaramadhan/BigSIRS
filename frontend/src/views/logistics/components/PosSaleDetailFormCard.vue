<script setup>
import { computed } from 'vue';
import { ChevronDown, ChevronUp, Plus, Save, X } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import PosSaleStockSelect from './PosSaleStockSelect.vue';
import { getStockUnitPrice } from './posSale.helpers';

const props = defineProps({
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
    type: Number,
    default: 1
  },
  saleDate: {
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
  addItemError: {
    type: String,
    default: ''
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
  refreshing: {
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
  formatRupiah: {
    type: Function,
    required: true
  }
});

const emit = defineEmits([
  'toggle-collapse',
  'update:warehouseId',
  'update:quantity',
  'stock-select',
  'stock-clear',
  'retry-warehouses',
  'clear-quantity-error',
  'submit',
  'reset'
]);

const unitLabel = computed(
  () => props.selectedMedicine?.unit_name || props.selectedMedicine?.unit || ''
);

const expiryLabel = computed(
  () => props.selectedMedicine?.expiry_date || props.selectedMedicine?.expired_date || ''
);

const handleWarehouseChange = (rawValue) => {
  const match = props.warehouses.find((w) => String(w.id) === String(rawValue));
  emit('update:warehouseId', match ? match.id : rawValue);
};

const handleQuantityInput = (value) => {
  if (value === '') {
    emit('update:quantity', 0);
  } else {
    const parsed = Number(value);
    emit('update:quantity', Number.isNaN(parsed) ? 0 : parsed);
  }
  emit('clear-quantity-error');
};
</script>

<template>
  <section class="rounded-xl border border-line bg-surface print:hidden">
    <header class="flex items-center justify-between gap-2 border-b border-line bg-canvas px-4 py-3">
      <div class="flex items-center gap-2.5">
        <Plus class="size-4 text-primary-strong" aria-hidden="true" />
        <h2 class="text-sm font-semibold text-fg">FORM DETAIL</h2>
      </div>
      <BaseButton
        variant="ghost"
        size="icon"
        :aria-expanded="!isCollapsed"
        :title="isCollapsed ? 'Buka Form Detail' : 'Tutup Form Detail'"
        :aria-label="isCollapsed ? 'Buka Form Detail' : 'Tutup Form Detail'"
        @click="emit('toggle-collapse')"
      >
        <template #icon>
          <ChevronDown v-if="isCollapsed" class="size-4" aria-hidden="true" />
          <ChevronUp v-else class="size-4" aria-hidden="true" />
        </template>
      </BaseButton>
    </header>

    <div v-show="!isCollapsed" class="p-4">
      <form class="flex flex-col gap-4" novalidate @submit.prevent="emit('submit')">
        <BaseAlert v-if="addItemError" tone="danger" role="alert">
          {{ addItemError }}
        </BaseAlert>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1.2fr)_minmax(0,0.8fr)]">
          <BaseField
            id="detail-input-medicine"
            label="Nama Sediaan"
            required
            :error="formErrors.medicineId"
          >
            <PosSaleStockSelect
              id="detail-input-medicine"
              :model-value="stockId"
              :warehouse-id="warehouseId"
              :warehouse-name="warehouseName"
              :sale-date="saleDate"
              :error="formErrors.medicineId"
              @select="emit('stock-select', $event)"
              @clear="emit('stock-clear')"
            />
          </BaseField>

          <div class="flex flex-col gap-2">
            <BaseField
              id="detail-input-warehouse"
              v-slot="field"
              label="Gudang"
              required
              :disabled="optionsLoading || warehouses.length === 0"
              :error="formErrors.warehouseId"
            >
              <select
                v-bind="field"
                :value="warehouseId"
                required
                :class="fieldControlClass({ invalid: Boolean(formErrors.warehouseId || optionsError) })"
                @change="handleWarehouseChange($event.target.value)"
              >
                <option v-if="optionsLoading" value="" disabled>
                  Memuat daftar gudang...
                </option>
                <option v-else-if="optionsError" value="" disabled>
                  Gagal memuat daftar gudang
                </option>
                <option v-else-if="warehouses.length === 0" value="" disabled>
                  Data gudang kosong
                </option>
                <option
                  v-for="wh in warehouses"
                  :key="wh.id"
                  :value="wh.id"
                >
                  {{ wh.name }}
                </option>
              </select>
            </BaseField>

            <BaseAlert v-if="optionsError" tone="warning" role="alert">
              <span>{{ optionsError }}</span>
              <template #action>
                <BaseButton
                  variant="secondary"
                  size="sm"
                  :disabled="optionsLoading"
                  @click="emit('retry-warehouses')"
                >
                  {{ optionsLoading ? 'Memuat...' : 'Coba Lagi' }}
                </BaseButton>
              </template>
            </BaseAlert>
          </div>

          <div class="flex flex-col gap-1">
            <BaseField
              id="detail-input-qty"
              v-slot="field"
              label="Jumlah"
              required
              :disabled="!selectedMedicine || submitting || refreshing"
              :error="quantityErrorText"
            >
              <BaseInput
                v-bind="field"
                :model-value="quantity"
                type="number"
                min="1"
                :max="selectedMedicine ? maxAvailableStock : undefined"
                placeholder="Jumlah"
                required
                :disabled="!selectedMedicine || submitting || refreshing"
                @update:model-value="handleQuantityInput"
              />
            </BaseField>

            <span v-if="selectedMedicine && !quantityErrorText" class="text-xs text-fg-muted">
              Stok tersedia: <strong>{{ maxAvailableStock }} {{ unitLabel }}</strong>
            </span>
          </div>
        </div>

        <div
          v-if="selectedMedicine"
          class="flex flex-wrap items-center gap-2 rounded-lg border border-line bg-canvas p-3"
        >
          <BaseBadge tone="neutral" size="sm">
            Satuan: {{ unitLabel }}
          </BaseBadge>
          <BaseBadge v-if="selectedMedicine.batch_number" tone="neutral" size="sm">
            No. Batch: {{ selectedMedicine.batch_number }}
          </BaseBadge>
          <BaseBadge v-if="expiryLabel" tone="neutral" size="sm">
            Tgl. Kadaluarsa: {{ expiryLabel }}
          </BaseBadge>
          <BaseBadge tone="neutral" size="sm">
            Harga Jual: {{ formatRupiah(getStockUnitPrice(selectedMedicine)) }}
          </BaseBadge>
          <BaseBadge tone="neutral" size="sm">
            Stok Tersedia: {{ selectedMedicine.available_stock ?? selectedMedicine.availableStock }} {{ unitLabel }}
          </BaseBadge>
          <BaseBadge tone="primary" size="sm">
            Sub Total: {{ formatRupiah(previewSubtotal) }}
          </BaseBadge>
        </div>

        <div class="flex flex-wrap items-center gap-2 border-t border-line pt-4">
          <BaseButton
            type="submit"
            variant="primary"
            :loading="submitting"
            :disabled="!isFormValid || submitting || refreshing"
          >
            <template #icon><Save class="size-4" aria-hidden="true" /></template>
            {{ submitting ? 'Menyimpan...' : 'Simpan' }}
          </BaseButton>

          <BaseButton
            variant="secondary"
            :disabled="submitting || refreshing"
            @click="emit('reset')"
          >
            <template #icon><X class="size-4" aria-hidden="true" /></template>
            Reset
          </BaseButton>
        </div>
      </form>
    </div>
  </section>
</template>
