<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  ArrowLeft,
  ChevronDown,
  ChevronUp,
  LayoutGrid,
  List,
  Plus,
  Printer,
  Save,
  X
} from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseRowActions from '@/components/ui/BaseRowActions.vue';
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { useToast } from '@/composables/core/useToast';
import { usePosSales } from '@/composables/logistics/usePosSales';
import PosSaleStatusBadge from './components/PosSaleStatusBadge.vue';
import PosSaleStockSelect from './components/PosSaleStockSelect.vue';
import {
  buildPosDetailItemPayload,
  calculatePosDetailPreviewSubtotal,
  formatPosSaleDate,
  getPosSaleCustomerName,
  getStockUnitPrice,
  mapPosDetailItemApiErrors,
  normalizeWarehouseOptions,
  validatePosDetailAddItem
} from './components/posSale.helpers';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const {
  warehouses,
  optionsLoading,
  optionsError,
  submitting,
  fetchFormOptions,
  fetchAvailableStocks,
  getPosSale,
  addItem,
  updateItem,
  deleteItem,
  formatRupiah
} = usePosSales();

const sale = ref(null);
const loading = ref(true);
const refreshing = ref(false);
const loadError = ref('');
const refreshError = ref('');
const addItemError = ref('');
const isFormCollapsed = ref(false);

const formDetail = reactive({
  warehouseId: '',
  warehouseName: '',
  stockId: '',
  medicineId: '',
  quantity: 1,
  notes: ''
});

const selectedMedicine = ref(null);
const formErrors = ref({});

const recordsPerPage = ref(10);
const tableSearch = ref('');
const currentPage = ref(1);

const isEditItemModalOpen = ref(false);
const itemToEdit = ref(null);
const editQuantity = ref(1);
const editErrors = ref('');

const isDeleteItemDialogOpen = ref(false);
const itemToDelete = ref(null);
const deleteItemError = ref('');

const detailColumns = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'medicine', label: 'Nama Sediaan', class: 'min-w-48' },
  { key: 'price', label: 'Harga Jual', align: 'right', class: 'whitespace-nowrap' },
  { key: 'quantity', label: 'Jumlah', align: 'center', class: 'w-24 whitespace-nowrap' },
  { key: 'subtotal', label: 'Sub Total', align: 'right', class: 'whitespace-nowrap' },
  { key: 'warehouse', label: 'Gudang', class: 'min-w-36' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28 print:hidden' }
];

const normalizedWarehouses = computed(() => normalizeWarehouseOptions(warehouses.value));

const assignDefaultWarehouse = () => {
  if (normalizedWarehouses.value.length === 0) {
    formDetail.warehouseId = '';
    formDetail.warehouseName = '';
    return;
  }
  const preferredId = sale.value?.warehouseId ?? sale.value?.warehouse_id ?? formDetail.warehouseId;
  const match =
    normalizedWarehouses.value.find((w) => String(w.id) === String(preferredId)) ||
    normalizedWarehouses.value[0];
  formDetail.warehouseId = match.id;
  formDetail.warehouseName = match.name;
};

const loadSaleDetail = async () => {
  loading.value = true;
  loadError.value = '';
  const res = await getPosSale(route.params.id);
  if (res.success && res.data) {
    sale.value = res.data;
    refreshError.value = '';
  } else {
    loadError.value = res.message || 'Dokumen penjualan bebas tidak ditemukan.';
    toast.error(loadError.value, 'Gagal Memuat Data');
  }
  loading.value = false;
};

const refreshSaleAfterMutation = async (fallbackMessage) => {
  if (!sale.value?.id) return;
  refreshing.value = true;
  try {
    const detailRes = await getPosSale(route.params.id || sale.value.id);
    if (detailRes.success && detailRes.data) {
      sale.value = detailRes.data;
      refreshError.value = '';
    } else {
      refreshError.value =
        detailRes.message ||
        fallbackMessage ||
        'Perubahan item sudah tersimpan, tetapi data detail gagal dimuat ulang.';
    }
    if (formDetail.warehouseId) {
      await fetchAvailableStocks(formDetail.warehouseId, '', sale.value?.date || sale.value?.transaction_date || '');
    }
  } finally {
    refreshing.value = false;
  }
};

