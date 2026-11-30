<script setup>
import { ref, onMounted } from 'vue';
import { useInvoices } from '@/composables/logistics/useInvoices';
import MasterDataPageHeader from '@/components/master-data/shared/MasterDataPageHeader.vue';
import AppToast from '@/components/common/AppToast.vue';
import InvoiceSummaryCards from './components/InvoiceSummaryCards.vue';
import InvoiceFilters from './components/InvoiceFilters.vue';
import InvoiceTable from './components/InvoiceTable.vue';
import InvoiceFormModal from './components/InvoiceFormModal.vue';
import InvoiceDetailModal from './components/InvoiceDetailModal.vue';
import InvoiceDeleteDialog from './components/InvoiceDeleteDialog.vue';

const {
  suppliers,
  medicines,
  filters,
  sort,
  paginationInfo,
  loading,
  submitting,
  error,
  referenceError,
  summary,
  paginatedInvoices,
  isOverdue,
  getDueStatusText,
  setPage,
  setPerPage,
  setSort,
  applyFilters,
  resetFilters,
  addInvoice,
  updateInvoice,
  deleteInvoice,
  formatRupiah,
  formatDateIndo,
  exportInvoicesCsv,
  loadInitialData
} = useInvoices();

onMounted(async () => {
  await loadInitialData();
});

// Modals state
const isFormModalOpen = ref(false);
const isDetailModalOpen = ref(false);
const isDeleteDialogOpen = ref(false);

const selectedInvoice = ref(null);
const invoiceToDelete = ref(null);
const deleteError = ref('');

// Single Toast state to prevent duplicates
const toast = ref({
  show: false,
  type: 'success',
  title: '',
  message: ''
});

const showToast = ({ type = 'success', title, message }) => {
  toast.value = { show: true, type, title, message };
};

const closeToast = () => {
  toast.value.show = false;
};

// Handlers
const openAddModal = () => {
  selectedInvoice.value = null;
  isFormModalOpen.value = true;
};

const handleOpenEdit = (invoice) => {
  selectedInvoice.value = { ...invoice };
  isFormModalOpen.value = true;
};

const handleOpenDetail = (invoice) => {
  selectedInvoice.value = invoice;
  isDetailModalOpen.value = true;
};

const handleOpenDelete = (invoice) => {
  deleteError.value = '';
  invoiceToDelete.value = invoice;
  isDeleteDialogOpen.value = true;
};

const closeFormModal = () => {
  if (submitting.value) return;
  isFormModalOpen.value = false;
};

const closeDeleteDialog = () => {
  if (submitting.value) return;
  isDeleteDialogOpen.value = false;
  deleteError.value = '';
};

const handleFormSubmit = async (payloadOrEvent) => {
  if (submitting.value) return;

  let payload = payloadOrEvent;
  let onSuccess = null;
  let onError = null;

  if (payloadOrEvent && typeof payloadOrEvent === 'object' && payloadOrEvent.payload) {
    payload = payloadOrEvent.payload;
    onSuccess = payloadOrEvent.onSuccess;
    onError = payloadOrEvent.onError;
  }

  const isEditing = Boolean(selectedInvoice.value);
  const res = isEditing
    ? await updateInvoice(selectedInvoice.value.id, payload)
    : await addInvoice(payload);

  if (res.success) {
    isFormModalOpen.value = false;
    selectedInvoice.value = null;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: isEditing ? 'Data Faktur berhasil diperbarui.' : 'Data Faktur berhasil ditambahkan.'
    });
    if (typeof onSuccess === 'function') onSuccess(res.data);
  } else {
    if (typeof onError === 'function') onError(res);
    showToast({
      type: 'error',
      title: isEditing ? 'Gagal Memperbarui' : 'Gagal Menyimpan',
      message: res.message || 'Silakan periksa kembali isian formulir faktur.'
    });
  }
};

const handleDeleteConfirm = async () => {
  if (submitting.value || !invoiceToDelete.value) return;
  deleteError.value = '';

  const res = await deleteInvoice(invoiceToDelete.value.id);
  if (res.success) {
    isDeleteDialogOpen.value = false;
    invoiceToDelete.value = null;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: 'Data Faktur berhasil dihapus.'
    });
  } else {
    const message = res.message || 'Data Faktur gagal dihapus.';
    deleteError.value = message;
    showToast({
      type: 'error',
      title: 'Gagal Menghapus',
      message
    });
  }
};

