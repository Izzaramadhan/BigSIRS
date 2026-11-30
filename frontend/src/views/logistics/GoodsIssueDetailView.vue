<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  ArrowLeft,
  ChevronDown,
  FileText,
  ListChecks,
  PackagePlus,
  Printer,
  RotateCcw
} from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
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
import { useGoodsIssues } from '@/composables/logistics/useGoodsIssues';
import GoodsIssueCancelDialog from './components/GoodsIssueCancelDialog.vue';
import GoodsIssueStatusBadge from './components/GoodsIssueStatusBadge.vue';
import GoodsIssueStockSelect from './components/GoodsIssueStockSelect.vue';
import {
  PER_PAGE_OPTIONS,
  applyDetailItemLocalMutation,
  buildGoodsIssueAddItemPayload,
  calculateGoodsIssueDetailTotal,
  formatGoodsIssueDate,
  formatRupiah,
  mapGoodsIssueItemApiErrors,
  normalizeWarehouseOptions,
  resolveGoodsIssueStatusCode,
  validateGoodsIssueAddItem,
  validateGoodsIssueEditItemQuantity
} from './components/goodsIssue.helpers';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const {
  warehouses,
  optionsLoading,
  optionsError,
  fetchFormOptions,
  fetchAvailableStocks,
  getGoodsIssue,
  finalizeIssue,
  cancelIssue,
  addItem,
  updateItem,
  deleteItem
} = useGoodsIssues({ autoInit: false });

const issue = ref(null);
const loading = ref(true);
const detailError = ref('');
const detailRefreshError = ref('');
const submitting = ref(false);
const isFormCollapsed = ref(false);

const issueStatusCode = computed(() => resolveGoodsIssueStatusCode(issue.value));
const isDraft = computed(() => issueStatusCode.value === 'draft');
const isCompleted = computed(() => issueStatusCode.value === 'completed');
const isCancelled = computed(() => issueStatusCode.value === 'cancelled');
const canFinalize = computed(
  () => isDraft.value && Array.isArray(issue.value?.items) && issue.value.items.length > 0 && !submitting.value
);

// Form Detail state (strictly populated from API warehouses, never fabricated)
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

// Table controls
const recordsPerPage = ref(10);
const tableSearch = ref('');
const currentPage = ref(1);

// Edit Item Modal state
const isEditItemModalOpen = ref(false);
const itemToEdit = ref(null);
const editQuantity = ref(1);
const editErrors = ref('');

// Delete Item Dialog state
const isDeleteItemDialogOpen = ref(false);
const itemToDelete = ref(null);

// Cancel Document Dialog state
const isCancelDialogOpen = ref(false);
const cancelError = ref('');

// Only real warehouses from API
const normalizedWarehouses = computed(() => normalizeWarehouseOptions(warehouses.value));

const detailColumns = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'medicine_name', label: 'Nama Sediaan', class: 'min-w-48' },
  { key: 'unit_price', label: 'Harga Jual', align: 'right', class: 'w-32 whitespace-nowrap' },
  { key: 'quantity', label: 'Jumlah', align: 'center', class: 'w-24 whitespace-nowrap' },
  { key: 'subtotal', label: 'Sub Total', align: 'right', class: 'w-36 whitespace-nowrap' },
  { key: 'warehouse_name', label: 'Gudang', class: 'min-w-36' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28 print:hidden' }
];

const assignDefaultWarehouse = () => {
  if (normalizedWarehouses.value.length === 0) {
    formDetail.warehouseId = '';
    formDetail.warehouseName = '';
    return;
  }
  const preferredId = issue.value?.warehouseId ?? issue.value?.warehouse_id ?? formDetail.warehouseId;
  const match =
    normalizedWarehouses.value.find((w) => String(w.id) === String(preferredId)) ||
    normalizedWarehouses.value[0];
  formDetail.warehouseId = match.id;
  formDetail.warehouseName = match.name;
};

const loadIssueDetail = async ({ silentError = false, preserveExistingOnError = false } = {}) => {
  loading.value = true;
  if (!preserveExistingOnError) {
    detailError.value = '';
  }

  const res = await getGoodsIssue(route.params.id);
  if (res.success) {
    issue.value = res.data;
    detailError.value = '';
    detailRefreshError.value = '';
  } else {
    const errMsg = res.message || 'Dokumen pengeluaran barang tidak ditemukan.';
    if (!preserveExistingOnError) {
      detailError.value = errMsg;
      issue.value = null;
    }
    if (!silentError) {
      toast.error(errMsg, 'Gagal Memuat Data');
    }
  }
  loading.value = false;
  return res;
};