const handleRetryWarehouses = async () => {
  if (optionsLoading.value) return;
  const res = await fetchFormOptions();
  if (res?.success) {
    assignDefaultWarehouse();
  }
};

watch(normalizedWarehouses, () => {
  if (!formDetail.warehouseId && normalizedWarehouses.value.length > 0) {
    assignDefaultWarehouse();
  }
});

onMounted(async () => {
  await Promise.allSettled([fetchFormOptions(), loadSaleDetail()]);
  assignDefaultWarehouse();
  if (formDetail.warehouseId) {
    await fetchAvailableStocks(formDetail.warehouseId, '', sale.value?.date || sale.value?.transaction_date || '');
  }
});

watch(
  () => formDetail.warehouseId,
  async (newId) => {
    const match = normalizedWarehouses.value.find((w) => String(w.id) === String(newId));
    if (match) {
      formDetail.warehouseName = match.name;
    }
    selectedMedicine.value = null;
    formDetail.stockId = '';
    formDetail.medicineId = '';
    formDetail.quantity = 1;
    if (newId) {
      await fetchAvailableStocks(newId, '', sale.value?.date || sale.value?.transaction_date || '');
    }
  }
);

watch([tableSearch, recordsPerPage], () => {
  currentPage.value = 1;
});

const handleStockSelected = (stockItem) => {
  selectedMedicine.value = stockItem;
  formDetail.stockId = stockItem.stock_id || stockItem.id;
  formDetail.medicineId = stockItem.item_id || stockItem.medicine_id || stockItem.medicineId;
  formDetail.quantity = 1;
  formErrors.value = {};
};

const handleStockCleared = () => {
  selectedMedicine.value = null;
  formDetail.stockId = '';
  formDetail.medicineId = '';
  formDetail.quantity = 1;
};

const maxAvailableStock = computed(() => {
  if (!selectedMedicine.value) return 0;
  return Number(selectedMedicine.value.available_stock ?? selectedMedicine.value.availableStock ?? 0);
});

const isQuantityExceeded = computed(() => {
  if (!selectedMedicine.value) return false;
  return Number(formDetail.quantity) > maxAvailableStock.value;
});

const previewSubtotal = computed(() =>
  calculatePosDetailPreviewSubtotal(selectedMedicine.value, formDetail.quantity)
);

const isFormValid = computed(() => {
  return (
    formDetail.warehouseId &&
    formDetail.medicineId &&
    formDetail.quantity > 0 &&
    !isQuantityExceeded.value
  );
});

const quantityErrorText = computed(() => {
  if (formErrors.value.quantity) return formErrors.value.quantity;
  if (selectedMedicine.value && isQuantityExceeded.value) {
    const unitLabel = selectedMedicine.value.unit_name || selectedMedicine.value.unit || '';
    return `Jumlah melebihi stok (Maks. ${maxAvailableStock.value}${unitLabel ? ` ${unitLabel}` : ''}).`;
  }
  return '';
});

const resetDetailForm = () => {
  selectedMedicine.value = null;
  formDetail.stockId = '';
  formDetail.medicineId = '';
  formDetail.quantity = 1;
  formDetail.notes = '';
  formErrors.value = {};
  addItemError.value = '';
};

const extractFirstFieldError = (val) => {
  if (Array.isArray(val)) return val[0] || '';
  return typeof val === 'string' ? val : '';
};

const handleAddItem = async () => {
  if (submitting.value || refreshing.value || !sale.value) return;
  formErrors.value = {};
  addItemError.value = '';

  const validationErrors = validatePosDetailAddItem({
    warehouseId: formDetail.warehouseId,
    medicineId: formDetail.medicineId,
    quantity: formDetail.quantity,
    maxAvailableStock: selectedMedicine.value ? maxAvailableStock.value : null
  });
  if (Object.keys(validationErrors).length > 0) {
    formErrors.value = validationErrors;
    return;
  }

  const payload = buildPosDetailItemPayload({
    warehouseId: formDetail.warehouseId,
    stockId: formDetail.stockId,
    medicineId: formDetail.medicineId,
    quantity: formDetail.quantity,
    selectedMedicine: selectedMedicine.value,
    notes: formDetail.notes
  });

  const res = await addItem(sale.value.id, payload);
  if (res.inFlight) return;
  if (res.success) {
    toast.success(
      'Detail sediaan berhasil ditambahkan ke transaksi penjualan bebas.',
      'Sediaan Ditambahkan'
    );
    resetDetailForm();
    await refreshSaleAfterMutation(
      'Sediaan berhasil ditambahkan, tetapi detail dan total transaksi gagal dimuat ulang.'
    );
  } else {
    const mapped = mapPosDetailItemApiErrors(res.fieldErrors);
    if (Object.keys(mapped).length > 0) {
      formErrors.value = { ...formErrors.value, ...mapped };
    }
    addItemError.value = res.message || 'Terjadi kesalahan saat menambahkan detail sediaan.';
    toast.error(addItemError.value, 'Gagal Menyimpan');
  }
};