const handleApplyFilters = (payload) => {
  if (payload) {
    Object.assign(filters, payload);
  }
  applyFilters();
};

const handleSearchChange = (query) => {
  filters.search = query;
};

const handleExport = () => {
  exportInvoicesCsv();
  showToast({
    type: 'success',
    title: 'Ekspor Berhasil',
    message: 'Data faktur berhasil diekspor ke file CSV.'
  });
};
</script>

<template>
  <div class="page-container invoice-page">
    <!-- Notification Toast -->
    <AppToast
      :show="toast.show"
      :type="toast.type"
      :title="toast.title"
      :message="toast.message"
      @close="closeToast"
    />

    <!-- 1. Header Halaman -->
    <MasterDataPageHeader
      title="Data Faktur"
      subtitle="Kelola faktur pembelian obat dan sediaan dari supplier."
      :breadcrumbs="[
        { label: 'Logistik', active: false },
        { label: 'Faktur', active: true }
      ]"
    >
      <template #actions>
        <button type="button" class="btn-primary" @click="openAddModal">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="12" y1="5" x2="12" y2="19"></line>
            <line x1="5" y1="12" x2="19" y2="12"></line>
          </svg>
          Tambah Faktur
        </button>
      </template>
    </MasterDataPageHeader>

    <!-- Page Content Flow -->
    <div class="page-content">
      <!-- 2. Kartu Ringkasan Statistik -->
      <InvoiceSummaryCards
        :summary="summary"
        :format-rupiah="formatRupiah"
      />

      <!-- 3. Bagian Pencarian & Filter -->
      <InvoiceFilters
        :filters="filters"
        :suppliers="suppliers"
        :loading="loading"
        @apply="handleApplyFilters"
        @reset="resetFilters"
      />

      <!-- Peringatan saat data referensi gagal dimuat -->
      <div v-if="!error && referenceError" class="reference-error-banner" role="alert">
        <span>{{ referenceError }}</span>
        <button
          type="button"
          class="btn-outline btn-retry-reference"
          :disabled="loading"
          @click="loadInitialData"
        >
          Coba Lagi
        </button>
      </div>

      <!-- 4. Tabel Data Faktur -->
      <InvoiceTable
        :items="paginatedInvoices"
        :pagination-info="paginationInfo"
        :sort="sort"
        :search-query="filters.search"
        :loading="loading"
        :error="error || ''"
        :format-rupiah="formatRupiah"
        :format-date-indo="formatDateIndo"
        :is-overdue="isOverdue"
        :get-due-status-text="getDueStatusText"
        @view="handleOpenDetail"
        @edit="handleOpenEdit"
        @delete="handleOpenDelete"
        @sort="setSort"
        @page-change="setPage"
        @per-page-change="setPerPage"
        @search-change="handleSearchChange"
        @export="handleExport"
        @add="openAddModal"
        @retry="loadInitialData"
      />
    </div>

    <!-- 5. Modal Tambah & Edit Faktur -->
    <InvoiceFormModal
      :is-open="isFormModalOpen"
      :invoice="selectedInvoice"
      :suppliers="suppliers"
      :medicines="medicines"
      :is-submitting="submitting"
      :format-rupiah="formatRupiah"
      @close="closeFormModal"
      @submit="handleFormSubmit"
    />

    <!-- 6. Modal Detail Faktur -->
    <InvoiceDetailModal
      :is-open="isDetailModalOpen"
      :invoice="selectedInvoice"
      :format-rupiah="formatRupiah"
      :format-date-indo="formatDateIndo"
      :is-overdue="isOverdue"
      :get-due-status-text="getDueStatusText"
      @close="isDetailModalOpen = false"
    />

    <!-- 7. Dialog Konfirmasi Hapus Faktur -->
    <InvoiceDeleteDialog
      :is-open="isDeleteDialogOpen"
      :invoice="invoiceToDelete"
      :is-submitting="submitting"
      :error="deleteError"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>

<style scoped>
.invoice-page {
  animation: fadeIn 0.25s ease-out;
}

.reference-error-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.85rem 1.15rem;
  background: #fef2f2;
  border: 1px solid #fecaca;
  border-radius: 10px;
  color: #991b1b;
  font-size: 0.875rem;
  font-weight: 500;
}

.btn-retry-reference {
  flex-shrink: 0;
  padding: 0.4rem 0.85rem;
  font-size: 0.82rem;
}

@keyframes fadeIn {
  from {
    opacity: 0;
    transform: translateY(4px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
</style>