const handleRetryOptions = async () => {
  if (optionsLoading.value) return;
  const res = await fetchFormOptions();
  if (res?.success) {
    assignDefaultWarehouse();
  } else {
    toast.error(res?.message || 'Pilihan gudang masih gagal dimuat.', 'Gagal Memuat Gudang');
  }
};

const handleRetryRefresh = async () => {
  const [detailRes, stocksRes] = await Promise.all([
    loadIssueDetail({ silentError: true, preserveExistingOnError: Boolean(issue.value) }),
    formDetail.warehouseId
      ? fetchAvailableStocks(formDetail.warehouseId)
      : Promise.resolve({ success: true })
  ]);

  if (detailRes?.success && stocksRes?.success !== false) {
    detailRefreshError.value = '';
    toast.success('Detail pengeluaran dan saldo stok berhasil disegarkan.', 'Data Diperbarui');
  } else {
    detailRefreshError.value =
      detailRes?.message || stocksRes?.message || 'Gagal menyegarkan data detail.';
    toast.error(detailRefreshError.value, 'Gagal Menyegarkan');
  }
};

const reloadAfterWrite = async ({ actionTitle, actionMessage, localMutation }) => {
  if (localMutation && issue.value) {
    issue.value = applyDetailItemLocalMutation(issue.value, localMutation);
  }
  detailRefreshError.value = '';

  const [detailRes, stocksRes] = await Promise.all([
    loadIssueDetail({ silentError: true, preserveExistingOnError: Boolean(issue.value) }),
    formDetail.warehouseId
      ? fetchAvailableStocks(formDetail.warehouseId)
      : Promise.resolve({ success: true })
  ]);

  toast.success(actionMessage, actionTitle);

  if (detailRes?.success === false || stocksRes?.success === false) {
    const refreshMsg =
      detailRes?.message ||
      stocksRes?.message ||
      'Gagal menyegarkan detail dokumen atau saldo stok terbaru.';
    detailRefreshError.value = refreshMsg;
    toast.error(refreshMsg, 'Gagal Memuat Ulang Data');
  }
};

const handleBeforePrint = () => {
  isPrinting.value = true;
};

const handleAfterPrint = () => {
  isPrinting.value = false;
};

onMounted(async () => {
  window.addEventListener('beforeprint', handleBeforePrint);
  window.addEventListener('afterprint', handleAfterPrint);
  await Promise.allSettled([fetchFormOptions(), loadIssueDetail()]);
  assignDefaultWarehouse();
  if (formDetail.warehouseId) {
    await fetchAvailableStocks(formDetail.warehouseId);
  }
});

onUnmounted(() => {
  window.removeEventListener('beforeprint', handleBeforePrint);
  window.removeEventListener('afterprint', handleAfterPrint);
});

watch(
  () => formDetail.warehouseId,
  async (newId, oldId) => {
    const match = normalizedWarehouses.value.find((w) => String(w.id) === String(newId));
    formDetail.warehouseName = match ? match.name : '';

    if (oldId !== undefined && newId !== oldId) {
      selectedMedicine.value = null;
      formDetail.stockId = '';
      formDetail.medicineId = '';
      formDetail.quantity = 1;
      formErrors.value = {};
      if (newId) {
        await fetchAvailableStocks(newId);
      }
    }
  }
);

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

const previewSubtotal = computed(() => {
  if (!selectedMedicine.value) return 0;
  const price = Number(
    selectedMedicine.value.selling_price ??
      selectedMedicine.value.price ??
      selectedMedicine.value.unitPrice ??
      0
  );
  return price * (Number(formDetail.quantity) || 0);
});

const isFormValid = computed(() => {
  return (
    Boolean(formDetail.warehouseId) &&
    Boolean(formDetail.stockId) &&
    Boolean(formDetail.medicineId) &&
    Number(formDetail.quantity) > 0 &&
    !isQuantityExceeded.value
  );
});

const quantityHintText = computed(() => {
  if (!selectedMedicine.value || isQuantityExceeded.value) return '';
  const unit = selectedMedicine.value.unit_name || selectedMedicine.value.unit || 'Unit';
  return `Stok tersedia: ${maxAvailableStock.value} ${unit}`;
});

const quantityErrorMessage = computed(() => {
  if (selectedMedicine.value && isQuantityExceeded.value) {
    const unit = selectedMedicine.value.unit_name || selectedMedicine.value.unit || 'Unit';
    return `Jumlah melebihi stok (Maks. ${maxAvailableStock.value} ${unit}).`;
  }
  return formErrors.value.quantity || '';
});

