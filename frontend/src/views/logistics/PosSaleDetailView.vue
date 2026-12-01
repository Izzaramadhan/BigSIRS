<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import { useToast } from '@/composables/core/useToast';
import { usePosSales } from '@/composables/logistics/usePosSales';
import PosSaleDetailFormCard from './components/PosSaleDetailFormCard.vue';
import PosSaleDetailInfoCard from './components/PosSaleDetailInfoCard.vue';
import PosSaleDetailModals from './components/PosSaleDetailModals.vue';
import PosSaleDetailTableCard from './components/PosSaleDetailTableCard.vue';
import {
  buildPosDetailItemPayload,
  calculatePosDetailPreviewSubtotal,
  calculatePosSaleDetailTotal,
  extractFirstPosFieldError,
  filterPosSaleDetailItems,
  formatPosStockExceededMessage,
  mapPosDetailItemApiErrors,
  normalizeWarehouseOptions,
  resolveDefaultWarehouseOption,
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

const normalizedWarehouses = computed(() => normalizeWarehouseOptions(warehouses.value));

const assignDefaultWarehouse = () => {
  const preferredId = sale.value?.warehouseId ?? sale.value?.warehouse_id ?? formDetail.warehouseId;
  const match = resolveDefaultWarehouseOption(normalizedWarehouses.value, preferredId);
  formDetail.warehouseId = match ? match.id : '';
  formDetail.warehouseName = match ? match.name : '';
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
  if (res?.success) assignDefaultWarehouse();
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
    if (match) formDetail.warehouseName = match.name;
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

const maxAvailableStock = computed(() =>
  selectedMedicine.value
    ? Number(selectedMedicine.value.available_stock ?? selectedMedicine.value.availableStock ?? 0)
    : 0
);

const isQuantityExceeded = computed(
  () => Boolean(selectedMedicine.value && Number(formDetail.quantity) > maxAvailableStock.value)
);

const previewSubtotal = computed(() =>
  calculatePosDetailPreviewSubtotal(selectedMedicine.value, formDetail.quantity)
);

const isFormValid = computed(() =>
  Boolean(
    formDetail.warehouseId &&
      formDetail.medicineId &&
      formDetail.quantity > 0 &&
      !isQuantityExceeded.value
  )
);

const quantityErrorText = computed(() => {
  if (formErrors.value.quantity) return formErrors.value.quantity;
  if (selectedMedicine.value && isQuantityExceeded.value) {
    return formatPosStockExceededMessage(selectedMedicine.value, maxAvailableStock.value);
  }
  return '';
});

const resetDetailForm = () => {
  handleStockCleared();
  formDetail.notes = '';
  formErrors.value = {};
  addItemError.value = '';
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
      extractFirstPosFieldError(res.fieldErrors?.quantity ?? res.fieldErrors?.qty) ||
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

const filteredDetailItems = computed(() =>
  filterPosSaleDetailItems(sale.value?.items, tableSearch.value)
);
const paginatedDetailItems = computed(() => {
  const start = (currentPage.value - 1) * recordsPerPage.value;
  return filteredDetailItems.value.slice(start, start + recordsPerPage.value);
});
const totalDetailPages = computed(() =>
  Math.ceil(filteredDetailItems.value.length / recordsPerPage.value) || 1
);
const calculatedTotal = computed(() => calculatePosSaleDetailTotal(sale.value));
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

    <div v-if="loading" class="flex flex-col gap-4 print:hidden">
      <div class="h-32 animate-pulse rounded-xl border border-line bg-surface" />
      <div class="h-56 animate-pulse rounded-xl border border-line bg-surface" />
    </div>

    <BaseListState v-else-if="loadError" :error="loadError" @retry="loadSaleDetail" />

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

      <PosSaleDetailInfoCard :sale="sale" />

      <PosSaleDetailFormCard
        v-model:warehouse-id="formDetail.warehouseId"
        v-model:quantity="formDetail.quantity"
        :is-collapsed="isFormCollapsed"
        :stock-id="formDetail.stockId"
        :warehouse-name="formDetail.warehouseName"
        :sale-date="sale?.date || sale?.transaction_date || ''"
        :warehouses="normalizedWarehouses"
        :selected-medicine="selectedMedicine"
        :form-errors="formErrors"
        :add-item-error="addItemError"
        :options-loading="optionsLoading"
        :options-error="optionsError"
        :submitting="submitting"
        :refreshing="refreshing"
        :max-available-stock="maxAvailableStock"
        :preview-subtotal="previewSubtotal"
        :is-form-valid="isFormValid"
        :quantity-error-text="quantityErrorText"
        :format-rupiah="formatRupiah"
        @toggle-collapse="isFormCollapsed = !isFormCollapsed"
        @stock-select="handleStockSelected"
        @stock-clear="handleStockCleared"
        @retry-warehouses="handleRetryWarehouses"
        @clear-quantity-error="formErrors.quantity = ''"
        @submit="handleAddItem"
        @reset="resetDetailForm"
      />

      <PosSaleDetailTableCard
        v-model:records-per-page="recordsPerPage"
        v-model:search-query="tableSearch"
        :items="paginatedDetailItems"
        :total-items="filteredDetailItems.length"
        :current-page="currentPage"
        :total-pages="totalDetailPages"
        :offset="detailOffset"
        :calculated-total="calculatedTotal"
        :format-rupiah="formatRupiah"
        @page-change="currentPage = $event"
        @edit-item="openEditItemModal"
        @delete-item="openDeleteItemDialog"
        @back="goBack"
        @print="handlePrintNota"
      />
    </div>

    <PosSaleDetailModals
      v-model:edit-quantity="editQuantity"
      :is-edit-open="isEditItemModalOpen"
      :item-to-edit="itemToEdit"
      :edit-error="editErrors"
      :is-delete-open="isDeleteItemDialogOpen"
      :item-to-delete="itemToDelete"
      :delete-error="deleteItemError"
      :busy="submitting || refreshing"
      :submitting="submitting"
      :format-rupiah="formatRupiah"
      @clear-edit-error="editErrors = ''"
      @close-edit="closeEditItemModal"
      @save-edit="handleSaveEditItem"
      @close-delete="closeDeleteItemDialog"
      @confirm-delete="handleConfirmDeleteItem"
    />
  </div>
</template>
