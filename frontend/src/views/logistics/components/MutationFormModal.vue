<script setup>
import { computed, onUnmounted, reactive, ref, useId, watch } from 'vue';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import mutationsService from '@/services/logistics/mutations.service';
import { normalizeApiError } from '@/utils/http-error';
import MutationFormItemsCard from './MutationFormItemsCard.vue';
import MutationFormMetadataCard from './MutationFormMetadataCard.vue';
import {
  buildMutationPayload,
  buildMutationSelectedItem,
  calculateMutationTotalValue,
  filterMutationAvailableStocks,
  getMutationItemQuantityError,
  getNowLocalDateTime,
  hasDuplicateMutationItem,
  mapMutationApiErrors,
  normalizeMutationAvailableStocks,
  normalizeWarehouseOptions,
  validateMutationForm
} from './mutation.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  warehouses: {
    type: Array,
    default: () => []
  },
  medicines: {
    type: Array,
    default: () => []
  },
  isSubmitting: {
    type: Boolean,
    default: false
  },
  apiErrors: {
    type: Object,
    default: () => ({})
  },
  submitError: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['close', 'submit']);

const formId = useId();
const formData = reactive({
  date: getNowLocalDateTime(),
  sourceWarehouseId: '',
  targetWarehouseId: '',
  notes: '',
  items: []
});

const clientFieldErrors = ref({});
const serverFieldErrors = ref({});
const clientRowErrors = ref({});
const serverRowErrors = ref({});
const lastSubmittedRowKeys = ref([]);

const warehouseStocks = ref([]);
const loadingStocks = ref(false);
const stockLoadError = ref('');
let latestStockRequest = 0;
let rowKeySequence = 0;

// Search & confirmation state
const searchQuery = ref('');
const isSearchFocused = ref(false);
const itemWarningMessage = ref('');
let warningTimeout = null;
const showWarehouseChangeConfirm = ref(false);
const pendingWarehouseId = ref('');

const fieldErrors = computed(() => ({
  ...serverFieldErrors.value,
  ...clientFieldErrors.value
}));

const normalizedWarehouses = computed(() =>
  normalizeWarehouseOptions(props.warehouses).map((wh) => ({
    ...wh,
    id: Number(wh.id)
  }))
);

const availableStocks = computed(() =>
  normalizeMutationAvailableStocks(warehouseStocks.value, props.medicines)
);

const searchResults = computed(() =>
  filterMutationAvailableStocks(availableStocks.value, searchQuery.value)
);

const totalSediaanValue = computed(() => calculateMutationTotalValue(formData.items));

const hasItemErrors = computed(() => {
  if (formData.items.length === 0) return true;
  return formData.items.some((it) => Boolean(getMutationItemQuantityError(it)));
});

function getRowQuantityError(row) {
  const key = String(row.id);
  if (clientRowErrors.value[key]) {
    return clientRowErrors.value[key];
  }
  const liveMsg = getMutationItemQuantityError(row);
  if (liveMsg) {
    return liveMsg;
  }
  if (serverRowErrors.value[key]) {
    return serverRowErrors.value[key];
  }
  return '';
}

function clearFieldError(field) {
  if (clientFieldErrors.value[field]) {
    const next = { ...clientFieldErrors.value };
    delete next[field];
    clientFieldErrors.value = next;
  }
  if (serverFieldErrors.value[field]) {
    const next = { ...serverFieldErrors.value };
    delete next[field];
    serverFieldErrors.value = next;
  }
}

function clearRowErrorsByKey(key) {
  if (clientRowErrors.value[key]) {
    const nextClient = { ...clientRowErrors.value };
    delete nextClient[key];
    clientRowErrors.value = nextClient;
  }
  if (serverRowErrors.value[key]) {
    const nextServer = { ...serverRowErrors.value };
    delete nextServer[key];
    serverRowErrors.value = nextServer;
  }
}

function handleRowQtyChange(row) {
  clearRowErrorsByKey(String(row.id));
  clearFieldError('items');
}

