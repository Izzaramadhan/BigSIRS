<script setup>
import { computed, reactive, ref, useId, watch } from 'vue';
import { Layers, ListChecks, Search, Trash2 } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import mutationsService from '@/services/logistics/mutations.service';
import { normalizeApiError } from '@/utils/http-error';
import {
  buildMutationPayload,
  calculateMutationItemSubtotal,
  calculateMutationTotalValue,
  formatRupiah,
  getMutationItemQuantityError,
  getNowLocalDateTime,
  mapMutationApiErrors,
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

// Search State
const searchQuery = ref('');
const isSearchFocused = ref(false);
const itemWarningMessage = ref('');
let warningTimeout = null;

// Confirmation Dialog for Source Warehouse Change
const showWarehouseChangeConfirm = ref(false);
const pendingWarehouseId = ref('');

const sediaanColumns = [
  { key: 'name', label: 'Nama', class: 'min-w-48' },
  { key: 'unit', label: 'Satuan', class: 'w-28 whitespace-nowrap' },
  { key: 'quantity', label: 'Jumlah', class: 'w-44' },
  { key: 'price', label: 'Harga', class: 'w-36 whitespace-nowrap' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' }
];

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

const availableStocks = computed(() => {
  if (warehouseStocks.value.length > 0) {
    return warehouseStocks.value
      .filter((s) => Number(s.availableStock) > 0)
      .map((s) => ({
        id: s.id,
        medicineId: Number(s.medicineId || s.id),
        medicineCode: s.medicineCode || s.code || '',
        medicineName: s.medicineName || s.name || '',
        unit: s.unit || 'Unit',
        availableStock: Number(s.availableStock),
        unitPrice: Number(s.unitPrice ?? s.price ?? 0),
        batchNumber: s.batchNumber || s.batch_number || null,
        expiredDate: s.expiredDate || s.expired_date || null
      }));
  }

  if (props.medicines && props.medicines.length > 0) {
    return props.medicines
      .filter((m) => Number(m.availableStock ?? 1) > 0)
      .map((m) => ({
        id: m.id,
        medicineId: Number(m.id),
        medicineCode: m.code || '',
        medicineName: m.name || '',
        unit: m.unit?.name || m.unit || 'Unit',
        availableStock: Number(m.availableStock ?? 100),
        unitPrice: Number(m.selling_price_per_unit ?? m.unitPrice ?? m.price ?? 0),
        batchNumber: null,
        expiredDate: null
      }));
  }

  return [];
});

const searchResults = computed(() => {
  const query = searchQuery.value.trim().toLowerCase();
  if (!query) return availableStocks.value;

  return availableStocks.value.filter((s) => {
    const nameMatch = (s.medicineName || '').toLowerCase().includes(query);
    const codeMatch = (s.medicineCode || '').toLowerCase().includes(query);
    const batchMatch = (s.batchNumber || '').toLowerCase().includes(query);
    return nameMatch || codeMatch || batchMatch;
  });
});

const totalSediaanValue = computed(() => calculateMutationTotalValue(formData.items));

const hasItemErrors = computed(() => {
  if (formData.items.length === 0) return true;
  return formData.items.some((it) => Boolean(getMutationItemQuantityError(it)));
});

function qtyInputId(rowKey) {
  return `mutation-qty-${rowKey}`;
}

function qtyErrorId(rowKey) {
  return `mutation-qty-err-${rowKey}`;
}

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

function handleRowQtyChange(row) {
  const key = String(row.id);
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

  const itemStockId =
    item.warehouseStockId ?? item.warehouse_stock_id ?? item.stock_id ?? item.id ?? null;
  const rawBatch = item.batchNumber ?? item.batch_number ?? null;
  const itemBatch =
    rawBatch !== null && String(rawBatch).trim() !== '' ? String(rawBatch).trim() : null;
  const itemExpiredDate = item.expiredDate ?? item.expired_date ?? null;

  const alreadyExists = formData.items.some((it) => {
    if (itemStockId !== null && it.warehouseStockId !== null && it.warehouseStockId !== undefined) {
      return Number(it.warehouseStockId) === Number(itemStockId);
    }
    return (
      Number(it.medicineId) === Number(item.medicineId) &&
      (it.batchNumber || '') === (itemBatch || '')
    );
  });

  if (alreadyExists) {
    itemWarningMessage.value = 'Sediaan tersebut sudah ditambahkan.';
    if (warningTimeout) clearTimeout(warningTimeout);
    warningTimeout = setTimeout(() => {
      itemWarningMessage.value = '';
    }, 4000);
    return;
  }

  formData.items.push({
    id: `row-${++rowKeySequence}`,
    warehouseStockId: itemStockId,
    medicineId: item.medicineId,
    medicineCode: item.medicineCode,
    medicineName: item.medicineName,
    batchNumber: itemBatch,
    expiredDate: itemExpiredDate,
    unit: item.unit,
    availableStock: item.availableStock,
    quantity: 1,
    unitPrice: item.unitPrice
  });

  searchQuery.value = '';
  isSearchFocused.value = false;
  itemWarningMessage.value = '';
  clearFieldError('items');
};

const removeItem = (index) => {
  if (props.isSubmitting) return;
  const [removed] = formData.items.splice(index, 1);
  if (removed?.id != null) {
    const key = String(removed.id);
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
        <!-- 1. Data Mutasi -->
        <section class="rounded-xl border border-line bg-surface">
          <header class="flex items-center gap-2 border-b border-line bg-canvas px-4 py-3">
            <Layers class="size-4 text-primary-strong" aria-hidden="true" />
            <h3 class="text-sm font-semibold text-fg">Data Mutasi</h3>
          </header>

          <div class="grid grid-cols-1 gap-4 p-4 md:grid-cols-2">
            <div class="flex flex-col gap-4">
              <BaseField
                id="form-mutation-date"
                v-slot="field"
                label="Tanggal Mutasi"
                required
                :error="fieldErrors.date"
              >
                <BaseInput
                  v-bind="field"
                  v-model="formData.date"
                  type="datetime-local"
                  :disabled="isSubmitting"
                />
              </BaseField>

              <BaseField
                id="form-notes"
                v-slot="field"
                label="Catatan"
                :error="fieldErrors.notes"
              >
                <BaseTextarea
                  v-bind="field"
                  v-model="formData.notes"
                  :rows="3"
                  placeholder="Masukkan catatan keperluan mutasi"
                  :disabled="isSubmitting"
                />
              </BaseField>
            </div>

            <div class="flex flex-col gap-4">
              <BaseField
                id="form-source-wh"
                v-slot="field"
                label="Gudang Asal"
                required
                :error="fieldErrors.sourceWarehouseId"
              >
                <select
                  :id="field.id"
                  :value="formData.sourceWarehouseId"
                  :disabled="isSubmitting"
                  :aria-invalid="field.invalid || undefined"
                  :aria-describedby="field['aria-describedby']"
                  :aria-labelledby="field['aria-labelledby']"
                  :class="fieldControlClass({ invalid: field.invalid })"
                  @change="handleSourceWarehouseChange"
                >
                  <option value="" disabled>Pilih Gudang Asal</option>
                  <option v-for="wh in normalizedWarehouses" :key="wh.id" :value="wh.id">
                    {{ wh.name }}
                  </option>
                </select>
              </BaseField>

              <BaseField
                id="form-target-wh"
                v-slot="field"
                label="Gudang Tujuan"
                required
                :error="fieldErrors.targetWarehouseId"
              >
                <select
                  :id="field.id"
                  v-model="formData.targetWarehouseId"
                  :disabled="isSubmitting"
                  :aria-invalid="field.invalid || undefined"
                  :aria-describedby="field['aria-describedby']"
                  :aria-labelledby="field['aria-labelledby']"
                  :class="fieldControlClass({ invalid: field.invalid })"
                >
                  <option value="" disabled>Pilih Gudang Tujuan</option>
                  <option
                    v-for="wh in normalizedWarehouses"
                    :key="wh.id"
                    :value="wh.id"
                    :disabled="wh.id === Number(formData.sourceWarehouseId)"
                  >
                    {{ wh.name }} {{ wh.id === Number(formData.sourceWarehouseId) ? '(Gudang Asal)' : '' }}
                  </option>
                </select>
              </BaseField>
            </div>
          </div>
        </section>

        <!-- 2. List Sediaan -->
        <section class="rounded-xl border border-line bg-surface">
          <header class="flex items-center justify-between gap-2 border-b border-line bg-canvas px-4 py-3">
            <div class="flex items-center gap-2">
              <ListChecks class="size-4 text-primary-strong" aria-hidden="true" />
              <h3 class="text-sm font-semibold text-fg">List Sediaan</h3>
            </div>
            <BaseBadge tone="neutral" size="sm">{{ formData.items.length }} sediaan</BaseBadge>
          </header>

          <div class="flex flex-col gap-4 p-4">
            <div class="relative">
              <BaseField
                id="search-sediaan"
                v-slot="field"
                label="Cari Sediaan"
                :hint="
                  formData.sourceWarehouseId
                    ? 'Ketik nama obat, kode sediaan, atau nomor batch pada gudang asal.'
                    : 'Pilih Gudang Asal terlebih dahulu untuk mencari sediaan.'
                "
              >
                <div class="relative">
                  <Search
                    class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-fg-muted"
                    aria-hidden="true"
                  />
                  <input
                    :id="field.id"
                    v-model="searchQuery"
                    type="text"
                    autocomplete="off"
                    placeholder="Masukkan Data Sediaan"
                    :disabled="!formData.sourceWarehouseId || loadingStocks || isSubmitting"
                    :aria-describedby="field['aria-describedby']"
                    :aria-labelledby="field['aria-labelledby']"
                    :class="fieldControlClass({ withIcon: true })"
                    @focus="isSearchFocused = true"
                  />
                </div>
              </BaseField>

              <BaseAlert v-if="stockLoadError" tone="danger" class="mt-2">
                {{ stockLoadError }}
                <template #action>
                  <BaseButton
                    variant="secondary"
                    size="sm"
                    :disabled="loadingStocks"
                    @click="loadWarehouseStocks(formData.sourceWarehouseId)"
                  >
                    Coba Lagi
                  </BaseButton>
                </template>
              </BaseAlert>

              <BaseAlert v-if="itemWarningMessage" tone="warning" class="mt-2">
                {{ itemWarningMessage }}
              </BaseAlert>

              <!-- Dropdown Search Results -->
              <div
                v-if="formData.sourceWarehouseId && (isSearchFocused || searchQuery) && searchQuery.trim()"
                class="mt-2 max-h-60 overflow-y-auto rounded-lg border border-line bg-surface shadow-lg"
              >
                <div v-if="loadingStocks" class="px-4 py-3 text-sm text-fg-muted">
                  Memuat data stok sediaan...
                </div>
                <div v-else-if="searchResults.length === 0" class="px-4 py-3 text-sm text-fg-muted">
                  Sediaan "{{ searchQuery }}" tidak ditemukan atau stok kosong di gudang ini.
                </div>
                <button
                  v-for="stk in searchResults"
                  v-else
                  :key="stk.warehouseStockId || stk.id || `${stk.medicineId}-${stk.batchNumber || ''}`"
                  type="button"
                  class="dropdown-result-item flex w-full cursor-pointer items-center justify-between gap-3 border-0 border-b border-line bg-transparent px-4 py-2.5 text-left transition-colors last:border-b-0 hover:bg-canvas"
                  @click="selectStockItem(stk)"
                >
                  <div class="min-w-0">
                    <div class="truncate text-sm font-semibold text-fg">{{ stk.medicineName }}</div>
                    <div class="text-xs text-fg-muted">
                      {{ stk.medicineCode || '-' }} • Satuan: {{ stk.unit }}<template v-if="stk.batchNumber"> • Batch: {{ stk.batchNumber }}</template>
                    </div>
                  </div>
                  <div class="flex shrink-0 items-center gap-2">
                    <span class="text-xs font-semibold text-fg tabular-nums">
                      {{ formatRupiah(stk.unitPrice) }}
                    </span>
                    <BaseBadge tone="primary" size="sm">
                      Stok: {{ stk.availableStock }} {{ stk.unit }}
                    </BaseBadge>
                  </div>
                </button>
              </div>
            </div>

            <p v-if="fieldErrors.items" role="alert" class="text-xs text-danger-strong">
              {{ fieldErrors.items }}
            </p>

            <BaseDataTable
              :columns="sediaanColumns"
              :rows="formData.items"
              row-key="id"
              caption="Daftar sediaan obat yang akan dimutasi"
            >
              <template #cell-name="{ row }">
                <div class="font-medium text-fg">{{ row.medicineName }}</div>
                <div class="text-xs text-fg-muted">
                  {{ row.medicineCode ? row.medicineCode + ' • ' : '' }}Stok: {{ row.availableStock }} {{ row.unit }}<template v-if="row.batchNumber"> • Batch: {{ row.batchNumber }}</template>
                </div>
              </template>

              <template #cell-unit="{ row }">
                <BaseBadge tone="neutral" size="sm">{{ row.unit }}</BaseBadge>
              </template>

              <template #cell-quantity="{ row }">
                <div class="flex flex-col gap-1">
                  <BaseInput
                    :id="qtyInputId(row.id)"
                    v-model.number="row.quantity"
                    type="number"
                    min="1"
                    :max="row.availableStock"
                    class="qty-input text-center tabular-nums"
                    :aria-label="`Jumlah ${row.medicineName}${row.batchNumber ? ` Batch ${row.batchNumber}` : ''}`"
                    :aria-describedby="getRowQuantityError(row) ? qtyErrorId(row.id) : undefined"
                    :invalid="Boolean(getRowQuantityError(row))"
                    :disabled="isSubmitting"
                    @update:model-value="handleRowQtyChange(row)"
                  />
                  <p
                    v-if="getRowQuantityError(row)"
                    :id="qtyErrorId(row.id)"
                    class="text-xs text-danger-strong"
                  >
                    {{ getRowQuantityError(row) }}
                  </p>
                </div>
              </template>

              <template #cell-price="{ row }">
                <span class="font-semibold text-fg tabular-nums">
                  {{ formatRupiah(calculateMutationItemSubtotal(row)) }}
                </span>
              </template>

              <template #cell-actions="{ row, index }">
                <BaseButton
                  variant="ghost-danger"
                  size="icon"
                  :disabled="isSubmitting"
                  :aria-label="`Hapus ${row.medicineName}${row.batchNumber ? ` Batch ${row.batchNumber}` : ''}`"
                  title="Hapus Sediaan"
                  @click="removeItem(index)"
                >
                  <template #icon><Trash2 class="size-4" aria-hidden="true" /></template>
                </BaseButton>
              </template>

              <template #empty>
                <div class="py-6 text-center">
                  <p class="text-sm font-medium text-fg">Belum ada sediaan yang ditambahkan.</p>
                  <p class="mt-1 text-xs text-fg-muted">
                    Pilih Gudang Asal, lalu cari dan tambahkan sediaan.
                  </p>
                </div>
              </template>
            </BaseDataTable>

            <div
              v-if="formData.items.length > 0"
              class="flex items-center justify-between rounded-xl border border-line bg-canvas px-4 py-3 text-sm"
            >
              <span class="font-semibold text-fg">TOTAL NILAI SEDIAAN</span>
              <span class="text-base font-bold text-primary-strong tabular-nums">
                {{ formatRupiah(totalSediaanValue) }}
              </span>
            </div>
          </div>
        </section>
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
