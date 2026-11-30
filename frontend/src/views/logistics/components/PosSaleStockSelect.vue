<script setup>
import { computed, onMounted, onUnmounted, ref, toValue, watch } from 'vue';
import axios from 'axios';
import { ChevronDown, CircleAlert, LoaderCircle, Search, X } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { useBaseFieldContext } from '@/composables/core/useBaseFieldContext';
import posSalesService from '@/services/logistics/posSales.service';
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

const fieldContext = useBaseFieldContext();
const matchesFieldContext = computed(() =>
  fieldContext ? !props.id || props.id === toValue(fieldContext.controlId) : false
);

const effectiveAriaDescribedby = computed(
  () =>
    props.ariaDescribedby ||
    (matchesFieldContext.value ? toValue(fieldContext.describedById) : '') ||
    undefined
);

const effectiveAriaLabelledby = computed(
  () =>
    props.ariaLabelledby ||
    (matchesFieldContext.value ? toValue(fieldContext.labelId) : '') ||
    undefined
);

const effectiveInvalid = computed(
  () =>
    Boolean(props.error) ||
    (matchesFieldContext.value && Boolean(toValue(fieldContext.invalid)))
);

const isOpen = ref(false);
const searchQuery = ref('');
const options = ref([]);
const loading = ref(false);
const hasSearched = ref(false);
const errorMessage = ref('');
const selectedStockItem = ref(null);
const highlightedIndex = ref(-1);
const activeRequestId = ref(0);

const containerRef = ref(null);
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

const mapStock = (it) => {
  if (!it) return null;
  const stockId = it.stock_id ?? it.id;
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
    unitPrice: sellingPrice,
    unit_price: sellingPrice,
    warehouse_id: warehouseId,
    warehouseId,
    warehouse_name: warehouseName,
    warehouseName
  };
};

const isCancelError = (err) => {
  return (
    axios.isCancel(err) ||
    err?.name === 'CanceledError' ||
    err?.name === 'AbortError' ||
    err?.code === 'ERR_CANCELED' ||
    err?.message === 'canceled'
  );
};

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
      issue_date: props.saleDate || undefined,
      per_page: 20
    };

    let res;
    try {
      res = await posSalesService.getAvailableStocks(
        props.warehouseId,
        params,
        { signal: currentAbortController.signal }
      );
    } catch (err) {
      if (isCancelError(err)) return;
      res = await posSalesService.getWarehouseStocks(
        { warehouse_id: props.warehouseId, ...params },
        { signal: currentAbortController.signal }
      );
    }

    if (reqId !== activeRequestId.value) return;

    const rawList = Array.isArray(res?.data)
      ? res.data
      : (Array.isArray(res) ? res : (res?.data?.data || []));

    const mapped = rawList.map(mapStock).filter(Boolean);
    options.value = mapped;
    hasSearched.value = true;
    highlightedIndex.value = mapped.length > 0 ? 0 : -1;
  } catch (err) {
    if (isCancelError(err)) return;
    if (reqId !== activeRequestId.value) return;

    errorMessage.value = 'Gagal memuat sediaan. Silakan coba lagi.';
    options.value = [];
    hasSearched.value = true;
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
    options.value = [];
    hasSearched.value = false;
    errorMessage.value = '';
    loading.value = false;
    isOpen.value = false;
    return;
  }

  isOpen.value = true;

  if (trimmed.length < 2) {
    if (currentAbortController) {
      currentAbortController.abort();
      currentAbortController = null;
    }
    options.value = [];
    hasSearched.value = false;
    errorMessage.value = '';
    loading.value = false;
    return;
  }

  loading.value = true;
  debounceTimer = setTimeout(() => {
    executeSearch(trimmed);
  }, 300);
};

const handleFocus = () => {
  if (isDisabled.value) return;
  if (!selectedStockItem.value && trimmedQuery.value.length >= 1) {
    isOpen.value = true;
  }
};

const handleBoxClick = () => {
  if (isDisabled.value) return;
  inputRef.value?.focus();
};

const handleSelect = (item) => {
  selectedStockItem.value = item;
  searchQuery.value = item.item_name;
  isOpen.value = false;
  hasSearched.value = false;
  options.value = [];
  errorMessage.value = '';

  emit('update:modelValue', item.stock_id);
  emit('select', item);
};

const handleClear = () => {
  if (isDisabled.value) return;
  selectedStockItem.value = null;
  searchQuery.value = '';
  options.value = [];
  hasSearched.value = false;
  errorMessage.value = '';
  loading.value = false;
  isOpen.value = false;
  highlightedIndex.value = -1;

  if (currentAbortController) {
    currentAbortController.abort();
    currentAbortController = null;
  }

  emit('update:modelValue', '');
  emit('clear');
  inputRef.value?.focus();
};

