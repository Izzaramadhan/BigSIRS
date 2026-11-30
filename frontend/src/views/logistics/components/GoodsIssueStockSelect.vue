<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { ChevronDown, CircleAlert, LoaderCircle, Search, X } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { useCombobox } from '@/composables/core/useCombobox';
import goodsIssuesService from '@/services/logistics/goodsIssues.service';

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

// Component state
const isOpen = ref(false);
const searchQuery = ref('');
const options = ref([]);
const loading = ref(false);
const hasSearched = ref(false);
const errorMessage = ref('');
const selectedStockItem = ref(null);
const activeRequestId = ref(0);

const dropdownRef = ref(null);
const inputRef = ref(null);

let debounceTimer = null;
let currentAbortController = null;

const isDisabled = computed(() => {
  return props.disabled || !props.warehouseId;
});

const trimmedQuery = computed(() => searchQuery.value.trim());

const displayPlaceholder = computed(() => {
  if (!props.warehouseId) {
    return 'Pilih gudang terlebih dahulu';
  }
  return props.placeholder;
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
  id: () => props.id,
  isOpen: shouldShowDropdown,
  optionCount: () => options.value.length,
  disabled: isDisabled,
  invalid: () => Boolean(props.error),
  ariaLabelledby: () => props.ariaLabelledby,
  ariaDescribedby: () => props.ariaDescribedby,
  placeholder: displayPlaceholder
});

const highlightedIndex = activeIndex;

// Preserve exact warehouse stock row identity (stock_id / warehouse_stock_id / id)
const mapStock = (it) => {
  if (!it) return null;
  const stockId = it.stock_id ?? it.warehouse_stock_id ?? it.id;
  if (stockId === undefined || stockId === null || stockId === '') return null;

  const itemId = it.item_id ?? it.medicine_id ?? it.medicineId;
  const itemCode = it.item_code ?? it.medicine_code ?? it.medicineCode ?? '-';
  const itemName = it.item_name ?? it.medicine_name ?? it.medicineName ?? 'Sediaan Obat';
  const unitId = it.unit_id ?? it.medicine_unit_id ?? null;
  const unitName = it.unit_name ?? it.unit ?? 'Unit';
  const batchNumber = it.batch_number ?? it.batchNumber ?? '-';
  const expiryDate = it.expiry_date ?? it.expired_date ?? it.expiredDate ?? '-';
  const availableStock = Number(it.available_stock ?? it.availableStock ?? it.quantity ?? 0);
  const sellingPrice = Number(it.selling_price ?? it.price ?? it.unit_price ?? it.unitPrice ?? 0);
  const warehouseId = it.warehouse_id ?? it.warehouseId ?? props.warehouseId;
  const warehouseName = it.warehouse_name ?? it.warehouseName ?? props.warehouseName;

  return {
    id: stockId,
    stock_id: stockId,
    stockId,
    item_id: itemId,
    itemId,
    medicine_id: itemId,
    medicineId: itemId,
    item_code: itemCode,
    itemCode,
    medicine_code: itemCode,
    medicineCode: itemCode,
    item_name: itemName,
    itemName,
    name: itemName,
    unit_id: unitId,
    unitId,
    unit_name: unitName,
    unitName,
    unit: unitName,
    batch_number: batchNumber,
    batchNumber,
    expiry_date: expiryDate,
    expiryDate,
    expired_date: expiryDate,
    expiredDate: expiryDate,
    available_stock: availableStock,
    availableStock,
    selling_price: sellingPrice,
    sellingPrice,
    price: sellingPrice,
    unit_price: sellingPrice,
    unitPrice: sellingPrice,
    warehouse_id: warehouseId,
    warehouseId,
    warehouse_name: warehouseName,
    warehouseName
  };
};

// Strictly query /warehouses/{id}/available-stocks so expiry rules never diverge
const executeSearch = async (query) => {
  if (!props.warehouseId || query.length < 2) {
    loading.value = false;
    return;
  }

  if (currentAbortController) {
    currentAbortController.abort();
    currentAbortController = null;
  }
  currentAbortController = new AbortController();

  activeRequestId.value += 1;
  const reqId = activeRequestId.value;

  loading.value = true;
  errorMessage.value = '';

  try {
    const params = {
      search: query,
      issue_date: props.issueDate || undefined,
      per_page: 20
    };

    const res = await goodsIssuesService.getAvailableStocks(
      props.warehouseId,
      params,
      { signal: currentAbortController.signal }
    );

    if (reqId !== activeRequestId.value) return;

    const rawList = Array.isArray(res?.data)
      ? res.data
      : (Array.isArray(res) ? res : (res?.data?.data || []));

    const mapped = rawList.map(mapStock).filter(Boolean);
    resetOptionRefs();
    options.value = mapped;
    hasSearched.value = true;
    setHighlight(mapped.length > 0 ? 0 : -1);
  } catch (err) {
    if (err.name === 'CanceledError' || err.name === 'AbortError') return;
    if (reqId !== activeRequestId.value) return;

    errorMessage.value = 'Gagal memuat sediaan. Silakan coba lagi.';
    resetOptionRefs();
    options.value = [];
    hasSearched.value = true;
    resetHighlight();
  } finally {
    if (reqId === activeRequestId.value) {
      loading.value = false;
    }
  }
};