const openEditItemModal = (item) => {
  itemToEdit.value = item;
  editQuantity.value = Number(item.quantity) || 1;
  editErrors.value = '';
  isEditItemModalOpen.value = true;
};

const closeEditItemModal = () => {
  if (submitting.value || refreshing.value) return;
  isEditItemModalOpen.value = false;
  editErrors.value = '';
};

const handleSaveEditItem = async () => {
  if (submitting.value || refreshing.value || !sale.value || !itemToEdit.value) return;
  editErrors.value = '';
  if (!editQuantity.value || Number(editQuantity.value) <= 0) {
    editErrors.value = 'Jumlah sediaan harus lebih besar dari 0.';
    return;
  }

  const res = await updateItem(sale.value.id, itemToEdit.value.id, {
    quantity: Number(editQuantity.value)
  });
  if (res.inFlight) return;

  if (res.success) {
    isEditItemModalOpen.value = false;
    itemToEdit.value = null;
    toast.success('Jumlah sediaan berhasil diperbarui.', 'Perubahan Disimpan');
    await refreshSaleAfterMutation(
      'Jumlah sediaan berhasil diperbarui, tetapi detail dan total transaksi gagal dimuat ulang.'
    );
  } else {
    editErrors.value =
      extractFirstFieldError(res.fieldErrors?.quantity ?? res.fieldErrors?.qty) ||
      res.message ||
      'Gagal memperbarui jumlah sediaan.';
  }
};

const openDeleteItemDialog = (item) => {
  itemToDelete.value = item;
  deleteItemError.value = '';
  isDeleteItemDialogOpen.value = true;
};

const closeDeleteItemDialog = () => {
  if (submitting.value || refreshing.value) return;
  isDeleteItemDialogOpen.value = false;
  deleteItemError.value = '';
};

const handleConfirmDeleteItem = async () => {
  if (submitting.value || refreshing.value || !sale.value || !itemToDelete.value) return;
  deleteItemError.value = '';

  const res = await deleteItem(sale.value.id, itemToDelete.value.id);
  if (res.inFlight) return;

  if (res.success) {
    isDeleteItemDialogOpen.value = false;
    itemToDelete.value = null;
    toast.success(
      'Sediaan berhasil dihapus dan stok telah dikembalikan ke gudang.',
      'Item Dihapus'
    );
    await refreshSaleAfterMutation(
      'Sediaan berhasil dihapus, tetapi detail dan total transaksi gagal dimuat ulang.'
    );
  } else {
    deleteItemError.value = res.message || 'Terjadi kesalahan saat menghapus sediaan.';
    toast.error(deleteItemError.value, 'Gagal Menghapus');
  }
};

const filteredDetailItems = computed(() => {
  if (!sale.value?.items) return [];
  const q = tableSearch.value.trim().toLowerCase();
  if (!q) return sale.value.items;
  return sale.value.items.filter((it) => {
    const name = (it.medicineName || it.medicine_name || it.name || '').toLowerCase();
    const wh = (it.warehouseName || it.warehouse_name || '').toLowerCase();
    return name.includes(q) || wh.includes(q);
  });
});

const paginatedDetailItems = computed(() => {
  const start = (currentPage.value - 1) * recordsPerPage.value;
  return filteredDetailItems.value.slice(start, start + recordsPerPage.value);
});

