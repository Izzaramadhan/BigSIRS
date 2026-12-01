<script setup>
import { useAvailableStockCombobox } from '@/composables/logistics/useAvailableStockCombobox';
import posSalesService from '@/services/logistics/posSales.service';
import AvailableStockCombobox from './AvailableStockCombobox.vue';
import { formatRupiah } from './posSale.helpers';

const props = defineProps({
  modelValue: {
    type: [Number, String],
    default: ''
  },
  warehouseId: {
    type: [Number, String],
    default: ''
  },
  warehouseName: {
    type: String,
    default: ''
  },
  saleDate: {
    type: String,
    default: ''
  },
  disabled: {
    type: Boolean,
    default: false
  },
  error: {
    type: String,
    default: ''
  },
  id: {
    type: String,
    default: 'detail-input-medicine'
  },
  placeholder: {
    type: String,
    default: 'Cari nama atau kode sediaan...'
  },
  ariaDescribedby: {
    type: String,
    default: ''
  },
  ariaLabelledby: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['update:modelValue', 'select', 'clear']);

const {
  isOpen,
  searchQuery,
  options,
  loading,
  hasSearched,
  errorMessage,
  selectedStockItem,
  isDisabled,
  trimmedQuery,
  displayPlaceholder,
  displayInputValue,
  shouldShowDropdown,
  effectiveInvalid,
  listboxId,
  optionId,
  highlightedIndex,
  inputComboboxAriaAttrs,
  setOptionRef,
  setHighlight,
  handleInput,
  handleFocus,
  handleSelect,
  handleClear,
  handleRetry,
  handleKeyDown
} = useAvailableStockCombobox({
  modelValue: () => props.modelValue,
  warehouseId: () => props.warehouseId,
  warehouseName: () => props.warehouseName,
  transactionDate: () => props.saleDate,
  disabled: () => props.disabled,
  error: () => props.error,
  id: () => props.id,
  placeholder: () => props.placeholder,
  ariaDescribedby: () => props.ariaDescribedby,
  ariaLabelledby: () => props.ariaLabelledby,
  emit,
  fetchStocks: posSalesService.getAvailableStocks,
  debounceMs: 300,
  keepQueryOnSelect: true,
  immediateWarehouseWatch: false,
  syncModelFromOptions: false
});

defineExpose({
  isOpen,
  searchQuery,
  options,
  loading,
  hasSearched,
  errorMessage,
  selectedStockItem
});
</script>

<template>
  <AvailableStockCombobox
    :id="id"
    :model-value="modelValue"
    :is-disabled="isDisabled"
    :effective-invalid="effectiveInvalid"
    :input-combobox-aria-attrs="inputComboboxAriaAttrs"
    :display-input-value="displayInputValue"
    :display-placeholder="displayPlaceholder"
    :has-clearable-value="Boolean(selectedStockItem || searchQuery)"
    clear-aria-label="Hapus pilihan"
    :clear-tabindex="-1"
    :loading="loading"
    :has-searched="hasSearched"
    :should-show-dropdown="shouldShowDropdown"
    :trimmed-query="trimmedQuery"
    :error-message="errorMessage"
    :options="options"
    :highlighted-index="highlightedIndex"
    :listbox-id="listboxId"
    :option-id="optionId"
    :set-option-ref="setOptionRef"
    min-char-message="Ketik minimal 2 karakter untuk mencari sediaan..."
    :loading-message="`Mencari stok sediaan di ${warehouseName || 'gudang'}...`"
    @input="handleInput"
    @focus="handleFocus"
    @keydown="handleKeyDown"
    @clear="handleClear"
    @retry="handleRetry"
    @select="handleSelect"
    @highlight="setHighlight"
    @close-dropdown="isOpen = false"
  >
    <template #empty>
      <div class="flex flex-col gap-0.5 px-3 py-3 text-sm">
        <span class="font-semibold text-fg">Sediaan tidak ditemukan</span>
        <span class="text-xs text-fg-muted">
          Tidak ada stok aktif di {{ warehouseName || 'gudang' }} yang cocok dengan "{{ searchQuery }}".
        </span>
      </div>
    </template>

    <template #option="{ option: item }">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="font-semibold text-fg">{{ item.item_name }}</span>
        <span class="rounded bg-primary-subtle px-2 py-0.5 text-xs font-bold text-primary-strong tabular-nums">
          {{ item.available_stock }} {{ item.unit_name }}
        </span>
      </div>
      <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-fg-muted">
        <span>Kode: <strong class="text-fg">{{ item.item_code }}</strong></span>
        <span aria-hidden="true">•</span>
        <span>Batch: <strong class="text-fg">{{ item.batch_number }}</strong></span>
        <span aria-hidden="true">•</span>
        <span>Exp: <strong class="text-fg">{{ item.expiry_date }}</strong></span>
        <span aria-hidden="true">•</span>
        <span class="font-medium text-primary-strong">
          Harga: <strong>{{ formatRupiah(item.selling_price) }}</strong>
        </span>
      </div>
    </template>
  </AvailableStockCombobox>
</template>