const handleInput = (e) => {
  if (isDisabled.value) return;

  if (selectedStockItem.value) {
    selectedStockItem.value = null;
    emit('update:modelValue', '');
    emit('clear');
  }

  const q = e.target.value;
  searchQuery.value = q;
  const trimmed = q.trim();

  if (debounceTimer) {
    clearTimeout(debounceTimer);
    debounceTimer = null;
  }

  if (trimmed.length === 0) {
    if (currentAbortController) {
      currentAbortController.abort();
      currentAbortController = null;
    }
    resetOptionRefs();
    options.value = [];
    hasSearched.value = false;
    errorMessage.value = '';
    loading.value = false;
    isOpen.value = false;
    resetHighlight();
    return;
  }

  if (trimmed.length === 1) {
    if (currentAbortController) {
      currentAbortController.abort();
      currentAbortController = null;
    }
    resetOptionRefs();
    options.value = [];
    hasSearched.value = false;
    errorMessage.value = '';
    loading.value = false;
    isOpen.value = true;
    resetHighlight();
    return;
  }

  isOpen.value = true;
  loading.value = true;
  errorMessage.value = '';

  debounceTimer = setTimeout(() => {
    executeSearch(trimmed);
  }, 350);
};

const handleFocus = () => {
  if (isDisabled.value) return;
  if (selectedStockItem.value) return;
  if (trimmedQuery.value.length === 0) return;

  if (trimmedQuery.value.length === 1) {
    isOpen.value = true;
    return;
  }

  isOpen.value = true;
  if (!hasSearched.value && !loading.value) {
    executeSearch(trimmedQuery.value);
  }
};

const handleBoxClick = () => {
  if (isDisabled.value) return;
  inputRef.value?.focus();
};

const handleKeyDown = (e) => {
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

const handleSelect = (stockItem) => {
  selectedStockItem.value = stockItem;
  searchQuery.value = '';
  resetOptionRefs();
  options.value = [];
  hasSearched.value = false;
  errorMessage.value = '';
  isOpen.value = false;
  resetHighlight();
  emit('update:modelValue', stockItem.stock_id);
  emit('select', stockItem);
};

const handleClear = (e) => {
  if (e) e.stopPropagation();
  selectedStockItem.value = null;
  searchQuery.value = '';
  resetOptionRefs();
  options.value = [];
  hasSearched.value = false;
  errorMessage.value = '';
  isOpen.value = false;
  resetHighlight();
  if (currentAbortController) {
    currentAbortController.abort();
    currentAbortController = null;
  }
  emit('update:modelValue', '');
  emit('clear');
  inputRef.value?.focus();
};

const handleRetry = () => {
  if (trimmedQuery.value.length >= 2) {
    executeSearch(trimmedQuery.value);
  }
};

const handleClickOutside = (e) => {
  if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
    isOpen.value = false;
  }
};

watch(
  () => props.warehouseId,
  (newWh, oldWh) => {
    if (newWh !== oldWh) {
      selectedStockItem.value = null;
      searchQuery.value = '';
      options.value = [];
      hasSearched.value = false;
      errorMessage.value = '';
      isOpen.value = false;

      if (debounceTimer) {
        clearTimeout(debounceTimer);
        debounceTimer = null;
      }
      if (currentAbortController) {
        currentAbortController.abort();
        currentAbortController = null;
      }

      if (oldWh !== undefined && props.modelValue) {
        emit('update:modelValue', '');
        emit('clear');
      }
    }
  },
  { immediate: true }
);

watch(
  () => props.modelValue,
  (newVal) => {
    if (!newVal) {
      selectedStockItem.value = null;
    } else if (!selectedStockItem.value && options.value.length > 0) {
      const match = options.value.find((o) => String(o.stock_id) === String(newVal));
      if (match) selectedStockItem.value = match;
    }
  }
);

