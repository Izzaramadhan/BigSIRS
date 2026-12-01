import { computed, onUnmounted, ref, watch } from 'vue';
import { useCombobox } from '@/composables/core/useCombobox';
import { createAvailableStockSearch } from './availableStock.helpers';

/**
 * State dan handler bersama untuk pemilih stok sediaan (`GoodsIssueStockSelect` & `PosSaleStockSelect`).
 */
export function useAvailableStockCombobox({
  modelValue,
  warehouseId,
  warehouseName,
  transactionDate,
  disabled,
  error,
  id,
  placeholder,
  ariaDescribedby,
  ariaLabelledby,
  emit,
  fetchStocks,
  debounceMs = 350,
  keepQueryOnSelect = false,
  immediateWarehouseWatch = false,
  syncModelFromOptions = false
}) {
  const isOpen = ref(false);
  const searchQuery = ref('');
  const options = ref([]);
  const loading = ref(false);
  const hasSearched = ref(false);
  const errorMessage = ref('');
  const selectedStockItem = ref(null);

  const isDisabled = computed(() => Boolean(disabled() || !warehouseId()));
  const trimmedQuery = computed(() => searchQuery.value.trim());

  const displayPlaceholder = computed(() => {
    if (!warehouseId()) {
      return 'Pilih gudang terlebih dahulu';
    }
    return placeholder();
  });

  const displayInputValue = computed(() => {
    if (selectedStockItem.value) {
      return selectedStockItem.value.item_name;
    }
    return searchQuery.value;
  });

  const shouldShowDropdown = computed(() => {
    if (isDisabled.value) return false;
    if (!isOpen.value) return false;
    if (selectedStockItem.value) return false;
    if (trimmedQuery.value.length === 0) return false;
    return true;
  });

  const {
    effectiveInvalid,
    listboxId,
    optionId,
    activeIndex,
    inputComboboxAriaAttrs,
    setOptionRef,
    resetOptionRefs,
    setHighlight,
    resetHighlight,
    handleEditableInputKeydown
  } = useCombobox({
    id,
    isOpen: shouldShowDropdown,
    optionCount: () => options.value.length,
    disabled: isDisabled,
    invalid: () => Boolean(error()),
    ariaLabelledby,
    ariaDescribedby,
    placeholder: displayPlaceholder
  });

  const {
    cancel: cancelPendingSearch,
    execute: executeSearch,
    isPending: isSearchPending,
    schedule: scheduleSearch
  } = createAvailableStockSearch({
    fetchStocks,
    getWarehouseId: warehouseId,
    getWarehouseName: warehouseName,
    getTransactionDate: transactionDate,
    debounceMs,
    options,
    hasSearched,
    errorMessage,
    loading,
    resetOptionRefs,
    setHighlight,
    resetHighlight
  });

  const resetResultsState = ({ open = false, clearQuery = false } = {}) => {
    cancelPendingSearch();
    if (clearQuery) {
      searchQuery.value = '';
    }
    resetOptionRefs();
    options.value = [];
    hasSearched.value = false;
    errorMessage.value = '';
    loading.value = false;
    isOpen.value = open;
    resetHighlight();
  };

  const handleInput = (valueOrEvent) => {
    if (isDisabled.value) return;

    if (selectedStockItem.value) {
      selectedStockItem.value = null;
      emit('update:modelValue', '');
      emit('clear');
    }

    const q = typeof valueOrEvent === 'string' ? valueOrEvent : valueOrEvent?.target?.value ?? '';
    searchQuery.value = q;
    const trimmed = q.trim();

    if (trimmed.length === 0) {
      resetResultsState({ open: false });
      return;
    }

    if (trimmed.length < 2) {
      resetResultsState({ open: true });
      return;
    }

    // Batalkan request sebelumnya & kosongkan opsi/highlight lama segera saat kata berubah
    resetResultsState({ open: true });
    loading.value = true;
    scheduleSearch(trimmed);
  };

  const handleFocus = () => {
    if (isDisabled.value || selectedStockItem.value) return;
    if (trimmedQuery.value.length === 0) return;

    isOpen.value = true;
    if (trimmedQuery.value.length >= 2 && !hasSearched.value && !loading.value) {
      executeSearch(trimmedQuery.value);
    }
  };

  const handleSelect = (stockItem) => {
    cancelPendingSearch();
    loading.value = false;
    selectedStockItem.value = stockItem;
    searchQuery.value = keepQueryOnSelect ? stockItem.item_name : '';
    resetOptionRefs();
    options.value = [];
    hasSearched.value = false;
    errorMessage.value = '';
    isOpen.value = false;
    resetHighlight();
    emit('update:modelValue', stockItem.stock_id);
    emit('select', stockItem);
  };

  const handleClear = () => {
    if (isDisabled.value) return;
    selectedStockItem.value = null;
    resetResultsState({ open: false, clearQuery: true });
    emit('update:modelValue', '');
    emit('clear');
  };

  const handleRetry = () => {
    errorMessage.value = '';
    hasSearched.value = false;
    if (trimmedQuery.value.length >= 2) {
      executeSearch(trimmedQuery.value);
    }
  };

  const handleKeyDown = (e) => {
    if (e.key === 'Enter' && shouldShowDropdown.value && (loading.value || isSearchPending())) {
      e.preventDefault();
      return;
    }

    handleEditableInputKeydown(e, {
      canOpen: !selectedStockItem.value && trimmedQuery.value.length >= 2,
      totalCount: options.value.length,
      onOpen: () => {
        isOpen.value = true;
        if (!hasSearched.value && !loading.value && trimmedQuery.value.length >= 2) {
          executeSearch(trimmedQuery.value);
        }
      },
      onClose: () => {
        isOpen.value = false;
        resetHighlight();
      },
      onSelect: (index) => {
        const chosen = options.value[index];
        if (chosen) handleSelect(chosen);
      }
    });
  };

  watch(
    warehouseId,
    (newWh, oldWh) => {
      if (newWh !== oldWh) {
        selectedStockItem.value = null;
        resetResultsState({ open: false, clearQuery: true });
        if (oldWh !== undefined && modelValue()) {
          emit('update:modelValue', '');
          emit('clear');
        }
      }
    },
    { immediate: immediateWarehouseWatch }
  );

  watch(
    modelValue,
    (newVal) => {
      if (!newVal) {
        if (keepQueryOnSelect && !selectedStockItem.value) return;
        selectedStockItem.value = null;
        if (keepQueryOnSelect) searchQuery.value = '';
      } else if (syncModelFromOptions && !selectedStockItem.value && options.value.length > 0) {
        const match = options.value.find((o) => String(o.stock_id) === String(newVal));
        if (match) selectedStockItem.value = match;
      }
    }
  );

  onUnmounted(() => {
    cancelPendingSearch();
  });

  return {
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
    highlightedIndex: activeIndex,
    inputComboboxAriaAttrs,
    setOptionRef,
    setHighlight,
    handleInput,
    handleFocus,
    handleSelect,
    handleClear,
    handleRetry,
    handleKeyDown
  };
}