const resetDetailForm = () => {
  selectedMedicine.value = null;
  formDetail.stockId = '';
  formDetail.medicineId = '';
  formDetail.quantity = 1;
  formDetail.notes = '';
  formErrors.value = {};
};

const handleAddItem = async () => {
  if (submitting.value || !isDraft.value) return;

  const clientErrs = validateGoodsIssueAddItem({
    warehouseId: formDetail.warehouseId,
    stockId: formDetail.stockId,
    medicineId: formDetail.medicineId,
    quantity: formDetail.quantity,
    maxAvailableStock: selectedMedicine.value ? maxAvailableStock.value : null
  });
  formErrors.value = clientErrs;
  if (Object.keys(clientErrs).length > 0) return;

  submitting.value = true;
  try {
    const payload = buildGoodsIssueAddItemPayload({
      warehouseId: formDetail.warehouseId,
      selectedStock: selectedMedicine.value,
      quantity: formDetail.quantity,
      notes: formDetail.notes
    });

    const res = await addItem(issue.value.id, payload);
    if (res.success) {
      resetDetailForm();
      await reloadAfterWrite({
        actionTitle: 'Sediaan Ditambahkan',
        actionMessage: 'Detail sediaan berhasil ditambahkan ke draft pengeluaran.',
        localMutation: res.data ? { type: 'add', item: res.data } : null
      });
    } else {
      const mapped = mapGoodsIssueItemApiErrors(res.errors);
      if (Object.keys(mapped).length > 0) {
        formErrors.value = mapped;
      }
      toast.error(
        res.message || 'Terjadi kesalahan saat menambahkan detail sediaan.',
        'Gagal Menyimpan'
      );
    }
  } finally {
    submitting.value = false;
  }
};

const openEditItemModal = (item) => {
  if (!isDraft.value || submitting.value) return;
  itemToEdit.value = item;
  editQuantity.value = Number(item.quantity) || 1;
  editErrors.value = '';
  isEditItemModalOpen.value = true;
};

const closeEditItemModal = () => {
  if (submitting.value) return;
  isEditItemModalOpen.value = false;
  itemToEdit.value = null;
  editErrors.value = '';
};

const handleSaveEditItem = async () => {
  if (submitting.value || !isDraft.value || !itemToEdit.value) return;

  const clientErr = validateGoodsIssueEditItemQuantity(editQuantity.value);
  if (clientErr) {
    editErrors.value = clientErr;
    return;
  }

  submitting.value = true;
  try {
    const targetItemId = itemToEdit.value.id;
    const res = await updateItem(issue.value.id, targetItemId, {
      quantity: Number(editQuantity.value)
    });

    if (res.success) {
      isEditItemModalOpen.value = false;
      itemToEdit.value = null;
      editErrors.value = '';
      await reloadAfterWrite({
        actionTitle: 'Perubahan Disimpan',
        actionMessage: 'Jumlah sediaan berhasil diperbarui.',
        localMutation: res.data ? { type: 'update', item: res.data, itemId: targetItemId } : null
      });
    } else {
      const mapped = mapGoodsIssueItemApiErrors(res.errors);
      editErrors.value = mapped.quantity || res.message || 'Gagal memperbarui jumlah sediaan.';
    }
  } finally {
    submitting.value = false;
  }
};

const openDeleteItemDialog = (item) => {
  if (!isDraft.value || submitting.value) return;
  itemToDelete.value = item;
  isDeleteItemDialogOpen.value = true;
};

const closeDeleteItemDialog = () => {
  if (submitting.value) return;
  isDeleteItemDialogOpen.value = false;
  itemToDelete.value = null;
};

const deleteItemConfirmMessage = computed(() => {
  if (!itemToDelete.value) return '';
  const name =
    itemToDelete.value.medicineName || itemToDelete.value.medicine_name || itemToDelete.value.name || 'Sediaan';
  const unit = itemToDelete.value.unit || 'Unit';
  return `Hapus ${name} sejumlah ${itemToDelete.value.quantity} ${unit} dari draft pengeluaran ini?`;
});

const handleConfirmDeleteItem = async () => {
  if (!itemToDelete.value || submitting.value || !isDraft.value) return;

  submitting.value = true;
  try {
    const removedId = itemToDelete.value.id;
    const res = await deleteItem(issue.value.id, removedId);

    if (res.success) {
      isDeleteItemDialogOpen.value = false;
      itemToDelete.value = null;
      await reloadAfterWrite({
        actionTitle: 'Item Dihapus',
        actionMessage: 'Sediaan berhasil dihapus dari draft pengeluaran.',
        localMutation: { type: 'delete', itemId: removedId }
      });
    } else {
      toast.error(res.message || 'Terjadi kesalahan saat menghapus sediaan.', 'Gagal Menghapus');
    }
  } finally {
    submitting.value = false;
  }
};