const handleKeyDown = (e) => {
  if (!isOpen.value || selectedStockItem.value) {
    if (e.key === 'ArrowDown' && !selectedStockItem.value && trimmedQuery.value.length >= 2) {
      isOpen.value = true;
      e.preventDefault();
    }
    return;
  }

  if (e.key === 'ArrowDown') {
    e.preventDefault();
    if (options.value.length > 0) {
      highlightedIndex.value = (highlightedIndex.value + 1) % options.value.length;
    }
  } else if (e.key === 'ArrowUp') {
    e.preventDefault();
    if (options.value.length > 0) {
      highlightedIndex.value = (highlightedIndex.value - 1 + options.value.length) % options.value.length;
    }
  } else if (e.key === 'Enter') {
    if (highlightedIndex.value >= 0 && highlightedIndex.value < options.value.length) {
      e.preventDefault();
      handleSelect(options.value[highlightedIndex.value]);
    }
  } else if (e.key === 'Escape') {
    e.preventDefault();
    isOpen.value = false;
  }
};

const handleClickOutside = (event) => {
  if (containerRef.value && !containerRef.value.contains(event.target)) {
    isOpen.value = false;
  }
};

const retrySearch = () => {
  errorMessage.value = '';
  if (trimmedQuery.value.length >= 2) {
    executeSearch(trimmedQuery.value);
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
      loading.value = false;
      isOpen.value = false;
      highlightedIndex.value = -1;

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
  }
);

watch(
  () => props.modelValue,
  (newVal) => {
    if (!newVal && selectedStockItem.value) {
      selectedStockItem.value = null;
      searchQuery.value = '';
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
  <div ref="containerRef" class="relative w-full">
    <div
      class="relative flex items-center"
      :class="{ 'opacity-65': isDisabled }"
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
        :value="displayInputValue"
        :placeholder="displayPlaceholder"
        :disabled="isDisabled"
        :aria-invalid="effectiveInvalid || undefined"
        :aria-describedby="effectiveAriaDescribedby"
        :aria-labelledby="effectiveAriaLabelledby"
        autocomplete="off"
        :class="[
          fieldControlClass({ invalid: effectiveInvalid, withIcon: true }),
          'pr-12'
        ]"
        @input="handleInput"
        @focus="handleFocus"
        @keydown="handleKeyDown"
      />

      <div class="absolute top-1/2 right-3 flex -translate-y-1/2 items-center gap-1.5">
        <button
          v-if="(selectedStockItem || searchQuery) && !isDisabled"
          type="button"
          class="inline-flex size-6 cursor-pointer items-center justify-center rounded border-0 bg-transparent text-fg-muted transition-colors hover:bg-canvas hover:text-fg"
          title="Hapus pilihan"
          aria-label="Hapus pilihan"
          tabindex="-1"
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
      class="absolute right-0 left-0 z-30 mt-1.5 max-h-72 overflow-y-auto rounded-xl border border-line bg-surface shadow-lg"
    >
      <div class="p-1.5">
        <div
          v-if="trimmedQuery.length === 1"
          class="flex items-center gap-2 px-3 py-2.5 text-sm text-fg-muted"
        >
          <CircleAlert class="size-4 shrink-0 text-fg-muted" aria-hidden="true" />
          <span class="font-medium">Ketik minimal 2 karakter untuk mencari sediaan...</span>
        </div>

        <div
          v-else-if="loading"
          class="flex items-center gap-2 px-3 py-3 text-sm text-fg-muted"
        >
          <LoaderCircle class="size-4 animate-spin text-primary" aria-hidden="true" />
          <span>Mencari stok sediaan di {{ warehouseName || 'gudang' }}...</span>
        </div>

        <div
          v-else-if="errorMessage"
          class="flex flex-col items-start gap-2 px-3 py-3 text-sm"
        >
          <span class="font-medium text-danger-strong">{{ errorMessage }}</span>
          <BaseButton
            variant="secondary"
            size="sm"
            @click.stop="retrySearch"
          >
            Coba Lagi
          </BaseButton>
        </div>

        <div
          v-else-if="options.length === 0 && hasSearched"
          class="flex flex-col gap-0.5 px-3 py-3 text-sm"
        >
          <span class="font-semibold text-fg">Sediaan tidak ditemukan</span>
          <span class="text-xs text-fg-muted">
            Tidak ada stok aktif di {{ warehouseName || 'gudang' }} yang cocok dengan "{{ searchQuery }}".
          </span>
        </div>

        <ul
          v-else-if="options.length > 0"
          role="listbox"
          aria-label="Pilihan stok sediaan"
          class="flex list-none flex-col gap-0.5 p-0"
        >
          <li
            v-for="(item, index) in options"
            :key="item.stock_id || index"
            role="option"
            :aria-selected="index === highlightedIndex || String(item.stock_id) === String(modelValue)"
            class="cursor-pointer rounded-lg px-3 py-2 text-left transition-colors hover:bg-canvas"
            :class="{
              'bg-primary-subtle': index === highlightedIndex || String(item.stock_id) === String(modelValue)
            }"
            @click="handleSelect(item)"
            @mouseenter="highlightedIndex = index"
          >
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
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