const totalDetailPages = computed(() => {
  return Math.ceil(filteredDetailItems.value.length / recordsPerPage.value) || 1;
});

const calculatedTotal = computed(() => {
  if (sale.value?.totalAmount != null) {
    return Number(sale.value.totalAmount) || 0;
  }
  if (!sale.value?.items || sale.value.items.length === 0) return 0;
  return sale.value.items.reduce((sum, item) => sum + (Number(item.subtotal) || 0), 0);
});

const detailOffset = computed(() => (currentPage.value - 1) * recordsPerPage.value);

const goBack = () => {
  router.push('/logistics/pos');
};

const handlePrintNota = () => {
  toast.success('Mempersiapkan cetak nota penjualan bebas...', 'Cetak Nota');
  window.print();
};
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6 print:gap-4">
    <div class="print:hidden">
      <BasePageHeader
        title="Data Detail Penjualan Bebas"
        description="Informasi header dan pengelolaan daftar sediaan penjualan bebas."
        :breadcrumbs="['Logistik', 'Penjualan Bebas', 'Detail Penjualan']"
      >
        <template #actions>
          <BaseButton variant="secondary" @click="goBack">
            <template #icon><ArrowLeft class="size-4" aria-hidden="true" /></template>
            Kembali ke Daftar
          </BaseButton>
        </template>
      </BasePageHeader>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading" class="flex flex-col gap-4 print:hidden">
      <div class="h-32 animate-pulse rounded-xl border border-line bg-surface" />
      <div class="h-56 animate-pulse rounded-xl border border-line bg-surface" />
    </div>

    <BaseListState
      v-else-if="loadError"
      :error="loadError"
      @retry="loadSaleDetail"
    />

    <div v-else-if="sale" class="flex flex-col gap-5">
      <div v-if="refreshError" class="print:hidden">
        <BaseAlert tone="warning" role="alert">
          <div>
            <strong class="block">Perubahan Sudah Tersimpan, Tetapi Detail Gagal Dimuat Ulang.</strong>
            <span class="text-xs">{{ refreshError }} Jangan ulangi transaksi yang sama.</span>
          </div>
          <template #action>
            <BaseButton
              variant="secondary"
              size="sm"
              :disabled="refreshing"
              @click="refreshSaleAfterMutation()"
            >
              Muat Ulang Detail
            </BaseButton>
          </template>
        </BaseAlert>
      </div>

      <!-- 1. Card INFO -->
      <section class="overflow-hidden rounded-xl border border-line bg-surface print:rounded-none print:border-0">
        <header class="flex items-center gap-2.5 border-b border-line bg-canvas px-4 py-3 print:border-b-2 print:border-fg print:bg-transparent print:px-0">
          <LayoutGrid class="size-4 text-primary-strong print:hidden" aria-hidden="true" />
          <h2 class="text-sm font-semibold text-fg">INFO</h2>
        </header>
        <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-3 print:px-0">
          <div class="flex flex-col gap-0.5">
            <span class="text-xs font-medium text-fg-muted">Tanggal</span>
            <span class="text-sm font-semibold text-fg tabular-nums">{{ formatPosSaleDate(sale) }}</span>
          </div>
          <div class="flex flex-col gap-0.5">
            <span class="text-xs font-medium text-fg-muted">Pembeli</span>
            <span class="text-sm font-semibold text-fg">{{ getPosSaleCustomerName(sale) }}</span>
          </div>
          <div v-if="sale.status" class="flex flex-col gap-1">
            <span class="text-xs font-medium text-fg-muted">Status</span>
            <div>
              <PosSaleStatusBadge :value="sale.status" type="status" />
            </div>
          </div>
        </div>
      </section>

      <!-- 2. Card FORM DETAIL -->
      <section class="rounded-xl border border-line bg-surface print:hidden">
        <header class="flex items-center justify-between gap-2 border-b border-line bg-canvas px-4 py-3">
          <div class="flex items-center gap-2.5">
            <Plus class="size-4 text-primary-strong" aria-hidden="true" />
            <h2 class="text-sm font-semibold text-fg">FORM DETAIL</h2>
          </div>
          <BaseButton
            variant="ghost"
            size="icon"
            :aria-expanded="!isFormCollapsed"
            :title="isFormCollapsed ? 'Buka Form Detail' : 'Tutup Form Detail'"
            :aria-label="isFormCollapsed ? 'Buka Form Detail' : 'Tutup Form Detail'"
            @click="isFormCollapsed = !isFormCollapsed"
          >
            <template #icon>
              <ChevronDown v-if="isFormCollapsed" class="size-4" aria-hidden="true" />
              <ChevronUp v-else class="size-4" aria-hidden="true" />
            </template>
          </BaseButton>
        </header>

        <div v-show="!isFormCollapsed" class="p-4">
          <form class="flex flex-col gap-4" novalidate @submit.prevent="handleAddItem">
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
                  v-model="formDetail.stockId"
                  :warehouse-id="formDetail.warehouseId"
                  :warehouse-name="formDetail.warehouseName"
                  :sale-date="sale?.date || sale?.transaction_date"
                  :error="formErrors.medicineId"
                  @select="handleStockSelected"
                  @clear="handleStockCleared"
                />
              </BaseField>

              <div class="flex flex-col gap-2">
                <BaseField
                  id="detail-input-warehouse"
                  v-slot="field"
                  label="Gudang"
                  required
                  :disabled="optionsLoading || normalizedWarehouses.length === 0"
                  :error="formErrors.warehouseId"
                >
                  <select
                    v-bind="field"
                    v-model="formDetail.warehouseId"
                    required
                    :class="fieldControlClass({ invalid: Boolean(formErrors.warehouseId || optionsError) })"
                  >
                    <option v-if="optionsLoading" value="" disabled>
                      Memuat daftar gudang...
                    </option>
                    <option v-else-if="optionsError" value="" disabled>
                      Gagal memuat daftar gudang
                    </option>
                    <option v-else-if="normalizedWarehouses.length === 0" value="" disabled>
                      Data gudang kosong
                    </option>
                    <option
                      v-for="wh in normalizedWarehouses"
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
                      @click="handleRetryWarehouses"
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
                    v-model.number="formDetail.quantity"
                    type="number"
                    min="1"
                    :max="selectedMedicine ? maxAvailableStock : undefined"
                    placeholder="Jumlah"
                    required
                    :disabled="!selectedMedicine || submitting || refreshing"
                    @input="formErrors.quantity = ''"
                  />
                </BaseField>

                <span v-if="selectedMedicine && !quantityErrorText" class="text-xs text-fg-muted">
                  Stok tersedia: <strong>{{ maxAvailableStock }} {{ selectedMedicine.unit_name || selectedMedicine.unit }}</strong>
                </span>
              </div>
            </div>

            <div
              v-if="selectedMedicine"
              class="flex flex-wrap items-center gap-2 rounded-lg border border-line bg-canvas p-3"
            >
              <BaseBadge tone="neutral" size="sm">
                Satuan: {{ selectedMedicine.unit_name || selectedMedicine.unit }}
              </BaseBadge>
              <BaseBadge v-if="selectedMedicine.batch_number" tone="neutral" size="sm">
                No. Batch: {{ selectedMedicine.batch_number }}
              </BaseBadge>
              <BaseBadge
                v-if="selectedMedicine.expiry_date || selectedMedicine.expired_date"
                tone="neutral"
                size="sm"
              >
                Tgl. Kadaluarsa: {{ selectedMedicine.expiry_date || selectedMedicine.expired_date }}
              </BaseBadge>
              <BaseBadge tone="neutral" size="sm">
                Harga Jual: {{ formatRupiah(getStockUnitPrice(selectedMedicine)) }}
              </BaseBadge>
              <BaseBadge tone="neutral" size="sm">
                Stok Tersedia: {{ selectedMedicine.available_stock ?? selectedMedicine.availableStock }} {{ selectedMedicine.unit_name || selectedMedicine.unit }}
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
                @click="resetDetailForm"
              >
                <template #icon><X class="size-4" aria-hidden="true" /></template>
                Reset
              </BaseButton>
            </div>
          </form>
        </div>
      </section>

      <!-- 3. Card DETAIL LIST DATA -->
      <section class="overflow-hidden rounded-xl border border-line bg-surface print:rounded-none print:border-0">
        <header class="flex items-center gap-2.5 border-b border-line bg-canvas px-4 py-3 print:border-b-2 print:border-fg print:bg-transparent print:px-0">
          <List class="size-4 text-primary-strong print:hidden" aria-hidden="true" />
          <h2 class="text-sm font-semibold text-fg">DETAIL LIST DATA</h2>
        </header>

        <div class="flex flex-col gap-4 p-4 print:px-0">
          <!-- Toolbar -->
          <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <div class="flex items-center gap-2 text-sm text-fg-muted">
              <label for="detail-records-select" class="font-medium text-fg">Baris per halaman:</label>
              <select
                id="detail-records-select"
                v-model.number="recordsPerPage"
                aria-label="Jumlah baris detail per halaman"
                :class="[fieldControlClass(), 'w-auto py-2 pr-8 pl-3']"
              >
                <option :value="10">10</option>
                <option :value="25">25</option>
                <option :value="50">50</option>
              </select>
            </div>

            <div class="w-full sm:w-64">
              <BaseSearchInput
                v-model="tableSearch"
                label="Cari sediaan"
                placeholder="Cari sediaan..."
              />
            </div>
          </div>

          <BaseDataTable
            :columns="detailColumns"
            :rows="paginatedDetailItems"
            caption="Daftar detail sediaan penjualan bebas"
          >
            <template #cell-no="{ index }">
              <span class="font-medium text-fg-muted tabular-nums">{{ detailOffset + index + 1 }}</span>
            </template>

            <template #cell-medicine="{ row }">
              <div class="flex flex-col">
                <span class="font-semibold text-fg">
                  {{ row.medicineName || row.medicine_name || row.name }}
                </span>
                <span class="text-xs text-fg-muted">{{ row.unit || 'Unit' }}</span>
              </div>
            </template>

            <template #cell-price="{ row }">
              <span class="font-medium text-fg tabular-nums whitespace-nowrap">
                {{ row.formattedPrice || formatRupiah(row.unitPrice || row.price || row.unit_price) }}
              </span>
            </template>

            <template #cell-quantity="{ row }">
              <span class="font-bold text-fg tabular-nums">{{ Number(row.quantity) }}</span>
            </template>

            <template #cell-subtotal="{ row }">
              <span class="font-bold text-fg tabular-nums whitespace-nowrap">
                {{ row.formattedSubtotal || formatRupiah(row.subtotal) }}
              </span>
            </template>

            <template #cell-warehouse="{ row }">
              <span class="text-fg">{{ row.warehouseName || row.warehouse_name || 'Gudang Utama' }}</span>
            </template>

            <template #cell-actions="{ row }">
              <div class="print:hidden">
                <BaseRowActions
                  :item-label="row.medicineName || row.medicine_name || row.name || 'Sediaan'"
                  :show-view="false"
                  :show-edit="true"
                  :show-delete="true"
                  edit-title="Edit Jumlah"
                  delete-title="Hapus Sediaan"
                  @edit="openEditItemModal(row)"
                  @delete="openDeleteItemDialog(row)"
                />
              </div>
            </template>

            <template #empty>
              <BaseListState
                :filtered="Boolean(tableSearch && tableSearch.trim())"
                :framed="false"
                empty-title="Belum ada detail sediaan"
                empty-description="Belum ada detail sediaan yang ditambahkan pada transaksi ini."
                empty-search-title="Sediaan tidak ditemukan"
                empty-search-description="Tidak ada sediaan yang sesuai dengan kata kunci pencarian."
                @reset="tableSearch = ''"
              />
            </template>
          </BaseDataTable>

          <!-- Total Bar -->
          <div class="flex items-center justify-between rounded-xl border border-line bg-canvas px-4 py-3 print:rounded-none print:border-t-2 print:border-r-0 print:border-b-0 print:border-l-0 print:border-fg print:bg-transparent">
            <span class="text-sm font-bold text-fg">Total :</span>
            <span class="text-base font-bold text-primary-strong tabular-nums print:text-lg print:text-fg">
              {{ formatRupiah(calculatedTotal) }}
            </span>
          </div>

          <div class="print:hidden">
            <BasePagination
              :page="currentPage"
              :last-page="totalDetailPages"
              :total="filteredDetailItems.length"
              :from="filteredDetailItems.length > 0 ? (currentPage - 1) * recordsPerPage + 1 : 0"
              :to="Math.min(currentPage * recordsPerPage, filteredDetailItems.length)"
              @change="currentPage = $event"
            />
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4 print:hidden">
            <BaseButton variant="secondary" @click="goBack">
              <template #icon><X class="size-4" aria-hidden="true" /></template>
              Tutup
            </BaseButton>

            <BaseButton variant="primary" @click="handlePrintNota">
              <template #icon><Printer class="size-4" aria-hidden="true" /></template>
              Print Nota
            </BaseButton>
          </div>
        </div>
      </section>
    </div>

    <!-- Modal Edit Quantity Item -->
    <BaseModal
      :open="Boolean(isEditItemModalOpen && itemToEdit)"
      title="Edit Jumlah Sediaan"
      size="sm"
      :persistent="submitting || refreshing"
      @close="closeEditItemModal"
    >
      <div v-if="itemToEdit" class="flex flex-col gap-3">
        <div class="flex flex-col gap-0.5 text-sm">
          <span class="text-xs font-medium text-fg-muted">Nama Sediaan</span>
          <span class="font-semibold text-fg">{{ itemToEdit.medicineName || itemToEdit.name }}</span>
        </div>

        <div class="flex flex-col gap-0.5 text-sm">
          <span class="text-xs font-medium text-fg-muted">Harga Jual</span>
          <span class="font-semibold text-fg tabular-nums">
            {{ formatRupiah(itemToEdit.unitPrice || itemToEdit.price || itemToEdit.unit_price) }}
          </span>
        </div>

        <BaseField
          id="edit-item-quantity"
          v-slot="field"
          label="Jumlah"
          required
          :disabled="submitting || refreshing"
          :error="editErrors"
        >
          <BaseInput
            v-bind="field"
            v-model.number="editQuantity"
            type="number"
            min="1"
            required
            :disabled="submitting || refreshing"
            @input="editErrors = ''"
          />
        </BaseField>

        <div class="rounded-lg border border-line bg-canvas px-3 py-2 text-sm">
          <span class="text-fg-muted">Sub Total Baru: </span>
          <strong class="text-fg tabular-nums">
            {{ formatRupiah(editQuantity * (itemToEdit.unitPrice || itemToEdit.price || itemToEdit.unit_price || 0)) }}
          </strong>
        </div>
      </div>

      <template #footer>
        <BaseButton
          variant="secondary"
          :disabled="submitting || refreshing"
          @click="closeEditItemModal"
        >
          Batal
        </BaseButton>
        <BaseButton
          variant="primary"
          :loading="submitting"
          :disabled="submitting || refreshing"
          @click="handleSaveEditItem"
        >
          {{ submitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
        </BaseButton>
      </template>
    </BaseModal>

    <!-- Dialog Konfirmasi Hapus Item -->
    <BaseModal
      :open="Boolean(isDeleteItemDialogOpen && itemToDelete)"
      title="Hapus Detail Sediaan"
      description="Stok sediaan akan dikembalikan ke gudang."
      size="sm"
      :persistent="submitting || refreshing"
      @close="closeDeleteItemDialog"
    >
      <div v-if="itemToDelete" class="flex flex-col gap-3">
        <BaseAlert v-if="deleteItemError" tone="danger" role="alert">
          {{ deleteItemError }}
        </BaseAlert>
        <p class="text-sm text-fg">
          Apakah Anda yakin ingin menghapus <strong>{{ itemToDelete.medicineName || itemToDelete.name }}</strong>
          sejumlah <strong>{{ itemToDelete.quantity }} {{ itemToDelete.unit || 'Unit' }}</strong> dari transaksi ini?
        </p>
      </div>

      <template #footer>
        <BaseButton
          variant="secondary"
          :disabled="submitting || refreshing"
          @click="closeDeleteItemDialog"
        >
          Batal
        </BaseButton>
        <BaseButton
          variant="danger"
          :loading="submitting"
          :disabled="submitting || refreshing"
          @click="handleConfirmDeleteItem"
        >
          {{ submitting ? 'Menghapus...' : 'Ya, Hapus' }}
        </BaseButton>
      </template>
    </BaseModal>
  </div>
</template>
