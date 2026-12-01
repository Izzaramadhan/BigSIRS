import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useToast } from '@/composables/core/useToast';
import { useGoodsIssues } from '@/composables/logistics/useGoodsIssues';
import {
  applyDetailItemLocalMutation,
  buildGoodsIssueAddItemPayload,
  calculateGoodsIssueDetailTotal,
  filterGoodsIssueDetailItems,
  formatDeleteGoodsIssueItemMessage,
  mapGoodsIssueItemApiErrors,
  normalizeWarehouseOptions,
  resolveGoodsIssueStatusCode,
  validateGoodsIssueAddItem,
  validateGoodsIssueEditItemQuantity
} from '@/views/logistics/components/goodsIssue.helpers';

/**
 * Orkestrasi state dan aksi halaman detail pengeluaran barang.
 */
export function useGoodsIssueDetail() {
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
  const isPrinting = ref(false);

  const issueStatusCode = computed(() => resolveGoodsIssueStatusCode(issue.value));
  const isDraft = computed(() => issueStatusCode.value === 'draft');
  const isCompleted = computed(() => issueStatusCode.value === 'completed');
  const isCancelled = computed(() => issueStatusCode.value === 'cancelled');
  const canFinalize = computed(
    () =>
      isDraft.value &&
      Array.isArray(issue.value?.items) &&
      issue.value.items.length > 0 &&
      !submitting.value
  );

  // Strict warehouse list from API, never fabricated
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
  const isCancelDialogOpen = ref(false);
  const cancelError = ref('');

  const normalizedWarehouses = computed(() => normalizeWarehouseOptions(warehouses.value));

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
    if (!preserveExistingOnError) detailError.value = '';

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
      if (!silentError) toast.error(errMsg, 'Gagal Memuat Data');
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
        if (newId) await fetchAvailableStocks(newId);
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

  const maxAvailableStock = computed(() =>
    selectedMedicine.value
      ? Number(selectedMedicine.value.available_stock ?? selectedMedicine.value.availableStock ?? 0)
      : 0
  );

  const isQuantityExceeded = computed(
    () => Boolean(selectedMedicine.value) && Number(formDetail.quantity) > maxAvailableStock.value
  );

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

  const isFormValid = computed(
    () =>
      Boolean(formDetail.warehouseId) &&
      Boolean(formDetail.stockId) &&
      Boolean(formDetail.medicineId) &&
      Number(formDetail.quantity) > 0 &&
      !isQuantityExceeded.value
  );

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
        if (Object.keys(mapped).length > 0) formErrors.value = mapped;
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

  const deleteItemConfirmMessage = computed(() =>
    formatDeleteGoodsIssueItemMessage(itemToDelete.value)
  );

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
        if (res.data) issue.value = res.data;
        await reloadAfterWrite({
          actionTitle: 'Pengeluaran Difinalisasi',
          actionMessage: 'Dokumen pengeluaran berhasil difinalisasi dan stok gudang telah diperbarui.'
        });
      } else {
        toast.error(res.message || 'Gagal memfinalisasi dokumen pengeluaran.', 'Gagal Finalisasi');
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
        if (res.data) issue.value = res.data;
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

  const filteredDetailItems = computed(() =>
    filterGoodsIssueDetailItems(issue.value?.items || [], tableSearch.value)
  );

  watch([tableSearch, recordsPerPage], () => {
    currentPage.value = 1;
  });

  const totalDetailPages = computed(
    () => Math.ceil(filteredDetailItems.value.length / recordsPerPage.value) || 1
  );

  const tableDetailItems = computed(() => {
    if (isPrinting.value) return filteredDetailItems.value;
    const start = (currentPage.value - 1) * recordsPerPage.value;
    return filteredDetailItems.value.slice(start, start + recordsPerPage.value);
  });

  const detailFrom = computed(() =>
    filteredDetailItems.value.length === 0
      ? 0
      : (currentPage.value - 1) * recordsPerPage.value + 1
  );

  const detailTo = computed(() =>
    Math.min(currentPage.value * recordsPerPage.value, filteredDetailItems.value.length)
  );

  const calculatedTotal = computed(() => calculateGoodsIssueDetailTotal(issue.value?.items || []));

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

  return {
    issue,
    loading,
    detailError,
    detailRefreshError,
    submitting,
    isFormCollapsed,
    isDraft,
    isCompleted,
    isCancelled,
    canFinalize,
    formDetail,
    selectedMedicine,
    formErrors,
    normalizedWarehouses,
    optionsLoading,
    optionsError,
    maxAvailableStock,
    previewSubtotal,
    isFormValid,
    quantityHintText,
    quantityErrorMessage,
    recordsPerPage,
    tableSearch,
    currentPage,
    filteredDetailItems,
    totalDetailPages,
    tableDetailItems,
    detailFrom,
    detailTo,
    calculatedTotal,
    isEditItemModalOpen,
    itemToEdit,
    editQuantity,
    editErrors,
    isDeleteItemDialogOpen,
    itemToDelete,
    deleteItemConfirmMessage,
    isCancelDialogOpen,
    cancelError,
    loadIssueDetail,
    handleRetryOptions,
    handleRetryRefresh,
    handleStockSelected,
    handleStockCleared,
    resetDetailForm,
    handleAddItem,
    openEditItemModal,
    closeEditItemModal,
    handleSaveEditItem,
    openDeleteItemDialog,
    closeDeleteItemDialog,
    handleConfirmDeleteItem,
    handleFinalizeIssue,
    handleOpenCancel,
    closeCancelDialog,
    handleCancelConfirm,
    goBack,
    handlePrintBukti
  };
}