// Load stocks for warehouse while discarding stale responses from prior selections
const loadWarehouseStocks = async (warehouseId) => {
  const requestId = ++latestStockRequest;

  if (!warehouseId) {
    warehouseStocks.value = [];
    loadingStocks.value = false;
    stockLoadError.value = '';
    return;
  }

  loadingStocks.value = true;
  stockLoadError.value = '';
  try {
    const res = await mutationsService.getWarehouseStocks({
      warehouse_id: Number(warehouseId),
      all: 1
    });
    if (requestId !== latestStockRequest) {
      return;
    }
    warehouseStocks.value = res?.data || [];
  } catch (err) {
    if (requestId !== latestStockRequest) {
      return;
    }
    warehouseStocks.value = [];
    const normalized = normalizeApiError(
      err,
      err?.message || 'Gagal memuat stok sediaan dari gudang asal.'
    );
    stockLoadError.value = normalized.message;
  } finally {
    if (requestId === latestStockRequest) {
      loadingStocks.value = false;
    }
  }
};

const applySourceWarehouseChange = async (newId) => {
  formData.sourceWarehouseId = newId;
  formData.items = [];
  clientRowErrors.value = {};
  serverRowErrors.value = {};
  lastSubmittedRowKeys.value = [];
  searchQuery.value = '';
  itemWarningMessage.value = '';
  clearFieldError('sourceWarehouseId');
  clearFieldError('items');

  if (Number(formData.targetWarehouseId) === Number(newId)) {
    formData.targetWarehouseId = '';
  }

  await loadWarehouseStocks(newId);
};

const handleSourceWarehouseChange = (event) => {
  if (props.isSubmitting) return;
  const newId = event.target.value ? Number(event.target.value) : '';

  if (newId === formData.sourceWarehouseId) {
    return;
  }

  if (formData.items.length > 0) {
    pendingWarehouseId.value = newId;
    showWarehouseChangeConfirm.value = true;
    event.target.value = formData.sourceWarehouseId || '';
  } else {
    applySourceWarehouseChange(newId);
  }
};

const confirmWarehouseChange = () => {
  showWarehouseChangeConfirm.value = false;
  const nextId = pendingWarehouseId.value;
  pendingWarehouseId.value = '';
  applySourceWarehouseChange(nextId);
};

const cancelWarehouseChange = () => {
  showWarehouseChangeConfirm.value = false;
  pendingWarehouseId.value = '';
};

const selectStockItem = (item) => {
  if (props.isSubmitting) return;

  if (hasDuplicateMutationItem(formData.items, item)) {
    itemWarningMessage.value = 'Sediaan tersebut sudah ditambahkan.';
    if (warningTimeout) clearTimeout(warningTimeout);
    warningTimeout = setTimeout(() => {
      itemWarningMessage.value = '';
    }, 4000);
    return;
  }

  formData.items.push(buildMutationSelectedItem(item, `row-${++rowKeySequence}`));

  searchQuery.value = '';
  isSearchFocused.value = false;
  itemWarningMessage.value = '';
  clearFieldError('items');
};

const removeItem = (index) => {
  if (props.isSubmitting) return;
  const [removed] = formData.items.splice(index, 1);
  if (removed?.id != null) {
    clearRowErrorsByKey(String(removed.id));
  }
};

const handleClose = () => {
  if (props.isSubmitting) return;
  emit('close');
};

const handleSubmit = () => {
  if (props.isSubmitting) return;

  const { fieldErrors: validatedFields, rowErrors: validatedRows, isValid } =
    validateMutationForm(formData);
  clientFieldErrors.value = validatedFields;
  clientRowErrors.value = validatedRows;
  if (!isValid) return;

  lastSubmittedRowKeys.value = formData.items.map((it) => it.id);
  emit('submit', buildMutationPayload(formData));
};

watch(
  () => formData.date,
  () => clearFieldError('date')
);
watch(
  () => formData.notes,
  () => clearFieldError('notes')
);
watch(
  () => formData.targetWarehouseId,
  () => clearFieldError('targetWarehouseId')
);

