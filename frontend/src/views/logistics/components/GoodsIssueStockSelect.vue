<script setup>
import { useAvailableStockCombobox } from '@/composables/logistics/useAvailableStockCombobox';
import goodsIssuesService from '@/services/logistics/goodsIssues.service';
import AvailableStockCombobox from './AvailableStockCombobox.vue';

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
  issueDate: {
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
  transactionDate: () => props.issueDate,
  disabled: () => props.disabled,
  error: () => props.error,
  id: () => props.id,
  placeholder: () => props.placeholder,
  ariaDescribedby: () => props.ariaDescribedby,
  ariaLabelledby: () => props.ariaLabelledby,
  emit,
  fetchStocks: goodsIssuesService.getAvailableStocks,
  debounceMs: 350,
  keepQueryOnSelect: false,
  immediateWarehouseWatch: true,
  syncModelFromOptions: true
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
    clear-aria-label="Hapus sediaan terpilih"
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
    min-char-message="Ketik minimal 2 karakter"
    loading-message="Mencari sediaan..."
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
      <div class="px-3 py-3 text-sm font-medium text-fg-muted">
        Sediaan tidak ditemukan pada gudang ini
      </div>
    </template>

    <template #option="{ option: opt }">
      <div class="font-semibold text-fg">{{ opt.item_name }}</div>
      <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-fg-muted">
        <span>Kode: <strong class="text-fg">{{ opt.item_code }}</strong></span>
        <span aria-hidden="true">•</span>
        <span>Stok: <strong class="text-primary-strong">{{ opt.available_stock }} {{ opt.unit_name }}</strong></span>
        <span aria-hidden="true">•</span>
        <span>Batch: <strong class="text-fg">{{ opt.batch_number }}</strong></span>
        <template v-if="opt.expiry_date && opt.expiry_date !== '-'">
          <span aria-hidden="true">•</span>
          <span>Exp: <strong class="text-fg">{{ opt.expiry_date }}</strong></span>
        </template>
      </div>
    </template>
  </AvailableStockCombobox>
</template>