const handleFinalizeIssue = async () => {
  if (!issue.value || submitting.value || !canFinalize.value) return;

  submitting.value = true;
  try {
    const res = await finalizeIssue(issue.value.id);
    if (res.success) {
      if (res.data) {
        issue.value = res.data;
      }
      await reloadAfterWrite({
        actionTitle: 'Pengeluaran Difinalisasi',
        actionMessage: 'Dokumen pengeluaran berhasil difinalisasi dan stok gudang telah diperbarui.'
      });
    } else {
      toast.error(
        res.message || 'Gagal memfinalisasi dokumen pengeluaran.',
        'Gagal Finalisasi'
      );
    }
  } finally {
    submitting.value = false;
  }
};

const handleOpenCancel = () => {
  if (!issue.value || isCancelled.value || submitting.value) return;
  cancelError.value = '';
  isCancelDialogOpen.value = true;
};

const closeCancelDialog = () => {
  if (submitting.value) return;
  isCancelDialogOpen.value = false;
  cancelError.value = '';
};

const handleCancelConfirm = async ({ id, reason }) => {
  if (!id || submitting.value || isCancelled.value) return;

  submitting.value = true;
  cancelError.value = '';
  try {
    const res = await cancelIssue(id, reason);
    if (res.success) {
      isCancelDialogOpen.value = false;
      if (res.data) {
        issue.value = res.data;
      }
      await reloadAfterWrite({
        actionTitle: 'Pengeluaran Dibatalkan',
        actionMessage: 'Dokumen pengeluaran berhasil dibatalkan.'
      });
    } else {
      cancelError.value = res.message || 'Gagal membatalkan pengeluaran barang.';
      toast.error(cancelError.value, 'Gagal Membatalkan');
    }
  } finally {
    submitting.value = false;
  }
};

const filteredDetailItems = computed(() => {
  if (!issue.value?.items) return [];
  const q = tableSearch.value.trim().toLowerCase();
  if (!q) return issue.value.items;
  return issue.value.items.filter((it) => {
    const name = (it.medicineName || it.medicine_name || it.name || '').toLowerCase();
    const wh = (it.warehouseName || it.warehouse_name || '').toLowerCase();
    return name.includes(q) || wh.includes(q);
  });
});

watch(tableSearch, () => {
  currentPage.value = 1;
});

watch(recordsPerPage, () => {
  currentPage.value = 1;
});

const totalDetailPages = computed(() => {
  return Math.ceil(filteredDetailItems.value.length / recordsPerPage.value) || 1;
});

const isPrinting = ref(false);

const paginatedDetailItems = computed(() => {
  const start = (currentPage.value - 1) * recordsPerPage.value;
  return filteredDetailItems.value.slice(start, start + recordsPerPage.value);
});

const tableDetailItems = computed(() => {
  return isPrinting.value ? filteredDetailItems.value : paginatedDetailItems.value;
});

const detailFrom = computed(() => {
  if (filteredDetailItems.value.length === 0) return 0;
  return (currentPage.value - 1) * recordsPerPage.value + 1;
});

const detailTo = computed(() => {
  return Math.min(currentPage.value * recordsPerPage.value, filteredDetailItems.value.length);
});

const calculatedTotal = computed(() => {
  return calculateGoodsIssueDetailTotal(issue.value?.items || []);
});

const goBack = () => {
  router.push('/logistics/goods-issues');
};