watch(
  () => props.isOpen,
  (open) => {
    ++latestStockRequest;
    if (open) {
      clientFieldErrors.value = {};
      serverFieldErrors.value = {};
      clientRowErrors.value = {};
      serverRowErrors.value = {};
      lastSubmittedRowKeys.value = [];
      formData.date = getNowLocalDateTime();
      formData.sourceWarehouseId = '';
      formData.targetWarehouseId = '';
      formData.notes = '';
      formData.items = [];
      warehouseStocks.value = [];
      loadingStocks.value = false;
      stockLoadError.value = '';
      searchQuery.value = '';
      isSearchFocused.value = false;
      itemWarningMessage.value = '';
      showWarehouseChangeConfirm.value = false;
      pendingWarehouseId.value = '';
    }
  }
);

watch(
  () => props.apiErrors,
  (newErrors) => {
    if (!newErrors || Object.keys(newErrors).length === 0) {
      serverFieldErrors.value = {};
      serverRowErrors.value = {};
      return;
    }

    const rowContext =
      lastSubmittedRowKeys.value.length > 0 ? lastSubmittedRowKeys.value : formData.items;
    const { fieldErrors: mappedFields, rowErrors: mappedRows } = mapMutationApiErrors(
      newErrors,
      rowContext
    );
    serverFieldErrors.value = mappedFields;
    serverRowErrors.value = mappedRows;
  },
  { deep: true }
);

onUnmounted(() => {
  if (warningTimeout) {
    clearTimeout(warningTimeout);
    warningTimeout = null;
  }
});
</script>

<template>
  <BaseModal
    :open="isOpen"
    title="Tambah Mutasi Barang"
    description="Formulir pemindahan stok sediaan obat antarunit farmasi."
    size="lg"
    :persistent="isSubmitting"
    @close="handleClose"
  >
    <div class="flex flex-col gap-5">
      <BaseAlert tone="info">
        <strong class="font-semibold">Perhatian:</strong>
        Pastikan data sediaan tersedia di gudang atau unit asal. Jangan menutup atau memuat ulang halaman sebelum proses penyimpanan selesai.
      </BaseAlert>

      <BaseAlert v-if="submitError || fieldErrors.general" tone="danger">
        {{ fieldErrors.general || submitError }}
      </BaseAlert>

      <form :id="formId" autocomplete="off" class="flex flex-col gap-5" novalidate @submit.prevent="handleSubmit">
        <MutationFormMetadataCard
          v-model:date="formData.date"
          v-model:notes="formData.notes"
          v-model:target-warehouse-id="formData.targetWarehouseId"
          :source-warehouse-id="formData.sourceWarehouseId"
          :warehouses="normalizedWarehouses"
          :field-errors="fieldErrors"
          :is-submitting="isSubmitting"
          @source-warehouse-change="handleSourceWarehouseChange"
        />

        <MutationFormItemsCard
          v-model:search-query="searchQuery"
          v-model:is-search-focused="isSearchFocused"
          :has-source-warehouse="Boolean(formData.sourceWarehouseId)"
          :loading-stocks="loadingStocks"
          :stock-load-error="stockLoadError"
          :item-warning-message="itemWarningMessage"
          :search-results="searchResults"
          :items="formData.items"
          :items-error="fieldErrors.items"
          :total-value="totalSediaanValue"
          :is-submitting="isSubmitting"
          :get-row-quantity-error="getRowQuantityError"
          @retry-stocks="loadWarehouseStocks(formData.sourceWarehouseId)"
          @select-stock="selectStockItem"
          @qty-change="handleRowQtyChange"
          @remove-item="removeItem"
        />
      </form>
    </div>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleClose">
        Batal
      </BaseButton>
      <BaseButton
        type="submit"
        :form="formId"
        :loading="isSubmitting"
        :disabled="isSubmitting || hasItemErrors"
      >
        {{ isSubmitting ? 'Menyimpan...' : 'Simpan' }}
      </BaseButton>
    </template>
  </BaseModal>

  <BaseConfirmDialog
    :open="showWarehouseChangeConfirm"
    title="Ganti Gudang Asal?"
    message="Mengganti Gudang Asal akan mengosongkan seluruh daftar sediaan yang telah ditambahkan."
    confirm-text="Ya, Ganti & Kosongkan"
    tone="danger"
    @close="cancelWarehouseChange"
    @confirm="confirmWarehouseChange"
  />
</template>