onMounted(() => {
  document.addEventListener('click', handleClickOutside);
});

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside);
  if (debounceTimer) clearTimeout(debounceTimer);
  if (currentAbortController) currentAbortController.abort();
});
</script>

<template>
  <div ref="dropdownRef" class="relative w-full">
    <div
      class="select-box relative flex items-center"
      :class="{ 'is-disabled': isDisabled }"
      @click="handleBoxClick"
    >
      <Search
        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-fg-muted"
        aria-hidden="true"
      />

      <input
        :id="id"
        ref="inputRef"
        type="text"
        v-bind="inputComboboxAriaAttrs"
        :value="displayInputValue"
        :placeholder="displayPlaceholder"
        :disabled="isDisabled"
        autocomplete="off"
        :class="[
          fieldControlClass({ invalid: effectiveInvalid, withIcon: true }),
          'main-search-input pr-12'
        ]"
        @input="handleInput"
        @focus="handleFocus"
        @keydown="handleKeyDown"
      />

      <div class="absolute top-1/2 right-3 flex -translate-y-1/2 items-center gap-1.5">
        <button
          v-if="(selectedStockItem || searchQuery) && !isDisabled"
          type="button"
          class="inline-flex size-6 cursor-pointer items-center justify-center rounded text-fg-muted transition-colors hover:bg-canvas hover:text-fg"
          title="Hapus sediaan terpilih"
          aria-label="Hapus sediaan terpilih"
          @click.stop="handleClear"
        >
          <X class="size-3.5" aria-hidden="true" />
        </button>

        <LoaderCircle
          v-if="loading"
          class="size-4 animate-spin text-primary"
          aria-hidden="true"
        />
        <ChevronDown
          v-else
          class="size-4 text-fg-muted transition-transform"
          :class="{ 'rotate-180': shouldShowDropdown }"
          aria-hidden="true"
        />
      </div>
    </div>

    <div
      v-if="shouldShowDropdown"
      class="dropdown-popover absolute right-0 left-0 z-30 mt-1.5 max-h-72 overflow-y-auto rounded-xl border border-line bg-surface shadow-lg"
    >
      <div class="p-1.5">
        <div
          v-if="trimmedQuery.length === 1"
          :id="listboxId"
          role="status"
          aria-live="polite"
          class="flex items-center gap-2 px-3 py-2.5 text-sm text-fg-muted"
        >
          <CircleAlert class="size-4 shrink-0 text-fg-muted" aria-hidden="true" />
          <span class="font-medium">Ketik minimal 2 karakter</span>
        </div>

        <div
          v-else-if="loading && options.length === 0"
          :id="listboxId"
          role="status"
          aria-live="polite"
          class="flex items-center gap-2 px-3 py-3 text-sm text-fg-muted"
        >
          <LoaderCircle class="size-4 animate-spin text-primary" aria-hidden="true" />
          <span>Mencari sediaan...</span>
        </div>

        <div
          v-else-if="errorMessage"
          :id="listboxId"
          role="status"
          aria-live="polite"
          class="flex flex-col items-start gap-2 px-3 py-3 text-sm"
        >
          <span class="font-medium text-danger-strong">{{ errorMessage }}</span>
          <BaseButton
            variant="secondary"
            size="sm"
            class="btn-retry"
            @click.stop="handleRetry"
          >
            Coba Lagi
          </BaseButton>
        </div>

        <div
          v-else-if="hasSearched && options.length === 0"
          :id="listboxId"
          role="status"
          aria-live="polite"
          class="px-3 py-3 text-sm font-medium text-fg-muted"
        >
          Sediaan tidak ditemukan pada gudang ini
        </div>

        <ul
          v-else-if="options.length > 0"
          :id="listboxId"
          role="listbox"
          aria-label="Pilihan stok sediaan"
          class="flex list-none flex-col gap-0.5 p-0"
        >
          <li
            v-for="(opt, idx) in options"
            :id="optionId(idx)"
            :key="opt.stock_id"
            :ref="(el) => setOptionRef(idx, el)"
            role="option"
            :aria-selected="String(opt.stock_id) === String(modelValue) ? 'true' : 'false'"
            class="option-item cursor-pointer rounded-lg px-3 py-2 text-left transition-colors hover:bg-canvas"
            :class="{
              'bg-primary-subtle': highlightedIndex === idx || String(opt.stock_id) === String(modelValue)
            }"
            @click="handleSelect(opt)"
            @mouseenter="setHighlight(idx)"
          >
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
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