const handlePrintBukti = async () => {
  if (loading.value || !issue.value) return;
  isPrinting.value = true;
  await nextTick();
  try {
    window.print();
  } finally {
    isPrinting.value = false;
  }
};
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6 print:gap-4 print:p-0">
    <!-- Header Halaman -->
    <div class="print:hidden">
      <BasePageHeader
        title="Data Detail Pengeluaran"
        description="Informasi header dan pengelolaan daftar sediaan pengeluaran barang."
        :breadcrumbs="['Logistik', 'Pengeluaran Barang', 'Detail Pengeluaran']"
      >
        <template #actions>
          <BaseButton variant="secondary" @click="goBack">
            <template #icon><ArrowLeft class="size-4" aria-hidden="true" /></template>
            Kembali ke Daftar
          </BaseButton>
        </template>
      </BasePageHeader>
    </div>

    <!-- Header Khusus Cetak Bukti -->
    <div v-if="issue" class="hidden border-b border-line pb-3 print:block">
      <h2 class="text-lg font-bold text-fg">BUKTI PENGELUARAN BARANG</h2>
      <p class="text-xs text-fg-muted">
        {{ issue.issueNumber || `Dokumen #${issue.id}` }} • Tanggal:
        {{ formatGoodsIssueDate(issue) }} • Status: {{ issue.status || 'Draft' }}
      </p>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading && !issue" class="flex flex-col gap-4 print:hidden">
      <div class="h-44 animate-pulse rounded-xl border border-line bg-surface" />
      <div class="h-56 animate-pulse rounded-xl border border-line bg-surface" />
    </div>

    <!-- Error saat gagal memuat awal detail -->
    <BaseListState
      v-else-if="detailError && !issue"
      framed
      :error="detailError"
      error-title="Gagal Memuat Detail Pengeluaran"
      retry-text="Coba Lagi"
      @retry="loadIssueDetail"
    />

    <div v-else-if="issue" class="flex flex-col gap-6 print:gap-4">
      <!-- Banner kegagalan muat ulang setelah write sukses -->
      <BaseAlert v-if="detailRefreshError" tone="warning" class="refresh-alert-banner print:hidden">
        <div class="flex flex-col gap-0.5">
          <strong class="font-semibold">Perubahan Sudah Tersimpan, Tetapi Gagal Menyegarkan Data.</strong>
          <span>{{ detailRefreshError }} Jangan ulangi aksi simpan yang sama.</span>
        </div>
        <template #action>
          <BaseButton variant="secondary" size="sm" :disabled="loading" @click="handleRetryRefresh">
            Muat Ulang Detail
          </BaseButton>
        </template>
      </BaseAlert>

      <!-- 1. Card INFO -->
      <section class="overflow-hidden rounded-xl border border-line bg-surface print:border-0">
        <header class="flex items-center gap-2 border-b border-line bg-canvas px-5 py-3.5 print:bg-transparent print:px-0">
          <FileText class="size-4 text-primary-strong print:hidden" aria-hidden="true" />
          <h3 class="text-sm font-semibold text-fg">INFO</h3>
        </header>

        <div class="p-5 print:px-0 print:py-3">
          <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
              <dt class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Tanggal</dt>
              <dd class="mt-1 font-semibold text-fg tabular-nums">
                {{ formatGoodsIssueDate(issue) }}
              </dd>
            </div>

            <div>
              <dt class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Petugas</dt>
              <dd class="mt-1 font-semibold text-fg">
                {{ issue.officer_name || issue.officerName || '-' }}
              </dd>
            </div>

            <div>
              <dt class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Keperluan</dt>
              <dd class="mt-1 font-semibold text-fg">
                {{ issue.keperluan || issue.notes || (issue.purpose !== 'Kebutuhan Internal' ? issue.purpose : '-') || '-' }}
              </dd>
            </div>

            <div v-if="issue.status">
              <dt class="text-xs font-semibold tracking-wide text-fg-muted uppercase">Status</dt>
              <dd class="mt-1">
                <GoodsIssueStatusBadge :value="issue.status" type="status" />
              </dd>
            </div>

            <div
              v-if="isCancelled && (issue.cancellationReason || issue.cancellation_reason)"
              class="sm:col-span-2 lg:col-span-4"
            >
              <dt class="text-xs font-semibold tracking-wide text-danger-strong uppercase">Alasan Batal</dt>
              <dd class="mt-1 font-medium text-danger-strong">
                {{ issue.cancellationReason || issue.cancellation_reason }}
              </dd>
            </div>
          </dl>
        </div>
      </section>

      <!-- 2. Card FORM DETAIL -->
      <section class="overflow-hidden rounded-xl border border-line bg-surface print:hidden">
        <header class="form-card-header flex items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3.5">
          <div class="flex items-center gap-2">
            <PackagePlus class="size-4 text-primary-strong" aria-hidden="true" />
            <h3 class="text-sm font-semibold text-fg">FORM DETAIL</h3>
          </div>
          <button
            v-if="isDraft"
            type="button"
            class="btn-collapse inline-flex size-8 cursor-pointer items-center justify-center rounded-lg border border-line bg-surface text-fg-muted transition-colors hover:text-fg"
            :aria-expanded="!isFormCollapsed"
            :title="isFormCollapsed ? 'Buka Form Detail' : 'Tutup Form Detail'"
            @click="isFormCollapsed = !isFormCollapsed"
          >
            <ChevronDown
              class="size-4 transition-transform"
              :class="{ 'rotate-180': isFormCollapsed }"
              aria-hidden="true"
            />
          </button>
        </header>

        <div v-if="!isDraft" class="p-5">
          <BaseAlert tone="info" role="status">
            <strong>Dokumen Terkunci ({{ isCompleted ? 'Selesai' : 'Dibatalkan' }}).</strong>
            {{
              isCompleted
                ? 'Pengeluaran sudah difinalisasi sehingga daftar sediaan tidak dapat ditambah, diubah, atau dihapus.'
                : 'Dokumen ini telah dibatalkan dan hanya dapat dilihat atau dicetak.'
            }}
          </BaseAlert>
        </div>

        <div v-else v-show="!isFormCollapsed" class="p-5">
          <BaseAlert v-if="optionsError" tone="warning" class="mb-4">
            <span>{{ optionsError }}</span>
            <template #action>
              <BaseButton
                variant="secondary"
                size="sm"
                :disabled="optionsLoading"
                @click="handleRetryOptions"
              >
                Coba Lagi
              </BaseButton>
            </template>
          </BaseAlert>

          <form class="flex flex-col gap-4" @submit.prevent="handleAddItem">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
              <!-- Nama Sediaan -->
              <div class="md:col-span-6">
                <BaseField
                  id="detail-input-medicine"
                  v-slot="field"
                  label="Nama Sediaan"
                  required
                  :disabled="submitting || optionsLoading || normalizedWarehouses.length === 0"
                  :error="formErrors.medicineId"
                >
                  <GoodsIssueStockSelect
                    :id="field.id"
                    v-model="formDetail.stockId"
                    :warehouse-id="formDetail.warehouseId"
                    :warehouse-name="formDetail.warehouseName"
                    :issue-date="issue?.tanggal || issue?.issue_date || issue?.date"
                    :disabled="submitting || optionsLoading || normalizedWarehouses.length === 0"
                    :error="formErrors.medicineId"
                    :aria-describedby="field['aria-describedby']"
                    :aria-labelledby="field['aria-labelledby']"
                    @select="handleStockSelected"
                    @clear="handleStockCleared"
                  />
                </BaseField>
              </div>

              <!-- Gudang -->
              <div class="md:col-span-4">
                <BaseField
                  id="detail-input-warehouse"
                  v-slot="field"
                  label="Gudang"
                  required
                  :disabled="submitting || optionsLoading || normalizedWarehouses.length === 0"
                  :error="formErrors.warehouseId"
                >
                  <select
                    v-bind="field"
                    v-model="formDetail.warehouseId"
                    :disabled="submitting || optionsLoading || normalizedWarehouses.length === 0"
                    :class="fieldControlClass({ invalid: field.invalid })"
                  >
                    <option v-if="optionsLoading" value="" disabled>Memuat pilihan gudang...</option>
                    <option v-else-if="normalizedWarehouses.length === 0" value="" disabled>
                      Pilihan gudang tidak tersedia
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
              </div>

              <!-- Jumlah -->
              <div class="md:col-span-2">
                <BaseField
                  id="detail-input-qty"
                  v-slot="field"
                  label="Jumlah"
                  required
                  :disabled="!selectedMedicine || submitting"
                  :error="quantityErrorMessage"
                  :hint="quantityHintText"
                >
                  <BaseInput
                    v-bind="field"
                    v-model.number="formDetail.quantity"
                    type="number"
                    min="1"
                    step="any"
                    :max="selectedMedicine ? maxAvailableStock : undefined"
                    :disabled="!selectedMedicine || submitting"
                    placeholder="Jumlah"
                  />
                </BaseField>
              </div>
            </div>

            <!-- Readonly Stock Metadata Badges -->
            <div
              v-if="selectedMedicine"
              class="flex flex-wrap items-center gap-2 rounded-lg border border-line bg-canvas px-4 py-3 text-xs text-fg-muted"
            >
              <span class="rounded bg-surface px-2.5 py-1 border border-line">
                <strong class="text-fg">Satuan:</strong> {{ selectedMedicine.unit_name || selectedMedicine.unit }}
              </span>
              <span v-if="selectedMedicine.batch_number" class="rounded bg-surface px-2.5 py-1 border border-line">
                <strong class="text-fg">No. Batch:</strong> {{ selectedMedicine.batch_number }}
              </span>
              <span v-if="selectedMedicine.expiry_date || selectedMedicine.expired_date" class="rounded bg-surface px-2.5 py-1 border border-line">
                <strong class="text-fg">Tgl. Kadaluarsa:</strong> {{ selectedMedicine.expiry_date || selectedMedicine.expired_date }}
              </span>
              <span class="rounded bg-surface px-2.5 py-1 border border-line">
                <strong class="text-fg">Harga Jual:</strong> {{ formatRupiah(selectedMedicine.selling_price ?? selectedMedicine.price ?? selectedMedicine.unitPrice) }}
              </span>
              <span class="rounded bg-surface px-2.5 py-1 border border-line">
                <strong class="text-fg">Stok Tersedia:</strong> {{ selectedMedicine.available_stock ?? selectedMedicine.availableStock }} {{ selectedMedicine.unit_name || selectedMedicine.unit }}
              </span>
              <span class="rounded bg-primary-subtle px-2.5 py-1 font-semibold text-primary-strong">
                Sub Total: {{ formatRupiah(previewSubtotal) }}
              </span>
            </div>

            <div class="form-actions-row flex flex-wrap items-center gap-2.5 border-t border-line pt-4">
              <BaseButton
                type="submit"
                class="btn-save-blue"
                :loading="submitting"
                :disabled="!isFormValid || submitting"
              >
                {{ submitting ? 'Menyimpan...' : 'Simpan' }}
              </BaseButton>
              <BaseButton
                variant="secondary"
                :disabled="submitting"
                @click="resetDetailForm"
              >
                <template #icon><RotateCcw class="size-4" aria-hidden="true" /></template>
                Reset
              </BaseButton>
            </div>
          </form>
        </div>
      </section>

      <!-- 3. Card DETAIL LIST DATA -->
      <section class="overflow-hidden rounded-xl border border-line bg-surface print:border-0">
        <header class="flex items-center gap-2 border-b border-line bg-canvas px-5 py-3.5 print:bg-transparent print:px-0">
          <ListChecks class="size-4 text-primary-strong print:hidden" aria-hidden="true" />
          <h3 class="text-sm font-semibold text-fg">DETAIL LIST DATA</h3>
        </header>

        <!-- Search & Per-Page Toolbar -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5 print:hidden">
          <label for="detail-records-select" class="flex items-center gap-2 text-sm text-fg-muted">
            <span>Tampilkan</span>
            <select
              id="detail-records-select"
              v-model.number="recordsPerPage"
              :class="[fieldControlClass(), 'w-auto']"
            >
              <option v-for="size in PER_PAGE_OPTIONS" :key="size" :value="size">
                {{ size }}
              </option>
            </select>
            <span>data</span>
          </label>

          <BaseSearchInput
            id="detail-search-input"
            v-model="tableSearch"
            label="Cari sediaan detail"
            placeholder="Cari sediaan..."
          />
        </div>

        <BaseDataTable
          :columns="detailColumns"
          :rows="tableDetailItems"
          :loading="false"
          row-key="id"
          caption="Daftar detail sediaan pengeluaran barang"
        >
          <template #cell-no="{ index }">
            <span class="font-medium text-fg-muted tabular-nums">
              {{ (currentPage - 1) * recordsPerPage + index + 1 }}
            </span>
          </template>

          <template #cell-medicine_name="{ row }">
            <div class="font-semibold text-fg">
              {{ row.medicineName || row.medicine_name || row.name }}
            </div>
            <div class="text-xs text-fg-muted">
              {{ row.unit || row.medicineUnit || 'Unit' }}
            </div>
          </template>

          <template #cell-unit_price="{ row }">
            <span class="font-medium text-fg tabular-nums">
              {{ row.formattedPrice || formatRupiah(row.unitPrice || row.price || row.unit_price) }}
            </span>
          </template>

          <template #cell-quantity="{ row }">
            <span class="font-bold text-fg tabular-nums">
              {{ Number(row.quantity) }}
            </span>
          </template>

          <template #cell-subtotal="{ row }">
            <span class="font-bold text-fg tabular-nums">
              {{ row.formattedSubtotal || formatRupiah(row.subtotal) }}
            </span>
          </template>

          <template #cell-warehouse_name="{ row }">
            <span class="text-fg">
              {{ row.warehouseName || row.warehouse_name || '-' }}
            </span>
          </template>

          <template #cell-actions="{ row }">
            <BaseRowActions
              v-if="isDraft"
              :item-label="row.medicineName || row.medicine_name || row.name || 'Sediaan'"
              :show-edit="true"
              :show-delete="true"
              edit-title="Edit Jumlah"
              delete-title="Hapus Sediaan"
              @edit="openEditItemModal(row)"
              @delete="openDeleteItemDialog(row)"
            />
            <span v-else class="text-xs text-fg-muted">Terkunci</span>
          </template>

          <template #empty>
            <p class="py-6 text-center text-sm text-fg-muted">
              Belum ada detail sediaan yang ditambahkan pada dokumen pengeluaran ini.
            </p>
          </template>
        </BaseDataTable>

        <!-- Total Summary Bar -->
        <div class="flex items-center justify-end gap-4 border-t border-line bg-canvas px-5 py-3.5 text-sm print:bg-transparent print:px-0">
          <span class="font-bold text-fg">Total :</span>
          <span class="text-base font-bold text-fg tabular-nums">
            {{ formatRupiah(calculatedTotal) }}
          </span>
        </div>

        <!-- Pagination -->
        <div v-if="filteredDetailItems.length > 0" class="border-t border-line px-5 py-3.5 print:hidden">
          <BasePagination
            :page="currentPage"
            :last-page="totalDetailPages"
            :total="filteredDetailItems.length"
            :from="detailFrom"
            :to="detailTo"
            @change="(p) => (currentPage = p)"
          />
        </div>

        <!-- Card Footer -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-canvas px-5 py-4 print:hidden">
          <BaseButton variant="secondary" @click="goBack">
            Tutup
          </BaseButton>

          <div class="flex flex-wrap items-center gap-2.5">
            <BaseButton
              v-if="isDraft || isCompleted"
              variant="secondary"
              class="btn-cancel-doc"
              :disabled="submitting"
              @click="handleOpenCancel"
            >
              Batalkan Pengeluaran
            </BaseButton>

            <BaseButton
              v-if="isDraft"
              class="btn-finalize"
              :loading="submitting"
              :disabled="!canFinalize"
              :title="issue.items?.length ? 'Finalisasi dokumen dan kurangi stok gudang' : 'Tambahkan minimal 1 item sediaan sebelum finalisasi'"
              @click="handleFinalizeIssue"
            >
              {{ submitting ? 'Memproses...' : 'Finalisasi Pengeluaran' }}
            </BaseButton>

            <BaseButton
              variant="secondary"
              class="btn-print-nota"
              :disabled="loading || !issue"
              @click="handlePrintBukti"
            >
              <template #icon><Printer class="size-4" aria-hidden="true" /></template>
              Print Bukti Pengeluaran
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
      :persistent="submitting"
      @close="closeEditItemModal"
    >
      <div v-if="itemToEdit" class="flex flex-col gap-4">
        <dl class="grid grid-cols-[110px_1fr] gap-2 rounded-lg border border-line bg-canvas p-3.5 text-sm">
          <dt class="text-fg-muted">Nama Sediaan</dt>
          <dd class="font-semibold text-fg">
            {{ itemToEdit.medicineName || itemToEdit.medicine_name || itemToEdit.name }}
          </dd>
          <dt class="text-fg-muted">Harga Jual</dt>
          <dd class="font-semibold text-fg tabular-nums">
            {{ formatRupiah(itemToEdit.unitPrice || itemToEdit.price || itemToEdit.unit_price) }}
          </dd>
        </dl>

        <BaseField
          id="edit-item-quantity"
          v-slot="field"
          label="Jumlah"
          required
          :disabled="submitting"
          :error="editErrors"
        >
          <BaseInput
            v-bind="field"
            v-model.number="editQuantity"
            type="number"
            min="1"
            step="any"
            :disabled="submitting"
          />
        </BaseField>

        <div class="rounded-lg border border-line bg-canvas px-3.5 py-2.5 text-sm">
          <span class="text-fg-muted">Sub Total Baru: </span>
          <strong class="text-fg tabular-nums">
            {{ formatRupiah(editQuantity * (itemToEdit.unitPrice || itemToEdit.price || itemToEdit.unit_price || 0)) }}
          </strong>
        </div>
      </div>

      <template #footer>
        <BaseButton variant="secondary" :disabled="submitting" @click="closeEditItemModal">
          Batal
        </BaseButton>
        <BaseButton :loading="submitting" :disabled="submitting" @click="handleSaveEditItem">
          {{ submitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
        </BaseButton>
      </template>
    </BaseModal>

    <!-- Dialog Konfirmasi Hapus Item -->
    <BaseConfirmDialog
      :open="Boolean(isDeleteItemDialogOpen && itemToDelete)"
      title="Hapus Detail Sediaan"
      :message="deleteItemConfirmMessage"
      confirm-text="Ya, Hapus"
      tone="danger"
      :loading="submitting"
      @close="closeDeleteItemDialog"
      @confirm="handleConfirmDeleteItem"
    />

    <!-- Dialog Konfirmasi Pembatalan Dokumen -->
    <GoodsIssueCancelDialog
      :is-open="isCancelDialogOpen"
      :issue="issue"
      :is-submitting="submitting"
      :error="cancelError"
      @close="closeCancelDialog"
      @confirm="handleCancelConfirm"
    />
  </div>
</template>
